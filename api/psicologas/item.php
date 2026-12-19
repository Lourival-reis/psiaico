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
    // Tipos vinculados
    $stmt = $pdo->prepare(
        'SELECT pt.tipo_id, t.nome, t.duracao_min, pt.valor_override
         FROM psicologa_tipos pt
         JOIN tipos_atendimento t ON t.id = pt.tipo_id
         WHERE pt.psicologa_id = ?'
    );
    $stmt->execute([$id]);
    $psi['tipos'] = $stmt->fetchAll();

    // Convênios vinculados
    $stmt = $pdo->prepare(
        'SELECT pc.convenio_id, c.nome, c.categoria, c.forma_cobranca
         FROM psicologa_convenios pc
         JOIN convenios c ON c.id = pc.convenio_id
         WHERE pc.psicologa_id = ?'
    );
    $stmt->execute([$id]);
    $psi['convenios'] = $stmt->fetchAll();

    // Abordagens vinculadas
    $stmt = $pdo->prepare(
        'SELECT pa.abordagem_id, a.nome
         FROM psicologa_abordagens pa
         JOIN abordagens a ON a.id = pa.abordagem_id
         WHERE pa.psicologa_id = ?'
    );
    $stmt->execute([$id]);
    $psi['abordagens'] = $stmt->fetchAll();

    // Disponibilidades
    $stmt = $pdo->prepare('SELECT * FROM disponibilidades WHERE psicologa_id = ?');
    $stmt->execute([$id]);
    $psi['disponibilidades'] = $stmt->fetchAll();

    // Decodifica JSON do próprio registro (usa ?? para tolerar colunas ainda não migradas)
    $psi['publicos']           = ($psi['publicos']           ?? null) ? json_decode($psi['publicos'],           true) : [];
    $psi['generos_atendidos']  = ($psi['generos_atendidos']  ?? null) ? json_decode($psi['generos_atendidos'],  true) : [];
    $psi['especialidades']     = ($psi['especialidades']     ?? null) ? json_decode($psi['especialidades'],     true) : [];

    json_ok($psi);
}

if ($method === 'PUT') {
    auth_role('admin');
    $b     = body();
    $antes = $psi;

    // ── Dados básicos ──────────────────────────────────────
    $campos   = [];
    $params   = [];
    $basicos  = ['nome_exibicao','pronome_tratamento','crp','telefone_whatsapp','email',
                 'genero','atende_online','atende_presencial','percentual_repasse','ativo'];
    $generos_validos = ['feminino', 'masculino', 'nao_binario'];
    foreach ($basicos as $c) {
        if (!array_key_exists($c, $b)) continue;
        $campos[] = "$c = ?";
        if (in_array($c, ['atende_online','atende_presencial','ativo'])) {
            $params[] = (int)(bool)$b[$c];
        } elseif ($c === 'genero') {
            $params[] = in_array($b[$c], $generos_validos) ? $b[$c] : null;
        } else {
            $params[] = $b[$c];
        }
    }

    // Especialidades — JSON array de strings
    if (array_key_exists('especialidades', $b)) {
        $campos[] = 'especialidades = ?';
        $esp_raw   = $b['especialidades'];
        $params[] = (is_array($esp_raw) && count($esp_raw) > 0)
            ? json_encode(array_values($esp_raw), JSON_UNESCAPED_UNICODE)
            : null;
    }

    // Públicos atendidos — JSON array de strings
    if (array_key_exists('publicos', $b)) {
        $campos[] = 'publicos = ?';
        $pub_raw   = $b['publicos'];
        $params[] = (is_array($pub_raw) && count($pub_raw) > 0)
            ? json_encode(array_values($pub_raw), JSON_UNESCAPED_UNICODE)
            : null;
    }

    // Gêneros atendidos — JSON array de strings
    if (array_key_exists('generos_atendidos', $b)) {
        $campos[] = 'generos_atendidos = ?';
        $ga_raw    = $b['generos_atendidos'];
        $params[] = (is_array($ga_raw) && count($ga_raw) > 0)
            ? json_encode(array_values($ga_raw), JSON_UNESCAPED_UNICODE)
            : null;
    }
    if ($campos) {
        $params[] = $id;
        $pdo->prepare('UPDATE psicologas SET ' . implode(', ', $campos) . ' WHERE id = ?')
            ->execute($params);
    }

    // ── Tipos vinculados ───────────────────────────────────
    if (array_key_exists('tipos', $b)) {
        $pdo->prepare('DELETE FROM psicologa_tipos WHERE psicologa_id = ?')->execute([$id]);
        $ins = $pdo->prepare(
            'INSERT INTO psicologa_tipos (psicologa_id, tipo_id, valor_override) VALUES (?, ?, ?)'
        );
        foreach ((array)$b['tipos'] as $t) {
            $ins->execute([
                $id,
                (int)$t['tipo_id'],
                isset($t['valor_override']) && $t['valor_override'] !== '' ? (float)$t['valor_override'] : null,
            ]);
        }
    }

    // ── Convênios vinculados ───────────────────────────────
    if (array_key_exists('convenios', $b)) {
        $pdo->prepare('DELETE FROM psicologa_convenios WHERE psicologa_id = ?')->execute([$id]);
        $ins = $pdo->prepare(
            'INSERT INTO psicologa_convenios (psicologa_id, convenio_id) VALUES (?, ?)'
        );
        foreach ((array)$b['convenios'] as $conv_id) {
            $ins->execute([$id, (int)$conv_id]);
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
