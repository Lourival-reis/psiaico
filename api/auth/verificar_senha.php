<?php
// api/auth/verificar_senha.php — Verifica senha e emite token clínico (30 min)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/jwt.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';

require_method('POST');

$payload = auth_required();

$body = body();
$senha = $body['senha'] ?? '';

if (!$senha) {
    json_error('Senha é obrigatória.', 400);
}

$pdo  = db();
$stmt = $pdo->prepare('SELECT senha_hash FROM usuarios WHERE id = ? AND ativo = 1');
$stmt->execute([$payload['sub']]);
$user = $stmt->fetch();

if (!$user || !password_verify($senha, $user['senha_hash'])) {
    json_error('Senha incorreta.', 401);
}

// Emite token clínico com TTL de 30 minutos
$clinica_id  = clinica_id($payload);
$psicologa_id = $payload['psi_id'] ?? null;

// jwt_encode usa JWT_TTL por padrão; criamos manualmente para TTL custom
require_once __DIR__ . '/../../includes/config.php';
$now = time();
$clinical_payload = [
    'type'        => 'clinical',
    'sub'         => $payload['sub'],
    'perfil'      => $payload['perfil'],
    'psicologa_id'=> $psicologa_id,
    'clinica_id'  => $clinica_id,
    'iat'         => $now,
    'exp'         => $now + 1800, // 30 minutos
];

// Encode manual para controlar exp sem usar JWT_TTL
function base64url_encode_local(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

$header  = base64url_encode_local(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
$body_b64 = base64url_encode_local(json_encode($clinical_payload));
$sig     = base64url_encode_local(hash_hmac('sha256', "$header.$body_b64", JWT_SECRET, true));
$token_clinico = "$header.$body_b64.$sig";

json_ok(['token_clinico' => $token_clinico]);
