<?php
// api/whatsapp/embedded-signup.php — Backend do WhatsApp Embedded Signup
// Recebe code + IDs da página pública, troca por token, valida e salva a clínica.
// Não requer JWT — é chamado pelo browser da clínica durante o onboarding.

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/whatsapp.php';

// Fallbacks para constantes novas ainda não presentes no config.php de produção
if (!defined('META_APP_ID'))     define('META_APP_ID',     '');
if (!defined('META_APP_SECRET')) define('META_APP_SECRET', '');
if (!defined('APP_KEY'))         define('APP_KEY',         '');

header('Content-Type: application/json; charset=utf-8');

// Log interno — sem token, sem conteúdo sensível
function _es_log(string $nivel, string $msg, array $ctx = []): void {
    $logdir  = __DIR__ . '/../../logs';
    $logfile = $logdir . '/embedded_signup.log';
    if (!is_dir($logdir)) @mkdir($logdir, 0755, true);
    if (@filesize($logfile) > 2 * 1024 * 1024) {
        @rename($logfile, $logfile . '.' . date('Ymd_His') . '.bak');
    }
    // Remove campos sensíveis do contexto
    unset($ctx['access_token'], $ctx['token'], $ctx['code']);
    $line = '[' . date('Y-m-d H:i:s') . '] [' . $nivel . '] ' . $msg;
    if ($ctx) $line .= ' ' . json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    @file_put_contents($logfile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function _es_responder(bool $ok, string $msg = '', int $http = 200): never {
    http_response_code($http);
    echo json_encode(['ok' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Aceita apenas POST ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    _es_responder(false, 'Método não permitido', 405);
}

$body = json_decode(file_get_contents('php://input'), true) ?? [];

$code            = trim($body['code']            ?? '');
$waba_id_hint    = trim($body['waba_id']         ?? '');
$phone_id_hint   = trim($body['phone_number_id'] ?? '');
$business_id_hint = trim($body['business_id']    ?? '');
$link_token      = trim($body['link_token']      ?? '');
$conn_type_hint  = in_array($body['connection_type'] ?? '', ['api','coexistence'], true)
                    ? $body['connection_type'] : 'api';

// Valida formato mínimo do code (não confiar em dados do browser)
if (!$code || strlen($code) < 10 || !preg_match('/^[\w\-]+$/', $code)) {
    _es_log('ERRO', 'code inválido recebido');
    _es_responder(false, 'Código de autorização inválido.', 400);
}

// ── 1. Troca o código por token (expira em minutos — fazer primeiro) ──────────
_es_log('INFO', 'Iniciando troca de código', ['waba_hint' => $waba_id_hint, 'link_token' => $link_token]);

$url_token = 'https://graph.facebook.com/' . WA_API_VERSION . '/oauth/access_token'
    . '?client_id='     . urlencode(META_APP_ID)
    . '&client_secret=' . urlencode(META_APP_SECRET)
    . '&code='          . urlencode($code);

$ch = curl_init($url_token);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
$resp_token = curl_exec($ch);
$http_token = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err_token  = curl_error($ch);
curl_close($ch);

if ($err_token || $http_token !== 200) {
    _es_log('ERRO', 'Falha na troca de código', ['http' => $http_token, 'curl_err' => $err_token]);
    _es_responder(false, 'Falha ao autenticar com a Meta. Tente novamente.');
}

$token_data   = json_decode($resp_token, true);
$access_token = $token_data['access_token'] ?? '';
if (!$access_token) {
    _es_log('ERRO', 'Token vazio na resposta da Meta');
    _es_responder(false, 'Falha ao obter token de acesso. Tente novamente.');
}

$token_expiry = isset($token_data['expires_in'])
    ? date('Y-m-d H:i:s', time() + (int)$token_data['expires_in'])
    : null; // tokens de sistema não expiram

// ── 2. Valida e obtém dados da conta via Graph API (não confia no browser) ───
// Busca a WABA e o número de telefone com o token recém-obtido

// 2a. Info da WABA
// O SDK da Meta pode não enviar waba_id via postMessage — descobrir pelo token quando necessário
$waba_id = $waba_id_hint;
if (!$waba_id) {
    // Descobre as WABAs associadas ao token (fallback quando o SDK não envia waba_id)
    $ch = curl_init('https://graph.facebook.com/' . WA_API_VERSION
        . '/me/whatsapp_business_accounts?fields=id,name&limit=5');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $access_token],
    ]);
    $resp_disc = curl_exec($ch);
    $http_disc = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_disc === 200) {
        $wabas = json_decode($resp_disc, true)['data'] ?? [];
        if (!empty($wabas)) {
            $waba_id = $wabas[0]['id'];
            _es_log('INFO', 'WABA descoberta via token', ['waba_id' => $waba_id, 'total' => count($wabas)]);
        }
    }

    if (!$waba_id) {
        _es_log('ERRO', 'Não foi possível descobrir WABA pelo token', ['http' => $http_disc, 'resp' => $resp_disc]);
        _es_responder(false, 'Não foi possível identificar sua conta WhatsApp Business. Tente novamente.');
    }
}

