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
$pdo        = db();
$clinica_id = clinica_id($payload);

// ?me=1 — profissional busca seus próprios dados pelo JWT
$me = !empty($_GET['me']) && $payload['perfil'] === 'psicologa';
$id = $me ? (int)($payload['psi_id'] ?? 0) : (int)($_GET['id'] ?? 0);

if (!$id) json_error('ID inválido.', 400);

$stmt = $pdo->prepare('SELECT * FROM psicologas WHERE id = ? AND clinica_id = ?');
$stmt->execute([$id, $clinica_id]);
$psi = $stmt->fetch();
if (!$psi) json_error('Psicóloga não encontrada.', 404);

if ($method === 'GET') {
    // v2: tipos vinculados via psicologa_servicos (servicos substitui tipos_atendimento)
    $stmt = $pdo->prepare(
        'SELECT ps2.servico_id AS tipo_id, s.nome, 0 AS duracao_min, NULL AS valor_override
         FROM psicologa_servicos ps2
         JOIN servicos s ON s.id = ps2.servico_id
         WHERE ps2.psicologa_id = ?'
    );
    $stmt->execute([$id]);
    $psi['tipos'] = $stmt->fetchAll();

    // v2: condições de acesso (substitui convênios vinculados)
    $stmt = $pdo->prepare(
        'SELECT pc.condicao_id AS convenio_id, ca.nome, ca.tipo AS categoria, ca.forma_cobranca
         FROM psicologa_condicoes pc
         JOIN condicoes_acesso ca ON ca.id = pc.condicao_id
         WHERE pc.psicologa_id = ?'
    );
    $stmt->execute([$id]);
    $psi['convenios'] = $stmt->fetchAll();

    // Abordagens vinculadas (mantido igual)
    $stmt = $pdo->prepare(
        'SELECT pa.abordagem_id, a.nome
         FROM psicologa_abordagens pa
         JOIN abordagens a ON a.id = pa.abordagem_id
         WHERE pa.psicologa_id = ?'
    );
    $stmt->execute([$id]);
    $psi['abordagens'] = $stmt->fetchAll();

    // Disponibilidades (mantido igual)
    $stmt = $pdo->prepare('SELECT * FROM disponibilidades WHERE psicologa_id = ?');
    $stmt->execute([$id]);
    $psi['disponibilidades'] = $stmt->fetchAll();

    // v2: publicos via psicologa_publicos (não mais coluna JSON)
    $stmt = $pdo->prepare(
        'SELECT pp.publico_codigo AS codigo, p.nome
         FROM psicologa_publicos pp
         JOIN publicos p ON p.codigo = pp.publico_codigo
         WHERE pp.psicologa_id = ?'
    );
    $stmt->execute([$id]);
    $publicos_rows = $stmt->fetchAll();
    $psi['publicos'] = array_column($publicos_rows, 'codigo');

    // Gêneros atendidos: tenta coluna JSON em psicologas, depois tabela própria, senão []
    $psi['generos_atendidos'] = [];
    $gen_col_existe = false;
    try {
        $pdo->query('SELECT generos_atendidos FROM psicologas LIMIT 0');
        $gen_col_existe = true;
    } catch (Throwable $e) {}

    if ($gen_col_existe) {
        $raw = $psi['generos_atendidos'] ?? null;
        $psi['generos_atendidos'] = $raw
            ? (is_array($raw) ? $raw : (json_decode($raw, true) ?? []))
            : [];
    } else {
        try {
            $gstmt = $pdo->prepare(
                'SELECT genero FROM psicologa_generos_atendidos WHERE psicologa_id = ?'
            );
            $gstmt->execute([$id]);
            $psi['generos_atendidos'] = array_column($gstmt->fetchAll(), 'genero');
        } catch (Throwable $e) {}
    }

    // Especialidades: tenta coluna JSON em psicologas, senão []
    $psi['especialidades'] = [];
    $esp_col_existe = false;
    try {
        $pdo->query('SELECT especialidades FROM psicologas LIMIT 0');
        $esp_col_existe = true;
    } catch (Throwable $e) {}

    if ($esp_col_existe) {
        $raw = $psi['especialidades'] ?? null;
        $psi['especialidades'] = $raw
            ? (is_array($raw) ? $raw : (json_decode($raw, true) ?? []))
            : [];
    }

    // Mapeia telefone_e164 → telefone_whatsapp para compatibilidade com frontend
    $psi['telefone_whatsapp'] = $psi['telefone_e164'] ?? null;

    json_ok($psi);
}

