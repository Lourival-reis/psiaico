<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/../../includes/nomes.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$perfil     = $payload['perfil'];
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

// ── Detectar v2 (paciente_condicoes) ou v1 ───────────────────────────────────
$usando_v2 = false;
try {
    $pdo->query('SELECT 1 FROM paciente_condicoes LIMIT 0');
    $usando_v2 = true;
} catch (Throwable $e) {}

// ── Busca inicial do paciente ────────────────────────────────────────────────
if ($usando_v2) {
    $stmt = $pdo->prepare(
        'SELECT p.*,
                (SELECT ca.nome FROM paciente_condicoes pc2
                 JOIN condicoes_acesso ca ON ca.id = pc2.condicao_id
                 WHERE pc2.paciente_id = p.id AND pc2.principal = 1 AND pc2.ativo = 1 LIMIT 1) AS convenio_nome,
                (SELECT pc3.condicao_id FROM paciente_condicoes pc3
                 WHERE pc3.paciente_id = p.id AND pc3.principal = 1 AND pc3.ativo = 1 LIMIT 1) AS convenio_id
         FROM pacientes p
         WHERE p.id = ? AND p.clinica_id = ?'
    );
} else {
    $stmt = $pdo->prepare(
        'SELECT p.*, p.convenio_id, c.nome AS convenio_nome
         FROM pacientes p
         LEFT JOIN convenios c ON c.id = p.convenio_id
         WHERE p.id = ? AND p.clinica_id = ?'
    );
}
$stmt->execute([$id, $clinica_id]);
$pac = $stmt->fetch();
if (!$pac) json_error('Paciente não encontrado.', 404);

// ── GET ──────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    $result = paciente_para_painel($pac, $perfil);

    // Convênios do paciente
    if ($usando_v2) {
        $stmtC = $pdo->prepare(
            'SELECT pc.*, ca.nome AS convenio_nome
             FROM paciente_condicoes pc
             JOIN condicoes_acesso ca ON ca.id = pc.condicao_id
             WHERE pc.paciente_id = ?'
        );
    } else {
        $stmtC = $pdo->prepare(
            'SELECT pc.*, c.nome AS convenio_nome
             FROM paciente_convenios pc
             JOIN convenios c ON c.id = pc.convenio_id
             WHERE pc.paciente_id = ?'
        );
    }
    $stmtC->execute([$id]);
    $result['paciente_convenios'] = $stmtC->fetchAll();

    json_ok($result);
}

// ── PUT ──────────────────────────────────────────────────────────────────────
if ($method === 'PUT') {
    $b     = body();
    $antes = paciente_para_painel($pac, 'admin');

    $campos = [];
    $params = [];
    $pode_editar_registro = in_array($perfil, ['admin', 'financeiro'], true);

    $permitidos_todos = [
        'nome_social', 'apelido', 'telefone_whatsapp', 'email',
        'data_nascimento', 'pronomes', 'psicologa_id',
        'responsavel_nome', 'responsavel_telefone',
        'ativo', 'cidade', 'uf', 'pais',
    ];
    $permitidos_admin = ['nome_registro', 'cpf'];

    foreach ($permitidos_todos as $c) {
        if (!array_key_exists($c, $b)) continue;

        if ($c === 'telefone_whatsapp') {
            $digits = preg_replace('/\D/', '', $b[$c] ?? '');
            if ($digits === '') continue;
            if ($usando_v2) {
                if (!str_starts_with($digits, '55')) $digits = '55' . $digits;
                $campos[] = 'telefone_e164 = ?';
            } else {
                // v1: remove cod_pais se presente
                if (str_starts_with($digits, '55') && strlen($digits) > 11) {
                    $digits = substr($digits, 2);
                }
                $campos[] = 'telefone_whatsapp = ?';
            }
            $params[] = $digits;
        } elseif ($c === 'psicologa_id') {
            $col      = $usando_v2 ? 'psicologa_referencia_id' : 'psicologa_id';
            $campos[] = "$col = ?";
            $params[] = !empty($b[$c]) ? (int)$b[$c] : null;
        } elseif ($c === 'responsavel_telefone') {
            $col      = $usando_v2 ? 'responsavel_telefone_e164' : 'responsavel_telefone';
            $campos[] = "$col = ?";
            $params[] = $b[$c] === '' ? null : preg_replace('/\D/', '', $b[$c]);
        } elseif ($c === 'pronomes') {
            $col      = $usando_v2 ? 'pronomes' : 'genero_pronomes';
            $campos[] = "$col = ?";
            $params[] = $b[$c] === '' ? null : $b[$c];
        } elseif ($c === 'ativo') {
            $campos[] = 'ativo = ?';
            $params[] = (int)(bool)$b[$c];
        } else {
            $campos[] = "$c = ?";
            $params[] = $b[$c] === '' ? null : $b[$c];
        }
    }

    if ($pode_editar_registro) {
        foreach ($permitidos_admin as $c) {
            if (!array_key_exists($c, $b)) continue;
            $col = ($c === 'cpf') ? ($usando_v2 ? 'cpf_crypt' : 'cpf') : $c;
            $campos[] = "$col = ?";
            $params[] = $b[$c] === '' ? null : $b[$c];
        }
    }

    // v1: convenio_id pode vir direto
    if (!$usando_v2 && array_key_exists('convenio_id', $b)) {
        $campos[] = 'convenio_id = ?';
        $params[] = !empty($b['convenio_id']) ? (int)$b['convenio_id'] : null;
    }

    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    $params[] = $id;
    $params[] = $clinica_id;

    try {
        $pdo->prepare('UPDATE pacientes SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
            ->execute($params);
    } catch (PDOException $e) {
        json_error('Erro ao atualizar paciente: ' . $e->getMessage(), 500);
    }

    // Busca atualizado
    if ($usando_v2) {
        $stmtD = $pdo->prepare(
            'SELECT p.*, pc.condicao_id AS convenio_id, ca.nome AS convenio_nome
             FROM pacientes p
             LEFT JOIN paciente_condicoes pc ON pc.paciente_id = p.id AND pc.principal = 1 AND pc.ativo = 1
             LEFT JOIN condicoes_acesso ca ON ca.id = pc.condicao_id
             WHERE p.id = ? AND p.clinica_id = ?'
        );
    } else {
        $stmtD = $pdo->prepare(
            'SELECT p.*, p.convenio_id, c.nome AS convenio_nome
             FROM pacientes p
             LEFT JOIN convenios c ON c.id = p.convenio_id
             WHERE p.id = ? AND p.clinica_id = ?'
        );
    }
    $stmtD->execute([$id, $clinica_id]);
    $depois_row = $stmtD->fetch();
    $depois     = paciente_para_painel($depois_row, 'admin');
    auditar((string)$payload['sub'], 'atualizar', 'pacientes', $id, $antes, $depois, $clinica_id);
    json_ok(paciente_para_painel($depois_row, $perfil));
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    auth_role('admin', 'recepcao');
    $pdo->prepare('UPDATE pacientes SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'pacientes', $id, paciente_para_painel($pac, 'admin'), null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
