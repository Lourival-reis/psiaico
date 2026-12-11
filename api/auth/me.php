<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

require_method('GET');

$payload = auth_required();
$pdo     = db();
$stmt    = $pdo->prepare('SELECT id, email, perfil, psicologa_id, criado_em FROM usuarios WHERE id = ?');
$stmt->execute([$payload['sub']]);
$user = $stmt->fetch();

if (!$user) json_error('Usuário não encontrado.', 404);

json_ok($user);