if ($waba_id) {
    $ch = curl_init('https://graph.facebook.com/' . WA_API_VERSION . '/' . $waba_id
        . '?fields=id,name,currency,message_template_namespace');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $access_token],
    ]);
    $resp_waba = curl_exec($ch);
    $http_waba = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_waba !== 200) {
        _es_log('ERRO', 'Falha ao validar WABA', ['waba_id' => $waba_id, 'http' => $http_waba]);
        _es_upsert_conta([
            'clinica_id' => _es_clinica_por_link_token($link_token),
            'business_id' => $business_id_hint, 'waba_id' => $waba_id,
            'phone_number_id' => $phone_id_hint, 'display_phone_number' => null,
            'display_name' => null, 'access_token' => wa_token_encrypt($access_token),
            'token_expiry' => $token_expiry, 'connection_type' => $conn_type_hint,
            'status' => 'error', 'error_step' => 'validar_waba', 'link_token' => $link_token,
        ]);
        _es_responder(false, 'Não foi possível validar a conta WhatsApp. Um administrador será notificado.');
    }
    $waba_data = json_decode($resp_waba, true);
    $waba_id   = $waba_data['id'] ?? $waba_id;
}

// 2b. Números de telefone da WABA
$phone_number_id    = $phone_id_hint;
$display_phone      = null;
$display_name       = null;
$real_business_id   = $business_id_hint;

if ($waba_id) {
    $ch = curl_init('https://graph.facebook.com/' . WA_API_VERSION . '/' . $waba_id
        . '/phone_numbers?fields=id,display_phone_number,verified_name,code_verification_status,quality_rating');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $access_token],
    ]);
    $resp_phones = curl_exec($ch);
    $http_phones = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_phones === 200) {
        $phones = json_decode($resp_phones, true)['data'] ?? [];
        // Se o frontend já mandou o phone_number_id, usa o que bate; senão pega o primeiro
        $matched = null;
        foreach ($phones as $ph) {
            if (!$phone_number_id || $ph['id'] === $phone_number_id) {
                $matched = $ph;
                break;
            }
        }
        if (!$matched && !empty($phones)) $matched = $phones[0];
        if ($matched) {
            $phone_number_id = $matched['id'];
            $display_phone   = $matched['display_phone_number'] ?? null;
            $display_name    = $matched['verified_name']        ?? null;
        }
    }
}

if (!$phone_number_id) {
    _es_log('ERRO', 'phone_number_id não resolvido', ['waba_id' => $waba_id]);
    _es_responder(false, 'Não foi possível identificar o número de telefone. Tente novamente.');
}

_es_log('INFO', 'Conta validada', [
    'waba_id'        => $waba_id,
    'phone_number_id'=> $phone_number_id,
    'display_phone'  => $display_phone,
    'connection_type'=> $conn_type_hint,
]);

// ── 3. Resolve clinica_id pelo link_token ─────────────────────────────────────
$clinica_id = _es_clinica_por_link_token($link_token);

// ── 4. Salva/atualiza no banco (upsert por phone_number_id) ──────────────────
$ok_save = _es_upsert_conta([
    'clinica_id'           => $clinica_id,
    'business_id'          => $real_business_id,
    'waba_id'              => $waba_id,
    'phone_number_id'      => $phone_number_id,
    'display_phone_number' => $display_phone,
    'display_name'         => $display_name,
    'access_token'         => wa_token_encrypt($access_token),
    'token_expiry'         => $token_expiry,
    'connection_type'      => $conn_type_hint,
    'status'               => 'pending',
    'error_step'           => null,
    'link_token'           => $link_token ?: null,
]);

if (!$ok_save) {
    _es_log('ERRO', 'Falha ao salvar conta no banco');
    _es_responder(false, 'Erro ao salvar. Tente novamente.');
}

// ── 5. Assina os webhooks da conta da clínica ─────────────────────────────────
$ch = curl_init('https://graph.facebook.com/' . WA_API_VERSION . '/' . $waba_id . '/subscribed_apps');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . $access_token,
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => '{}',
]);
$resp_sub = curl_exec($ch);
$http_sub = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_sub !== 200) {
    _es_log('AVISO', 'Falha ao assinar webhook', ['waba_id' => $waba_id, 'http' => $http_sub, 'resp' => $resp_sub]);
    _es_atualizar_status($phone_number_id, 'error', 'assinar_webhook');
    _es_responder(false, 'WhatsApp autenticado mas não foi possível registrar o webhook. Entre em contato com a Contar.');
}

