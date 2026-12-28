<?php
/**
 * PsiAiCo — Google Calendar por profissional
 *
 * Tokens OAuth ficam na tabela `psicologas` (por profissional).
 * As credenciais do app (client_id / client_secret) continuam sendo
 * as da clínica, armazenadas em `configuracoes`.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/google_calendar.php'; // reutiliza google_config() para client creds

// ---------------------------------------------------------------------------
// Configuração e tokens por profissional
// ---------------------------------------------------------------------------

/**
 * Retorna os dados de sync do Google para uma profissional.
 */
function psi_google_config(int $psicologa_id, PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT google_sync_enabled, google_account_email,
                google_access_token, google_refresh_token,
                google_token_expiry, google_calendar_id,
                clinica_id
         FROM psicologas WHERE id = ?'
    );
    $stmt->execute([$psicologa_id]);
    $row = $stmt->fetch();

    return [
        'sync_enabled'   => (bool)($row['google_sync_enabled'] ?? false),
        'account_email'  => $row['google_account_email']  ?? '',
        'access_token'   => $row['google_access_token']   ?? '',
        'refresh_token'  => $row['google_refresh_token']  ?? '',
        'token_expiry'   => $row['google_token_expiry']   ?? null,
        'calendar_id'    => $row['google_calendar_id']    ?: 'primary',
        'clinica_id'     => (int)($row['clinica_id']      ?? 0),
    ];
}

/**
 * Usa o refresh_token da profissional para obter um novo access_token.
 */
function psi_google_refresh_token(int $psicologa_id, int $clinica_id, PDO $pdo): ?string
{
    $cfg     = psi_google_config($psicologa_id, $pdo);
    $app_cfg = google_config($clinica_id);

    if (empty($cfg['refresh_token']) ||
        empty($app_cfg['google_client_id']) ||
        empty($app_cfg['google_client_secret'])) {
        return null;
    }

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'client_id'     => $app_cfg['google_client_id'],
            'client_secret' => $app_cfg['google_client_secret'],
            'refresh_token' => $cfg['refresh_token'],
            'grant_type'    => 'refresh_token',
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT    => 15,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    if (!$resp) return null;
    $data  = json_decode($resp, true);
    $token = $data['access_token'] ?? null;
    if (!$token) {
        error_log('[GCal PSI] refresh_token falhou para psicologa_id=' . $psicologa_id . ': ' . $resp);
        return null;
    }

    $expiry = date('Y-m-d H:i:s', time() + (int)($data['expires_in'] ?? 3600) - 60);
    $pdo->prepare(
        'UPDATE psicologas SET google_access_token = ?, google_token_expiry = ? WHERE id = ?'
    )->execute([$token, $expiry, $psicologa_id]);

    return $token;
}

/**
 * Retorna um access_token válido para a profissional, renovando se necessário.
 * Retorna null se não houver tokens ou se a sync não estiver habilitada.
 */
function psi_google_get_token(int $psicologa_id, int $clinica_id, PDO $pdo): ?string
{
    $cfg = psi_google_config($psicologa_id, $pdo);

    if (empty($cfg['refresh_token'])) return null;

    // Verifica expiração pelo campo token_expiry (evita chamada de validação extra)
    if (!empty($cfg['access_token'])) {
        $expiry = $cfg['token_expiry'] ? new DateTime($cfg['token_expiry']) : null;
        if (!$expiry || new DateTime() < $expiry) {
            return $cfg['access_token'];
        }
    }

    return psi_google_refresh_token($psicologa_id, $clinica_id, $pdo);
}

// ---------------------------------------------------------------------------
// Eventos
// ---------------------------------------------------------------------------

/**
 * Cria um evento no calendário pessoal da profissional.
 * Retorna o event_id ou null em caso de falha.
 *
 * $dados:
 *   - inicio       (Y-m-d H:i:s)
 *   - fim          (Y-m-d H:i:s)
 *   - titulo       (string) — título do evento
 *   - descricao    (string, opcional)
 */
function psi_google_criar_evento(array $dados, int $psicologa_id, int $clinica_id, PDO $pdo): ?string
{
    $token = psi_google_get_token($psicologa_id, $clinica_id, $pdo);
    if (!$token) return null;

    $cfg      = psi_google_config($psicologa_id, $pdo);
    $calendar = $cfg['calendar_id'] ?: 'primary';
    $tz       = 'America/Sao_Paulo';

    $inicio = new DateTime($dados['inicio'], new DateTimeZone($tz));
    $fim    = new DateTime($dados['fim'],    new DateTimeZone($tz));

    $body = [
        'summary'     => $dados['titulo']   ?? 'Sessão',
        'description' => $dados['descricao'] ?? '',
        'start'       => ['dateTime' => $inicio->format(DateTime::RFC3339), 'timeZone' => $tz],
        'end'         => ['dateTime' => $fim->format(DateTime::RFC3339),    'timeZone' => $tz],
    ];

    $url = 'https://www.googleapis.com/calendar/v3/calendars/'
         . rawurlencode($calendar) . '/events';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) {
        error_log('[GCal PSI] criar_evento HTTP ' . $code . ' psi=' . $psicologa_id . ': ' . $resp);
        return null;
    }

    $event = json_decode($resp, true);
    return $event['id'] ?? null;
}

