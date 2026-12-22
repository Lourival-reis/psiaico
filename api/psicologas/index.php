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

if ($method === 'GET') {
    $ativo  = $_GET['ativo'] ?? '1';
    $search = $_GET['q']     ?? '';

    $sql    = 'SELECT * FROM psicologas WHERE clinica_id = ? AND ativo = ?';
    $params = [$clinica_id, (int)$ativo];
    if ($search) {
        $sql .= ' AND (nome_exibicao LIKE ? OR crp LIKE ? OR email LIKE ?)';
        $like    = "%$search%";
        $params  = array_merge($params, [$like, $like, $like]);
    }
    $sql .= ' ORDER BY nome_exibicao';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    auth_role('admin');
    $b     = body();
    $erros = [];
    if (empty($b['nome_exibicao'])) $erros['nome_exibicao'] = 'Obrigatório';
    if (empty($b['crp']))           $erros['crp']           = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $generos_validos = ['feminino', 'masculino', 'nao_binario', 'outro'];
    $genero = in_array($b['genero'] ?? '', $generos_validos) ? $b['genero'] : null;

    // v2: especialidades, publicos, generos_atendidos saíram da tabela psicologas
    // (gerenciados via psicologa_publicos, psicologa_abordagens, etc.)
    // telefone_whatsapp → telefone_e164

    $stmt = $pdo->prepare(
        'INSERT INTO psicologas
            (clinica_id, nome_exibicao, pronome_tratamento, crp, telefone_e164, email,
             genero, atende_online, atende_presencial, percentual_repasse)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $clinica_id,
        trim($b['nome_exibicao']),
        isset($b['pronome_tratamento']) && $b['pronome_tratamento'] !== '' ? trim($b['pronome_tratamento']) : null,
        trim($b['crp']),
        $b['telefone_whatsapp'] ?? $b['telefone_e164'] ?? null, // aceita ambos do frontend
        $b['email']             ?? null,
        $genero,
        isset($b['atende_online'])      ? (int)(bool)$b['atende_online']     : 0,
        isset($b['atende_presencial'])  ? (int)(bool)$b['atende_presencial'] : 1,
        isset($b['percentual_repasse']) ? (float)$b['percentual_repasse']    : 50.00,
    ]);
    $id   = $pdo->lastInsertId();
    $nova = $pdo->query("SELECT * FROM psicologas WHERE id = $id")->fetch();
    // Para compatibilidade de resposta: mapeia telefone_e164 → telefone_whatsapp
    if ($nova) {
        $nova['telefone_whatsapp'] = $nova['telefone_e164'] ?? null;
    }
    auditar((string)$payload['sub'], 'criar', 'psicologas', $id, null, $nova, $clinica_id);
    json_ok($nova, 201);
}

json_error('Método não permitido.', 405);
