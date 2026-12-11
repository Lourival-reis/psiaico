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

$item = $pdo->prepare('SELECT * FROM lista_espera WHERE id = ?');
$item->execute([$id]);
$item = $item->fetch();
if (!$item) json_error('Não encontrado.', 404);

if ($method === 'PUT') {
    $b = body();
    if (!empty($b['atendido'])) {
        $pdo->prepare('UPDATE lista_espera SET atendido_em = NOW() WHERE id = ?')->execute([$id]);
        auditar((string)$payload['sub'], 'atender', 'lista_espera', $id, $item, null, $clinica_id);
        json_ok(['atendido' => true]);
    }
    json_error('Nenhuma ação reconhecida.', 400);
}

if ($method === 'DELETE') {
    $pdo->prepare('DELETE FROM lista_espera WHERE id = ?')->execute([$id]);
    auditar((string)$payload['sub'], 'remover', 'lista_espera', $id, $item, null, $clinica_id);
    json_ok(['removido' => true]);
}

json_error('Método não permitido.', 405);
