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
    $sql    = 'SELECT * FROM salas WHERE clinica_id = ?';
    $params = [$clinica_id];
    if (isset($_GET['ativo'])) {
        $sql   .= ' AND ativo = ?';
        $params[] = (int)$_GET['ativo'];
    }
    $sql .= ' ORDER BY nome';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    auth_role('admin');
    $b     = body();
    $erros = [];
    if (empty($b['nome'])) $erros['nome'] = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $stmt = $pdo->prepare('INSERT INTO salas (clinica_id, nome, ativo) VALUES (?, ?, ?)');
    $stmt->execute([
        $clinica_id,
        trim($b['nome']),
        isset($b['ativo']) ? (int)(bool)$b['ativo'] : 1,
    ]);
    $id   = $pdo->lastInsertId();
    $nova = $pdo->query("SELECT * FROM salas WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'criar', 'salas', $id, null, $nova, $clinica_id);
    json_ok($nova, 201);
}

json_error('Método não permitido.', 405);
