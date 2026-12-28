<?php
/**
 * PsiAiCo — Google Calendar + Google Meet helper
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// ---------------------------------------------------------------------------
// Configuração
// ---------------------------------------------------------------------------

/**
 * Carrega as chaves do Google para uma clínica a partir da tabela configuracoes.
 */
function google_config(int $clinica_id): array
{
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT chave, valor FROM configuracoes
         WHERE clinica_id = ?
           AND chave IN (
               'google_client_id',
               'google_client_secret',
               'google_access_token',
               'google_refresh_token',
               'google_calendar_id',
               'google_meet_enabled',
               'google_account_email'
           )"
    );
    $stmt->execute([$clinica_id]);
    $rows = $stmt->fetchAll();

    $cfg = [
        'google_client_id'     => '',
        'google_client_secret' => '',
        'google_access_token'  => '',
        'google_refresh_token' => '',
        'google_calendar_id'   => 'primary',
        'google_meet_enabled'  => '1',
        'google_account_email' => '',
    ];

    foreach ($rows as $row) {
        $cfg[$row['chave']] = $row['valor'];
    }

    return $cfg;
}

// ---------------------------------------------------------------------------
// Token management
// ---------------------------------------------------------------------------

/**
 * Usa o refresh_token para obter um novo access_token e persiste no banco.
 * Retorna o novo access_token ou null em caso de falha.
 */
function google_refresh_access_token(int $clinica_id, PDO $pdo): ?string
{
    $cfg = google_config($clinica_id);

    if (empty($cfg['google_client_id']) ||
        empty($cfg['google_client_secret']) ||
        empty($cfg['google_refresh_token'])) {
        return null;
    }

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'client_id'     => $cfg['google_client_id'],
            'client_secret' => $cfg['google_client_secret'],
            'refresh_token' => $cfg['google_refresh_token'],
            'grant_type'    => 'refresh_token',
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    if (!$resp) return null;

    $data = json_decode($resp, true);
    $token = $data['access_token'] ?? null;
    if (!$token) {
        error_log('[Google Calendar] refresh_token falhou: ' . $resp);
        return null;
    }

    // Persiste o novo access_token
    $pdo->prepare(
        "INSERT INTO configuracoes (clinica_id, chave, valor)
         VALUES (?, 'google_access_token', ?)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)"
    )->execute([$clinica_id, $token]);

    return $token;
}

/**
 * Retorna um access_token válido, renovando via refresh_token se necessário.
 * Retorna null se o Google Calendar não estiver configurado.
 */
function google_get_token(int $clinica_id, PDO $pdo): ?string
{
    $cfg = google_config($clinica_id);

    if (empty($cfg['google_client_id']) ||
        empty($cfg['google_client_secret']) ||
        empty($cfg['google_refresh_token'])) {
        return null;
    }

    // Tenta o access_token atual
    if (!empty($cfg['google_access_token'])) {
        // Valida rapidamente fazendo uma chamada leve
        $valid = _google_token_valid($cfg['google_access_token']);
        if ($valid) return $cfg['google_access_token'];
    }

    // Precisa renovar
    return google_refresh_access_token($clinica_id, $pdo);
}

/**
 * Verifica se um access_token ainda é válido.
 */
function _google_token_valid(string $token): bool
{
    $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?access_token=' . urlencode($token));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $code === 200;
}

// ---------------------------------------------------------------------------
// Eventos
// ---------------------------------------------------------------------------

/**
 * Cria um evento no Google Calendar com link do Google Meet.
 *
 * $dados:
 *   - inicio         (Y-m-d H:i:s)
 *   - fim            (Y-m-d H:i:s)
 *   - tipo_nome
 *   - psicologa_nome
 *   - paciente_nome
 *   - modalidade
 *   - psicologa_email (opcional)
 *   - paciente_email  (opcional)
 *
 * Retorna ['meet_link' => ..., 'event_id' => ...] ou null em caso de falha.
 */
