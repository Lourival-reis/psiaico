<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/alertas.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$clinica_id = clinica_id($payload);

// GET — lista alertas não lidos
if ($method === 'GET') {
    json_ok(alertas_pendentes($clinica_id));
}

// PUT — marcar como lidos
if ($method === 'PUT') {
    $b   = body();
    $ids = !empty($b['ids']) ? array_map('intval', (array)$b['ids']) : null;
    alertas_marcar_lidos($clinica_id, $ids);
    json_ok(['lido' => true]);
}

json_error('Método não permitido.', 405);
