<?php
/**
 * PsiAiCo — Inicia o fluxo OAuth2 do Google Calendar.
 * Requer: auth admin.
 */

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/google_calendar.php';

$method = $_SERVER['REQUEST_METHOD'];

// ── DELETE — desconectar (revogar tokens) ──────────────────────────────────
if ($method === 'DELETE') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    $payload    = auth_required();
    auth_role('admin');
    $clinica_id = clinica_id($payload);
    $pdo        = db();

    $cfg = google_config($clinica_id);
    $token = $cfg['google_access_token'] ?: $cfg['google_refresh_token'];

    // Revoga junto ao Google (melhor esforço)
    if ($token) {
        $ch = curl_init('https://oauth2.googleapis.com/revoke?token=' . urlencode($token));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '']);
        curl_exec($ch);
        curl_close($ch);
    }

    // Remove tokens do banco
    $pdo->prepare(
        "DELETE FROM configuracoes
         WHERE clinica_id = ? AND chave IN ('google_access_token','google_refresh_token','google_account_email')"
    )->execute([$clinica_id]);

    json_ok(['desconectado' => true]);
}

// ── GET — iniciar OAuth2 ───────────────────────────────────────────────────
if ($method === 'OPTIONS') { http_response_code(204); exit; }

// Browser navega direto (sem Authorization header): aceita token via ?t=
$base_redirect = (defined('APP_BASE') ? APP_BASE : '/psiaico') . '/pages/clinica.php';

$jwt_token = null;
// 1. Header padrão
$header_auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (!$header_auth && function_exists('apache_request_headers')) {
    $h = apache_request_headers();
    $header_auth = $h['Authorization'] ?? '';
}
if (preg_match('/^Bearer\s+(.+)$/i', $header_auth, $m)) {
    $jwt_token = $m[1];
}
// 2. Query param fallback (usado no redirect do browser)
if (!$jwt_token && !empty($_GET['t'])) {
    $jwt_token = $_GET['t'];
}

require_once __DIR__ . '/../../includes/jwt.php';
$payload = $jwt_token ? jwt_decode($jwt_token) : null;
if (!$payload) {
    header('Location: ' . $base_redirect . '?google_error=auth_required');
    exit;
}
if (!in_array($payload['perfil'], ['admin', 'superadmin'], true)) {
    header('Location: ' . $base_redirect . '?google_error=acesso_negado');
    exit;
}
$clinica_id = clinica_id($payload);

$cfg = google_config($clinica_id);

if (empty($cfg['google_client_id'])) {
    // Redireciona de volta com erro
    $base = defined('APP_BASE') ? APP_BASE : '/psiaico';
    header('Location: ' . $base . '/pages/clinica.php?google_error=client_id_missing');
    exit;
}

if (defined('APP_PUBLIC_URL')) {
    $redirect_uri = APP_PUBLIC_URL . '/api/google/callback.php';
} else {
    // Detecta HTTPS mesmo em servidores com proxy reverso (ex: Hostinger)
    $proto = 'http';
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        $proto = 'https';
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $proto = $_SERVER['HTTP_X_FORWARDED_PROTO'];
    }
    $redirect_uri = $proto . '://' . $_SERVER['HTTP_HOST']
        . (defined('APP_BASE') ? APP_BASE : '/psiaico')
        . '/api/google/callback.php';
}

$params = http_build_query([
    'client_id'     => $cfg['google_client_id'],
    'redirect_uri'  => $redirect_uri,
    'response_type' => 'code',
    'scope'         => 'https://www.googleapis.com/auth/calendar.events',
    'access_type'   => 'offline',
    'prompt'        => 'consent',
    'state'         => (string)$clinica_id,
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
exit;
