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

$stmt = $pdo->prepare('SELECT * FROM salas WHERE id = ? AND clinica_id = ?');
$stmt->execute([$id, $clinica_id]);
$sala = $stmt->fetch();
if (!$sala) json_error('Sala não encontrada.', 404);

if ($method === 'GET') {
    json_ok($sala);
}

if ($method === 'PUT') {
    auth_role('admin');
    $b     = body();
    $antes = $sala;

    $campos = [];
    $params = [];
    foreach (['nome', 'ativo'] as $c) {
        if (array_key_exists($c, $b)) {
            $campos[] = "$c = ?";
            $params[] = $c === 'ativo' ? (int)(bool)$b[$c] : trim($b[$c]);
        }
    }
    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    $params[] = $id;
    $params[] = $clinica_id;

    $pdo->prepare('UPDATE salas SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
        ->execute($params);

    $depois = $pdo->query("SELECT * FROM salas WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'atualizar', 'salas', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare('UPDATE salas SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'salas', $id, $sala, null, $clinica_id);
    json_ok(['inativada' => true]);
}

json_error('Método não permitido.', 405);