if ($method === 'PUT') {
    auth_role('admin');
    $b     = body();
    $antes = $psi;

    // ── Dados básicos ──────────────────────────────────────
    $campos   = [];
    $params   = [];
    // v2: telefone_whatsapp → telefone_e164; google_* colunas removidas (em integracoes_google)
    $basicos  = ['nome_exibicao','pronome_tratamento','crp','telefone_whatsapp','email',
                 'genero','atende_online','atende_presencial','percentual_repasse','ativo'];
    $generos_validos = ['feminino', 'masculino', 'nao_binario', 'outro'];
    foreach ($basicos as $c) {
        if (!array_key_exists($c, $b)) continue;
        if ($c === 'telefone_whatsapp') {
            // mapeia para coluna v2
            $campos[] = 'telefone_e164 = ?';
            $params[] = $b[$c];
        } elseif (in_array($c, ['atende_online','atende_presencial','ativo'])) {
            $campos[] = "$c = ?";
            $params[] = (int)(bool)$b[$c];
        } elseif ($c === 'genero') {
            $campos[] = "$c = ?";
            $params[] = in_array($b[$c], $generos_validos) ? $b[$c] : null;
        } else {
            $campos[] = "$c = ?";
            $params[] = $b[$c];
        }
    }

    // Especialidades: salva em coluna JSON se existir
    if (array_key_exists('especialidades', $b)) {
        try {
            $pdo->query('SELECT especialidades FROM psicologas LIMIT 0');
            $campos[] = 'especialidades = ?';
            $params[] = json_encode(array_values((array)$b['especialidades']), JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {}
    }

    // Gêneros atendidos: salva em coluna JSON se existir, senão em tabela própria
    if (array_key_exists('generos_atendidos', $b)) {
        $gen_col = false;
        try {
            $pdo->query('SELECT generos_atendidos FROM psicologas LIMIT 0');
            $gen_col = true;
        } catch (Throwable $e) {}

        if ($gen_col) {
            $campos[] = 'generos_atendidos = ?';
            $params[] = json_encode(array_values((array)$b['generos_atendidos']), JSON_UNESCAPED_UNICODE);
        } else {
            try {
                $pdo->prepare('DELETE FROM psicologa_generos_atendidos WHERE psicologa_id = ?')
                    ->execute([$id]);
                $gins = $pdo->prepare(
                    'INSERT INTO psicologa_generos_atendidos (psicologa_id, genero) VALUES (?, ?)'
                );
                foreach ((array)$b['generos_atendidos'] as $gen) {
                    $gins->execute([$id, $gen]);
                }
            } catch (Throwable $e) {}
        }
    }

    if ($campos) {
        $params[] = $id;
        $pdo->prepare('UPDATE psicologas SET ' . implode(', ', $campos) . ' WHERE id = ?')
            ->execute($params);
    }

    // ── Serviços vinculados (v2: substitui psicologa_tipos) ──
    if (array_key_exists('tipos', $b)) {
        $pdo->prepare('DELETE FROM psicologa_servicos WHERE psicologa_id = ?')->execute([$id]);
        $ins = $pdo->prepare(
            'INSERT INTO psicologa_servicos (psicologa_id, servico_id) VALUES (?, ?)'
        );
        foreach ((array)$b['tipos'] as $t) {
            $ins->execute([$id, (int)($t['tipo_id'] ?? $t)]);
        }
    }

    // ── Condições de acesso vinculadas (v2: substitui psicologa_convenios) ──
    if (array_key_exists('convenios', $b)) {
        $pdo->prepare('DELETE FROM psicologa_condicoes WHERE psicologa_id = ?')->execute([$id]);
        $ins = $pdo->prepare(
            'INSERT INTO psicologa_condicoes (psicologa_id, condicao_id) VALUES (?, ?)'
        );
        foreach ((array)$b['convenios'] as $conv_id) {
            $ins->execute([$id, (int)$conv_id]);
        }
    }

    // ── Públicos atendidos (v2: psicologa_publicos) ────────
    if (array_key_exists('publicos', $b)) {
        $pdo->prepare('DELETE FROM psicologa_publicos WHERE psicologa_id = ?')->execute([$id]);
        $ins = $pdo->prepare(
            'INSERT INTO psicologa_publicos (psicologa_id, publico_codigo) VALUES (?, ?)'
        );
        foreach ((array)$b['publicos'] as $cod) {
            $ins->execute([$id, $cod]);
        }
    }

    // ── Abordagens vinculadas ──────────────────────────────
    if (array_key_exists('abordagens', $b)) {
        $pdo->prepare('DELETE FROM psicologa_abordagens WHERE psicologa_id = ?')->execute([$id]);
        $ins = $pdo->prepare(
            'INSERT INTO psicologa_abordagens (psicologa_id, abordagem_id) VALUES (?, ?)'
        );
        foreach ((array)$b['abordagens'] as $abor_id) {
            $ins->execute([$id, (int)$abor_id]);
        }
    }

    $depois = $pdo->query("SELECT * FROM psicologas WHERE id = $id")->fetch();
    if ($depois) {
        $depois['telefone_whatsapp'] = $depois['telefone_e164'] ?? null;
    }
    auditar((string)$payload['sub'], 'atualizar', 'psicologas', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare('UPDATE psicologas SET ativo = 0 WHERE id = ?')->execute([$id]);
    auditar((string)$payload['sub'], 'inativar', 'psicologas', $id, $psi, null, $clinica_id);
    json_ok(['inativada' => true]);
}

json_error('Método não permitido.', 405);
