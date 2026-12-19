<?php
/**
 * PsiAiCo — Callback OAuth2 do Google Calendar por profissional.
 * Troca o code por tokens e persiste na tabela psicologas.
 */

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/google_calendar.php';

$base = defined('APP_BASE') ? APP_BASE : '/psiaico';
// Redirect para psicologas.php (admin) ou minha-conta.php (profissional)
// Determinado após validar state; fallback inicial para minha-conta
$redirect_page = $base . '/pages/minha-conta.php';

// Erros retornados pelo Google
if (!empty($_GET['error'])) {
    header('Location: ' . $redirect_page . '?google_psi_error=' . urlencode($_GET['error']));
    exit;
}

$code  = $_GET['code']  ?? '';
$state = $_GET['state'] ?? '';

if (!$code || !$state) {
    header('Location: ' . $redirect_page . '?google_psi_error=invalid_callback');
    exit;
}

// Valida state: "psicologa_id:hmac"
$parts = explode(':', $state, 2);
if (count($parts) !== 2) {
    header('Location: ' . $redirect_page . '?google_psi_error=invalid_state');
    exit;
}
[$psicologa_id_str, $hmac_recebido] = $parts;
$psicologa_id = (int)$psicologa_id_str;

$hmac_esperado = hash_hmac('sha256', (string)$psicologa_id, APP_KEY);
if (!hash_equals($hmac_esperado, $hmac_recebido)) {
    header('Location: ' . $redirect_page . '?google_psi_error=invalid_state');
    exit;
}

$pdo = db();

// Busca clinica_id, perfil original e verifica que a profissional existe
$stmtPsi = $pdo->prepare('SELECT p.clinica_id, u.perfil
    FROM psicologas p
    LEFT JOIN usuarios u ON u.psicologa_id = p.id
    WHERE p.id = ? LIMIT 1');
$stmtPsi->execute([$psicologa_id]);
$psi_row = $stmtPsi->fetch();
// Redireciona admin de volta para psicologas.php, profissional para minha-conta.php
if (($psi_row['perfil'] ?? '') !== 'psicologa') {
    $redirect_page = $base . '/pages/psicologas.php';
}
if (!$psi_row) {
    header('Location: ' . $redirect_page . '?google_psi_error=psicologa_not_found');
    exit;
}
$clinica_id = (int)$psi_row['clinica_id'];

$cfg = google_config($clinica_id);
if (empty($cfg['google_client_id']) || empty($cfg['google_client_secret'])) {
    header('Location: ' . $redirect_page . '?google_psi_error=client_not_configured');
    exit;
}

$redirect_uri = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . $_SERVER['HTTP_HOST']
    . $base . '/api/google/psicologa_callback.php';

// Troca o code por access_token + refresh_token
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
    error_log('[GCal PSI] token exchange failed HTTP ' . $http . ': ' . $resp);
    header('Location: ' . $redirect_page . '?google_psi_error=token_exchange_failed');
    exit;
}

$data          = json_decode($resp, true);
$access_token  = $data['access_token']  ?? null;
$refresh_token = $data['refresh_token'] ?? null;

if (!$access_token || !$refresh_token) {
    error_log('[GCal PSI] tokens ausentes psi=' . $psicologa_id . ': ' . $resp);
    header('Location: ' . $redirect_page . '?google_psi_error=tokens_missing');
    exit;
}

$expiry = date('Y-m-d H:i:s', time() + (int)($data['expires_in'] ?? 3600) - 60);

// Busca e-mail da conta Google conectada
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
    $userinfo     = json_decode($resp2, true);
    $google_email = $userinfo['email'] ?? '';
}

// Persiste tokens na tabela psicologas
$pdo->prepare(
    'UPDATE psicologas
     SET google_access_token  = ?,
         google_refresh_token = ?,
         google_token_expiry  = ?,
         google_account_email = ?,
         google_sync_enabled  = 1
     WHERE id = ?'
)->execute([$access_token, $refresh_token, $expiry, $google_email, $psicologa_id]);

$success_params = '?google_psi_success=1&psi_id=' . $psicologa_id;
header('Location: ' . $redirect_page . $success_params);
exit;
