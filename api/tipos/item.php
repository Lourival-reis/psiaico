<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

// ── Detectar schema v2 (servicos) ou v1 (tipos_atendimento) ─────────────────
$usando_v2 = false;
try {
    $pdo->query('SELECT 1 FROM servicos LIMIT 0');
    $usando_v2 = true;
} catch (Throwable $e) {}

// ── Busca inicial ─────────────────────────────────────────────────────────────
if ($usando_v2) {
    // Tenta trazer duração via formato_etapas
    $tipo = null;
    try {
        $stmt = $pdo->prepare(
            'SELECT sv.id, sv.nome, sv.ativo,
                    MIN(fe.duracao_min)        AS duracao_min,
                    MIN(fe.intervalo_apos_min) AS intervalo_apos_min,
                    MIN(fe.formato_id)         AS _formato_id
             FROM servicos sv
             LEFT JOIN ofertas of2    ON of2.servico_id = sv.id AND of2.clinica_id = ? AND of2.ativo = 1
             LEFT JOIN formatos fm    ON fm.id = of2.formato_id
             LEFT JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
             WHERE sv.id = ?
             GROUP BY sv.id'
        );
        $stmt->execute([$clinica_id, $id]);
        $tipo = $stmt->fetch();
    } catch (Throwable $e) {
        // formato_etapas não existe — busca só em servicos
        $stmt = $pdo->prepare('SELECT id, nome, ativo FROM servicos WHERE id = ?');
        $stmt->execute([$id]);
        $tipo = $stmt->fetch();
    }
} else {
    $stmt = $pdo->prepare('SELECT * FROM tipos_atendimento WHERE id = ? AND clinica_id = ?');
    $stmt->execute([$id, $clinica_id]);
    $tipo = $stmt->fetch();
}

if (!$tipo) json_error('Tipo de atendimento não encontrado.', 404);

// ── GET ──────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    // Garante campos numéricos com defaults seguros
    $tipo['valor_padrao']             = $tipo['valor_padrao']             ?? 0;
    $tipo['permite_recorrencia']      = $tipo['permite_recorrencia']      ?? 1;
    $tipo['exige_elegibilidade']      = $tipo['exige_elegibilidade']      ?? 0;
    $tipo['exige_confirmacao_humana'] = $tipo['exige_confirmacao_humana'] ?? 0;
    $tipo['duracao_min']              = $tipo['duracao_min']              ?? null;
    $tipo['intervalo_apos_min']       = $tipo['intervalo_apos_min']       ?? null;
    unset($tipo['_formato_id']);
    json_ok($tipo);
}

// ── PUT ──────────────────────────────────────────────────────────────────────
if ($method === 'PUT') {
    auth_role('admin');
    $b    = body();
    $antes = $tipo;

    if ($usando_v2) {
        // Atualiza servicos (nome, ativo)
        $campos = [];
        $params = [];
        if (array_key_exists('nome', $b) && $b['nome'] !== '') {
            $campos[] = 'nome = ?';
            $params[] = trim($b['nome']);
        }
        if (array_key_exists('ativo', $b)) {
            $campos[] = 'ativo = ?';
            $params[] = (int)(bool)$b['ativo'];
        }
        if ($campos) {
            $params[] = $id;
            $pdo->prepare('UPDATE servicos SET ' . implode(', ', $campos) . ' WHERE id = ?')
                ->execute($params);
        }

        // Tenta atualizar duracao_min/intervalo_apos_min em formato_etapas
        if (!empty($tipo['_formato_id']) && (array_key_exists('duracao_min', $b) || array_key_exists('intervalo_apos_min', $b))) {
            try {
                $fe_campos = [];
                $fe_params = [];
                if (array_key_exists('duracao_min', $b)) {
                    $fe_campos[] = 'duracao_min = ?';
                    $fe_params[] = (int)$b['duracao_min'];
                }
                if (array_key_exists('intervalo_apos_min', $b)) {
                    $fe_campos[] = 'intervalo_apos_min = ?';
                    $fe_params[] = (int)$b['intervalo_apos_min'];
                }
                $fe_params[] = (int)$tipo['_formato_id'];
                $pdo->prepare('UPDATE formato_etapas SET ' . implode(', ', $fe_campos) . ' WHERE formato_id = ? AND ordem = 1')
                    ->execute($fe_params);
            } catch (Throwable $e) {}
        }

        // Busca atualizado
        $depois = null;
        try {
            $stmt = $pdo->prepare(
                'SELECT sv.id, sv.nome, sv.ativo,
                        MIN(fe.duracao_min) AS duracao_min,
                        MIN(fe.intervalo_apos_min) AS intervalo_apos_min
                 FROM servicos sv
                 LEFT JOIN ofertas of2    ON of2.servico_id = sv.id AND of2.clinica_id = ? AND of2.ativo = 1
                 LEFT JOIN formatos fm    ON fm.id = of2.formato_id
                 LEFT JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
                 WHERE sv.id = ?
                 GROUP BY sv.id'
            );
            $stmt->execute([$clinica_id, $id]);
            $depois = $stmt->fetch();
        } catch (Throwable $e) {
            $depois = $pdo->query("SELECT id, nome, ativo FROM servicos WHERE id = {$id}")->fetch();
        }
        $depois['valor_padrao']             = 0;
        $depois['permite_recorrencia']      = 1;
        $depois['exige_elegibilidade']      = 0;
        $depois['exige_confirmacao_humana'] = 0;
        auditar((string)$payload['sub'], 'atualizar', 'servicos', $id, $antes, $depois, $clinica_id);
        json_ok($depois);

    } else {
        // v1
        $permitidos = [
            'nome', 'duracao_min', 'intervalo_apos_min', 'valor_padrao',
            'permite_recorrencia', 'exige_elegibilidade', 'exige_confirmacao_humana', 'ativo'
        ];
        $bools = ['permite_recorrencia', 'exige_elegibilidade', 'exige_confirmacao_humana', 'ativo'];
        $ints  = ['duracao_min', 'intervalo_apos_min'];
        $campos = [];
        $params = [];
        foreach ($permitidos as $c) {
            if (array_key_exists($c, $b)) {
                $campos[] = "$c = ?";
                if (in_array($c, $bools))      $params[] = (int)(bool)$b[$c];
                elseif (in_array($c, $ints))   $params[] = (int)$b[$c];
                elseif ($c === 'valor_padrao') $params[] = (float)$b[$c];
                else                           $params[] = trim($b[$c]);
            }
        }
        if (!$campos) json_error('Nenhum campo para atualizar.', 400);
        $params[] = $id;
        $params[] = $clinica_id;
        $pdo->prepare('UPDATE tipos_atendimento SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
            ->execute($params);
        $depois = $pdo->query("SELECT * FROM tipos_atendimento WHERE id = {$id}")->fetch();
        auditar((string)$payload['sub'], 'atualizar', 'tipos_atendimento', $id, $antes, $depois, $clinica_id);
        json_ok($depois);
    }
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    auth_role('admin');
    if ($usando_v2) {
        $pdo->prepare('UPDATE servicos SET ativo = 0 WHERE id = ?')->execute([$id]);
        auditar((string)$payload['sub'], 'inativar', 'servicos', $id, $tipo, null, $clinica_id);
    } else {
        $pdo->prepare('UPDATE tipos_atendimento SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
        auditar((string)$payload['sub'], 'inativar', 'tipos_atendimento', $id, $tipo, null, $clinica_id);
    }
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
