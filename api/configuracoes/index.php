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
    $stmt = $pdo->prepare('SELECT chave, valor, descricao FROM configuracoes WHERE clinica_id = ? ORDER BY chave');
    $stmt->execute([$clinica_id]);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    auth_role('admin');
    $b = body();
    if (!$b) json_error('Nenhum dado enviado.', 400);

    $stmt = $pdo->prepare(
        'INSERT INTO configuracoes (clinica_id, chave, valor)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
    );
    foreach ($b as $chave => $valor) {
        $stmt->execute([$clinica_id, trim($chave), trim((string)$valor)]);
    }
    auditar((string)$payload['sub'], 'atualizar', 'configuracoes', 'batch', null, $b, $clinica_id);
    json_ok(['salvo' => true]);
}

json_error('Método não permitido.', 405);