function google_criar_evento(array $dados, int $clinica_id, PDO $pdo): ?array
{
    $cfg = google_config($clinica_id);

    if ($cfg['google_meet_enabled'] !== '1' && $cfg['google_meet_enabled'] !== 1) {
        error_log('[Google Calendar] meet desabilitado — google_meet_enabled=' . var_export($cfg['google_meet_enabled'], true));
        return null;
    }

    $token = google_get_token($clinica_id, $pdo);
    if (!$token) {
        error_log('[Google Calendar] token nulo — client_id=' . (!empty($cfg['google_client_id']) ? 'ok' : 'vazio') . ' refresh=' . (!empty($cfg['google_refresh_token']) ? 'ok' : 'vazio'));
        return null;
    }

    $tz        = 'America/Sao_Paulo';
    $calendar  = $cfg['google_calendar_id'] ?: 'primary';

    $inicio = new DateTime($dados['inicio'], new DateTimeZone($tz));
    $fim    = new DateTime($dados['fim'],    new DateTimeZone($tz));

    $summary = trim(($dados['tipo_nome'] ?? '') . ' — ' . ($dados['paciente_nome'] ?? ''));
    $desc    = implode("\n", array_filter([
        'Profissional: ' . ($dados['psicologa_nome'] ?? ''),
        'Paciente: '     . ($dados['paciente_nome']  ?? ''),
        'Modalidade: '   . ($dados['modalidade']     ?? ''),
    ]));

    $attendees = [];
    if (!empty($dados['psicologa_email'])) {
        $attendees[] = ['email' => $dados['psicologa_email']];
    }
    if (!empty($dados['paciente_email'])) {
        $attendees[] = ['email' => $dados['paciente_email']];
    }

    $body = [
        'summary'     => $summary,
        'description' => $desc,
        'start'       => [
            'dateTime' => $inicio->format(DateTime::RFC3339),
            'timeZone' => $tz,
        ],
        'end'         => [
            'dateTime' => $fim->format(DateTime::RFC3339),
            'timeZone' => $tz,
        ],
        'conferenceData' => [
            'createRequest' => [
                'requestId'             => 'psiaico-' . uniqid(),
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ],
        ],
    ];

    if ($attendees) {
        $body['attendees'] = $attendees;
    }

    $url = 'https://www.googleapis.com/calendar/v3/calendars/'
         . rawurlencode($calendar)
         . '/events?conferenceDataVersion=1';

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
        error_log('[Google Calendar] criar_evento HTTP ' . $code . ': ' . $resp);
        return null;
    }

    $event = json_decode($resp, true);
    $event_id  = $event['id'] ?? null;
    $meet_link = null;

    // Extrai o link do Meet
    foreach ($event['conferenceData']['entryPoints'] ?? [] as $ep) {
        if (($ep['entryPointType'] ?? '') === 'video') {
            $meet_link = $ep['uri'] ?? null;
            break;
        }
    }

    if (!$event_id) {
        error_log('[Google Calendar] criar_evento: event_id ausente na resposta');
        return null;
    }

    return [
        'meet_link' => $meet_link,
        'event_id'  => $event_id,
    ];
}

/**
 * Atualiza o horário de um evento existente via PATCH.
 * Preserva o link Google Meet e demais dados do evento.
 * Retorna true em caso de sucesso.
 */
function google_atualizar_evento(string $event_id, string $inicio, string $fim, int $clinica_id, PDO $pdo): bool
{
    $cfg   = google_config($clinica_id);
    $token = google_get_token($clinica_id, $pdo);
    if (!$token) return false;

    $tz       = 'America/Sao_Paulo';
    $calendar = $cfg['google_calendar_id'] ?: 'primary';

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
        error_log('[Google Calendar] atualizar_evento HTTP ' . $code . ': ' . $resp);
        return false;
    }
    return true;
}

/**
 * Exclui um evento do Google Calendar. Ignora erros silenciosamente.
 */
function google_deletar_evento(string $event_id, int $clinica_id, PDO $pdo): void
{
    $cfg   = google_config($clinica_id);
    $token = google_get_token($clinica_id, $pdo);
    if (!$token) return;

    $calendar = $cfg['google_calendar_id'] ?: 'primary';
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