/**
 * Atualiza o horário de um evento existente via PATCH.
 * Preserva demais dados do evento. Retorna true em caso de sucesso.
 */
function psi_google_atualizar_evento(string $event_id, string $inicio, string $fim, int $psicologa_id, int $clinica_id, PDO $pdo): bool
{
    $token = psi_google_get_token($psicologa_id, $clinica_id, $pdo);
    if (!$token) return false;

    $cfg      = psi_google_config($psicologa_id, $pdo);
    $calendar = $cfg['calendar_id'] ?: 'primary';
    $tz       = 'America/Sao_Paulo';

    $ini_dt = new DateTime($inicio, new DateTimeZone($tz));
    $fim_dt = new DateTime($fim,    new DateTimeZone($tz));

    $body = [
        'start' => ['dateTime' => $ini_dt->format(DateTime::RFC3339), 'timeZone' => $tz],
        'end'   => ['dateTime' => $fim_dt->format(DateTime::RFC3339), 'timeZone' => $tz],
    ];

    $url = 'https://www.googleapis.com/calendar/v3/calendars/'
         . rawurlencode($calendar) . '/events/' . rawurlencode($event_id);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'PATCH',
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) {
        error_log('[GCal PSI] atualizar_evento HTTP ' . $code . ' psi=' . $psicologa_id . ': ' . $resp);
        return false;
    }
    return true;
}

/**
 * Exclui um evento do calendário pessoal da profissional.
 */
function psi_google_deletar_evento(string $event_id, int $psicologa_id, int $clinica_id, PDO $pdo): void
{
    if (!$event_id) return;
    $token = psi_google_get_token($psicologa_id, $clinica_id, $pdo);
    if (!$token) return;

    $cfg      = psi_google_config($psicologa_id, $pdo);
    $calendar = $cfg['calendar_id'] ?: 'primary';

    $url = 'https://www.googleapis.com/calendar/v3/calendars/'
         . rawurlencode($calendar) . '/events/' . rawurlencode($event_id);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'DELETE',
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        CURLOPT_TIMEOUT        => 10,
    ]);
    curl_exec($ch);
    curl_close($ch);
}

// ---------------------------------------------------------------------------
// Busy times (Google → Sistema)
// ---------------------------------------------------------------------------

/**
 * Busca períodos ocupados no Google Calendar da profissional usando FreeBusy API.
 * Retorna array de ['inicio' => string ISO8601, 'fim' => string ISO8601].
 * Usa cache estático por requisição para evitar múltiplas chamadas à API.
 */
function psi_google_buscar_ocupados(int $psicologa_id, string $data_inicio, string $data_fim, PDO $pdo): array
{
    static $cache = [];

    $cache_key = $psicologa_id . ':' . $data_inicio . ':' . $data_fim;
    if (isset($cache[$cache_key])) return $cache[$cache_key];

    $cfg = psi_google_config($psicologa_id, $pdo);
    if (!$cfg['sync_enabled'] || empty($cfg['refresh_token'])) {
        return $cache[$cache_key] = [];
    }

    $clinica_id = $cfg['clinica_id'];
    $token = psi_google_get_token($psicologa_id, $clinica_id, $pdo);
    if (!$token) return $cache[$cache_key] = [];

    $tz = new DateTimeZone('America/Sao_Paulo');

    $time_min = (new DateTime($data_inicio . ' 00:00:00', $tz))->format(DateTime::RFC3339);
    $time_max = (new DateTime($data_fim    . ' 23:59:59', $tz))->format(DateTime::RFC3339);

    $calendar_id = $cfg['calendar_id'] ?: 'primary';

    $body = json_encode([
        'timeMin' => $time_min,
        'timeMax' => $time_max,
        'items'   => [['id' => $calendar_id]],
    ]);

    $ch = curl_init('https://www.googleapis.com/calendar/v3/freeBusy');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 10,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) {
        error_log('[GCal PSI] freeBusy HTTP ' . $code . ' psi=' . $psicologa_id . ': ' . $resp);
        return $cache[$cache_key] = [];
    }

    $data   = json_decode($resp, true);
    $busy   = $data['calendars'][$calendar_id]['busy'] ?? [];
    $result = [];

    foreach ($busy as $slot) {
        $result[] = ['inicio' => $slot['start'], 'fim' => $slot['end']];
    }

    return $cache[$cache_key] = $result;
}
