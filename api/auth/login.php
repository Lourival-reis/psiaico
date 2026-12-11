<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/jwt.php';
require_once __DIR__ . '/../../includes/response.php';

require_method('POST');

$body  = body();
$email = trim($body['email'] ?? '');
$senha = $body['senha'] ?? '';

if (!$email || !$senha) {
    json_error('E-mail e senha são obrigatórios.');
}

$pdo  = db();
$stmt = $pdo->prepare('SELECT * FROM usuarios WHERE email = ? AND ativo = 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($senha, $user['senha_hash'])) {
    json_error('Credenciais inválidas.', 401);
}

$token = jwt_encode([
    'sub'        => $user['id'],
    'email'      => $user['email'],
    'nome'       => $user['nome'] ?? $user['email'],
    'perfil'     => $user['perfil'],
    'psi_id'     => $user['psicologa_id'],
    'clinica_id' => $user['clinica_id'],
]);

json_ok([
    'token'   => $token,
    'usuario' => [
        'id'          => $user['id'],
        'email'       => $user['email'],
        'nome'        => $user['nome'] ?? $user['email'],
        'perfil'      => $user['perfil'],
        'psicologa_id'=> $user['psicologa_id'],
        'clinica_id'  => $user['clinica_id'],
    ],
]);
