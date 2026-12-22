<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_required();
auth_role('admin');

$pdo        = db();
$clinica_id = clinica_id($payload);

if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $total = 0;
    try {
        $stmt = $pdo->prepare('DELETE FROM whatsapp_conversas WHERE clinica_id = ?');
        $stmt->execute([$clinica_id]);
        $total = $stmt->rowCount();
    } catch (Throwable $e) {
        // Tabela pode não existir nesta versão do schema — ignora
    }

    auditar((string)$payload['sub'], 'zerar', 'whatsapp_conversas', 'all', null, ['total' => $total], $clinica_id);
    json_ok(['total' => $total]);
}

json_error('Método não permitido.', 405);