_es_log('INFO', 'Webhook assinado', ['waba_id' => $waba_id]);

// ── 6. Registra o número (apenas se não for coexistência) ─────────────────────
if ($conn_type_hint !== 'coexistence') {
    $ch = curl_init('https://graph.facebook.com/' . WA_API_VERSION . '/' . $phone_number_id . '/register');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $access_token,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode(['messaging_product' => 'whatsapp', 'pin' => '000000']),
    ]);
    $resp_reg = curl_exec($ch);
    $http_reg = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_reg !== 200) {
        // Pode já estar registrado — não falha o fluxo; loga e continua
        $reg_data = json_decode($resp_reg, true);
        $reg_ec   = $reg_data['error']['code'] ?? 0;
        _es_log('AVISO', 'Falha ao registrar número (pode já estar registrado)',
            ['phone_number_id' => $phone_number_id, 'http' => $http_reg, 'code' => $reg_ec]);
    } else {
        _es_log('INFO', 'Número registrado', ['phone_number_id' => $phone_number_id]);
    }
}

// ── 7. Marca como conectado ───────────────────────────────────────────────────
_es_atualizar_status($phone_number_id, 'connected', null);

_es_log('INFO', 'Embedded Signup concluído com sucesso', [
    'phone_number_id' => $phone_number_id,
    'display_phone'   => $display_phone,
    'clinica_id'      => $clinica_id,
]);

_es_responder(true, 'WhatsApp conectado com sucesso!');

// ── Funções auxiliares ────────────────────────────────────────────────────────

function _es_clinica_por_link_token(string $token): ?int {
    if (!$token) return null;
    $stmt = db()->prepare(
        "SELECT id FROM clinicas WHERE wa_link_token = ? LIMIT 1"
    );
    // wa_link_token é gerado no painel admin — se a coluna não existir, retorna null silenciosamente
    try {
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        return $row ? (int)$row['id'] : null;
    } catch (Throwable $e) {
        return null;
    }
}

function _es_upsert_conta(array $d): bool {
    $pdo = db();
    try {
        $pdo->prepare("
            INSERT INTO whatsapp_contas
              (clinica_id, business_id, waba_id, phone_number_id,
               display_phone_number, display_name, access_token, token_expiry,
               connection_type, status, error_step, link_token, connected_at)
            VALUES
              (:clinica_id, :business_id, :waba_id, :phone_number_id,
               :display_phone_number, :display_name, :access_token, :token_expiry,
               :connection_type, :status, :error_step, :link_token, NOW())
            ON DUPLICATE KEY UPDATE
              clinica_id           = COALESCE(VALUES(clinica_id), clinica_id),
              business_id          = VALUES(business_id),
              waba_id              = VALUES(waba_id),
              display_phone_number = VALUES(display_phone_number),
              display_name         = VALUES(display_name),
              access_token         = VALUES(access_token),
              token_expiry         = VALUES(token_expiry),
              connection_type      = VALUES(connection_type),
              status               = VALUES(status),
              error_step           = VALUES(error_step),
              link_token           = COALESCE(VALUES(link_token), link_token),
              connected_at         = NOW()
        ")->execute([
            ':clinica_id'           => $d['clinica_id'],
            ':business_id'          => $d['business_id'],
            ':waba_id'              => $d['waba_id'],
            ':phone_number_id'      => $d['phone_number_id'],
            ':display_phone_number' => $d['display_phone_number'],
            ':display_name'         => $d['display_name'],
            ':access_token'         => $d['access_token'],
            ':token_expiry'         => $d['token_expiry'],
            ':connection_type'      => $d['connection_type'],
            ':status'               => $d['status'],
            ':error_step'           => $d['error_step'],
            ':link_token'           => $d['link_token'],
        ]);
        return true;
    } catch (Throwable $e) {
        _es_log('ERRO', 'upsert_conta: ' . $e->getMessage());
        return false;
    }
}

function _es_atualizar_status(string $phone_number_id, string $status, ?string $error_step): void {
    try {
        $extra = $status === 'connected' ? ', connected_at = NOW()' : '';
        db()->prepare(
            "UPDATE whatsapp_contas SET status = ?, error_step = ? $extra WHERE phone_number_id = ?"
        )->execute([$status, $error_step, $phone_number_id]);
    } catch (Throwable $e) {
        _es_log('ERRO', 'atualizar_status: ' . $e->getMessage());
    }
}
