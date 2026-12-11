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
$id         = (int)($_GET['id'] ?? 0);
if (!$id) json_error('ID inválido.', 400);

$stmt = $pdo->prepare(
    'SELECT d.* FROM disponibilidades d
     JOIN psicologas p ON p.id = d.psicologa_id
     WHERE d.id = ? AND p.clinica_id = ?'
);
$stmt->execute([$id, $clinica_id]);
$disp = $stmt->fetch();
if (!$disp) json_error('Não encontrado.', 404);

if ($method === 'GET') {
    json_ok($disp);
}

if ($method === 'DELETE') {
    auth_role('admin', 'psicologa');
    $pdo->prepare('DELETE FROM disponibilidades WHERE id = ?')->execute([$id]);
    auditar((string)$payload['sub'], 'excluir', 'disponibilidades', $id, $disp, null, $clinica_id);
    json_ok(['excluido' => true]);
}

json_error('Método não permitido.', 405);
