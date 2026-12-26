<?php
/**
 * PsiAiCo — Callback OAuth2 do Google Calendar.
 * Troca o code por tokens e persiste no banco.
 */

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/google_calendar.php';

$base = defined('APP_BASE') ? APP_BASE : '/psiaico';
$redirect_page = $base . '/pages/clinica.php';

// Erros retornados pelo Google
if (!empty($_GET['error'])) {
    header('Location: ' . $redirect_page . '?google_error=' . urlencode($_GET['error']));
    exit;
}

$code       = $_GET['code']  ?? '';
$clinica_id = (int)($_GET['state'] ?? 0);

if (!$code || !$clinica_id) {
    header('Location: ' . $redirect_page . '?google_error=invalid_callback');
    exit;
}

$cfg = google_config($clinica_id);

if (empty($cfg['google_client_id']) || empty($cfg['google_client_secret'])) {
    header('Location: ' . $redirect_page . '?google_error=client_not_configured');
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

// Troca o code pelo par access_token + refresh_token
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $code,
        'client_id'     => $cfg['google_client_id'],
        'client_secret' => $cfg['google_client_secret'],
        'redirect_uri'  => $redirect_uri,
        'grant_type'    => 'authorization_code',
    ]),
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_TIMEOUT    => 15,
]);
$resp = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http !== 200 || !$resp) {
    error_log('[Google OAuth] token exchange failed HTTP ' . $http . ': ' . $resp);
    header('Location: ' . $redirect_page . '?google_error=token_exchange_failed');
    exit;
}

$data = json_decode($resp, true);
$access_token  = $data['access_token']  ?? null;
$refresh_token = $data['refresh_token'] ?? null;

if (!$access_token || !$refresh_token) {
    error_log('[Google OAuth] tokens ausentes na resposta: ' . $resp);
    header('Location: ' . $redirect_page . '?google_error=tokens_missing');
    exit;
}

$pdo = db();

// Busca o e-mail da conta Google conectada
$google_email = '';
$ch2 = curl_init('https://www.googleapis.com/oauth2/v2/userinfo');
curl_setopt_array($ch2, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $access_token],
    CURLOPT_TIMEOUT        => 10,
]);
$resp2 = curl_exec($ch2);
curl_close($ch2);
if ($resp2) {
    $userinfo = json_decode($resp2, true);
    $google_email = $userinfo['email'] ?? '';
}

// Persiste tokens + e-mail da conta
$salvar = [
    'google_access_token'  => $access_token,
    'google_refresh_token' => $refresh_token,
];
if ($google_email) {
    $salvar['google_account_email'] = $google_email;
}

foreach ($salvar as $chave => $valor) {
    $pdo->prepare(
        "INSERT INTO configuracoes (clinica_id, chave, valor)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)"
    )->execute([$clinica_id, $chave, $valor]);
}

header('Location: ' . $redirect_page . '?google_success=1');
exit;
