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
    $stmt = $pdo->prepare('SELECT id, nome, slug FROM clinicas WHERE id = ?');
    $stmt->execute([$clinica_id]);
    $row = $stmt->fetch();
    if (!$row) json_error('Clínica não encontrada.', 404);
    json_ok($row);
}

if ($method === 'POST') {
    auth_role('admin');
    $b = body();
    if (empty($b['nome']) || trim($b['nome']) === '') json_error('Nome obrigatório.', 400);

    $nome = trim(substr($b['nome'], 0, 255));
    $pdo->prepare('UPDATE clinicas SET nome = ? WHERE id = ?')->execute([$nome, $clinica_id]);

    auditar((string)$payload['sub'], 'atualizar', 'clinicas', (string)$clinica_id, null, ['nome' => $nome], $clinica_id);
    json_ok(['salvo' => true, 'nome' => $nome]);
}

json_error('Método não permitido.', 405);
