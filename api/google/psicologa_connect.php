<?php
/**
 * PsiAiCo — Inicia o fluxo OAuth2 do Google Calendar por profissional.
 *
 * GET  ?t=JWT[&psicologa_id=X]  → redireciona para Google OAuth
 *   - Admin deve passar psicologa_id; psicóloga usa sua própria conta.
 *
 * DELETE ?t=JWT[&psicologa_id=X] → revoga tokens e desconecta
 * PATCH  ?t=JWT[&psicologa_id=X] → alterna google_sync_enabled
 *   body: {"google_sync_enabled": true|false}
 */

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/google_calendar.php';
require_once __DIR__ . '/../../includes/jwt.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

$base = defined('APP_BASE') ? APP_BASE : '/psiaico';

// ── Leitura do JWT (header ou query param) ────────────────────────────────
$jwt_token = null;
$header_auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if (!$header_auth && function_exists('apache_request_headers')) {
    $h = apache_request_headers();
    $header_auth = $h['Authorization'] ?? '';
}
if (preg_match('/^Bearer\s+(.+)$/i', $header_auth, $m)) {
    $jwt_token = $m[1];
}
if (!$jwt_token && !empty($_GET['t'])) {
    $jwt_token = $_GET['t'];
}

$payload = $jwt_token ? jwt_decode($jwt_token) : null;
if (!$payload) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        header('Location: ' . $base . '/pages/psicologas.php?google_psi_error=auth_required');
        exit;
    }
    json_error('Não autenticado.', 401);
}

$perfil = $payload['perfil'] ?? '';
if (!in_array($perfil, ['admin', 'superadmin', 'psicologa'], true)) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        header('Location: ' . $base . '/pages/psicologas.php?google_psi_error=acesso_negado');
        exit;
    }
    json_error('Acesso negado.', 403);
}

$clinica_id = clinica_id($payload);
$pdo        = db();

// Determina qual profissional
if (in_array($perfil, ['admin', 'superadmin'], true)) {
    $psicologa_id = (int)($_GET['psicologa_id'] ?? 0);
    if (!$psicologa_id) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            header('Location: ' . $base . '/pages/psicologas.php?google_psi_error=psicologa_id_missing');
            exit;
        }
        json_error('psicologa_id obrigatório.', 400);
    }
} else {
    // Psicóloga só pode conectar sua própria conta
    $psicologa_id = (int)($payload['psi_id'] ?? 0);
    if (!$psicologa_id) json_error('Profissional não vinculada ao usuário.', 400);
}

// Verifica se profissional pertence à clínica
$stmtChk = $pdo->prepare('SELECT id FROM psicologas WHERE id = ? AND clinica_id = ?');
$stmtChk->execute([$psicologa_id, $clinica_id]);
if (!$stmtChk->fetch()) {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        header('Location: ' . $base . '/pages/psicologas.php?google_psi_error=psicologa_not_found');
        exit;
    }
    json_error('Profissional não encontrada.', 404);
}

$method = $_SERVER['REQUEST_METHOD'];

// ── DELETE — desconectar ───────────────────────────────────────────────────
if ($method === 'DELETE') {
    $stmtCfg = $pdo->prepare('SELECT google_access_token, google_refresh_token FROM psicologas WHERE id = ?');
    $stmtCfg->execute([$psicologa_id]);
    $psi_row = $stmtCfg->fetch();

    $token_to_revoke = $psi_row['google_access_token'] ?: $psi_row['google_refresh_token'];
    if ($token_to_revoke) {
        $ch = curl_init('https://oauth2.googleapis.com/revoke?token=' . urlencode($token_to_revoke));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '']);
        curl_exec($ch);
        curl_close($ch);
    }

    $pdo->prepare(
        'UPDATE psicologas
         SET google_sync_enabled = 0,
             google_account_email = NULL,
             google_access_token = NULL,
             google_refresh_token = NULL,
             google_token_expiry = NULL
         WHERE id = ?'
    )->execute([$psicologa_id]);

    json_ok(['desconectado' => true]);
}

// ── PATCH — alternar sync_enabled ─────────────────────────────────────────
if ($method === 'PATCH') {
    $b = body();
    if (!array_key_exists('google_sync_enabled', $b)) json_error('Campo google_sync_enabled obrigatório.', 400);

    $pdo->prepare('UPDATE psicologas SET google_sync_enabled = ? WHERE id = ?')
        ->execute([$b['google_sync_enabled'] ? 1 : 0, $psicologa_id]);

    json_ok(['google_sync_enabled' => (bool)$b['google_sync_enabled']]);
}

// ── GET — iniciar OAuth2 ──────────────────────────────────────────────────
$cfg = google_config($clinica_id);

if (empty($cfg['google_client_id'])) {
    header('Location: ' . $base . '/pages/psicologas.php?google_psi_error=client_id_missing');
    exit;
}

$redirect_uri = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
    . '://' . $_SERVER['HTTP_HOST']
    . $base . '/api/google/psicologa_callback.php';

// State assinado: psicologa_id:hmac para prevenir CSRF
$hmac  = hash_hmac('sha256', (string)$psicologa_id, APP_KEY);
$state = $psicologa_id . ':' . $hmac;

$params = http_build_query([
    'client_id'     => $cfg['google_client_id'],
    'redirect_uri'  => $redirect_uri,
    'response_type' => 'code',
    'scope'         => implode(' ', [
        'https://www.googleapis.com/auth/calendar.events',
        'https://www.googleapis.com/auth/calendar.readonly',
    ]),
    'access_type'   => 'offline',
    'prompt'        => 'consent',
    'state'         => $state,
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
exit;
