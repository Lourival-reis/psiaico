<?php
// includes/whatsapp.php — Helpers para envio via Meta WhatsApp Cloud API

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// Fallback para APP_KEY — evita fatal error se config.php de produção ainda não tem a constante
if (!defined('APP_KEY')) define('APP_KEY', '');

/**
 * Carrega as configurações WhatsApp de uma clínica.
 * Verifica whatsapp_contas (Embedded Signup) e faz merge com configuracoes (legado/agente).
 * whatsapp_contas tem precedência para phone_number_id e access_token.
 */
function wa_config(int $clinica_id): array {
    static $cache = [];
    if (isset($cache[$clinica_id])) return $cache[$clinica_id];

    $pdo = db();

    // Base: legado (agente, ativo, nome)
    $stmt = $pdo->prepare(
        "SELECT chave, valor FROM configuracoes
         WHERE clinica_id = ?
           AND chave IN ('wa_phone_number_id','wa_access_token','wa_nome_agente','wa_ativo')"
    );
    $stmt->execute([$clinica_id]);

    $cfg = [
        'wa_phone_number_id' => '',
        'wa_access_token'    => '',
        'wa_nome_agente'     => 'Sofia',
        'wa_ativo'           => '0',
    ];
    foreach ($stmt->fetchAll() as $row) {
        $cfg[$row['chave']] = $row['valor'];
    }

    // Override: Embedded Signup (phone_number_id e token cifrado)
    // try/catch: tabela pode ainda não existir se migration v13 não foi rodada
    try {
        $stmt2 = $pdo->prepare(
            "SELECT phone_number_id, access_token_crypt
             FROM whatsapp_contas
             WHERE clinica_id = ? AND status = 'connected'
             ORDER BY connected_at DESC LIMIT 1"
        );
        $stmt2->execute([$clinica_id]);
        $conta = $stmt2->fetch();
        if ($conta) {
            $cfg['wa_phone_number_id'] = $conta['phone_number_id'];
            $cfg['wa_access_token']    = wa_token_decrypt($conta['access_token_crypt']);
        }
    } catch (Throwable $e) {
        // whatsapp_contas ainda não existe — ignora e usa apenas configuracoes
    }

    $cache[$clinica_id] = $cfg;
    return $cfg;
}

/**
 * Cifra um token de acesso para armazenamento seguro em banco.
 * AES-256-CBC com IV aleatório; resultado em base64.
 */
function wa_token_encrypt(string $plaintext): string {
    $key = substr(hash('sha256', APP_KEY, true), 0, 32);
    $iv  = random_bytes(16);
    $enc = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $enc);
}

/**
 * Decifra um token armazenado por wa_token_encrypt().
 */
function wa_token_decrypt(string $encrypted): string {
    $key  = substr(hash('sha256', APP_KEY, true), 0, 32);
    $data = base64_decode($encrypted);
    $iv   = substr($data, 0, 16);
    $enc  = substr($data, 16);
    return (string)openssl_decrypt($enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
}

/**
 * Encontra o clinica_id pelo phone_number_id.
 * Verifica primeiro em whatsapp_contas (Embedded Signup), depois em configuracoes (legado).
 */
function wa_clinica_por_phone_id(string $phone_number_id): ?int {
    if (!$phone_number_id) return null;
    $pdo = db();

    // 1. Embedded Signup (try/catch: tabela pode não existir ainda)
    try {
        $stmt = $pdo->prepare(
            "SELECT clinica_id FROM whatsapp_contas
             WHERE phone_number_id = ? AND status = 'connected' AND clinica_id IS NOT NULL
             LIMIT 1"
        );
        $stmt->execute([$phone_number_id]);
        $row = $stmt->fetch();
        if ($row) return (int)$row['clinica_id'];
    } catch (Throwable $e) {
        // whatsapp_contas ainda não existe — continua para legado
    }

    // 2. Legado (configuracoes)
    $stmt = $pdo->prepare(
        "SELECT clinica_id FROM configuracoes
         WHERE chave = 'wa_phone_number_id' AND valor = ?
         LIMIT 1"
    );
    $stmt->execute([$phone_number_id]);
    $row = $stmt->fetch();
    return $row ? (int)$row['clinica_id'] : null;
}

/**
 * Carrega configurações genéricas de uma clínica por chaves.
 * Aceita defaults para chaves ausentes.
 */
function clinica_config(int $clinica_id, array $chaves, array $defaults = []): array {
    static $cache = [];
    $key = $clinica_id . ':' . implode(',', $chaves);
    if (isset($cache[$key])) return $cache[$key];

    $pdo = db();
    $in  = implode(',', array_fill(0, count($chaves), '?'));
    $stmt = $pdo->prepare(
        "SELECT chave, valor FROM configuracoes WHERE clinica_id = ? AND chave IN ($in)"
    );
    $stmt->execute(array_merge([$clinica_id], $chaves));

    $cfg = $defaults;
    foreach ($stmt->fetchAll() as $row) {
        $cfg[$row['chave']] = $row['valor'];
    }

    $cache[$key] = $cfg;
    return $cfg;
}

/**
 * Envia uma mensagem de texto simples via WhatsApp.
 */
function wa_send_text(string $to, string $text, int $clinica_id): bool {
    $cfg = wa_config($clinica_id);
    $url = 'https://graph.facebook.com/' . WA_API_VERSION . '/' . $cfg['wa_phone_number_id'] . '/messages';

    $payload = [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $to,
        'type'              => 'text',
        'text'              => ['preview_url' => false, 'body' => $text],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $cfg['wa_access_token'],
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err) {
        error_log('[WA] Erro curl ao enviar texto: ' . $err);
        return false;
    }

    if ($code < 200 || $code >= 300) {
        error_log('[WA] HTTP ' . $code . ' ao enviar mensagem: ' . $resp);
        return false;
    }

    return true;
}

/**
 * Baixa uma mídia do WhatsApp e salva em arquivo temporário.
 * Retorna o caminho do arquivo temp ou null em caso de erro.
 */
function wa_baixar_midia(string $media_id, int $clinica_id): ?string {
    $cfg   = wa_config($clinica_id);
    $token = $cfg['wa_access_token'];

    // Passo 1: resolve a URL de download
    $urlMeta = 'https://graph.facebook.com/' . WA_API_VERSION . '/' . $media_id;
    $ch = curl_init($urlMeta);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) {
        error_log('[WA Media] HTTP ' . $code . ' ao resolver media_id ' . $media_id . ': ' . $resp);
        return null;
    }

    $info = json_decode($resp, true);
    $downloadUrl = $info['url'] ?? '';
    if (!$downloadUrl) {
        error_log('[WA Media] URL de download vazia para media_id ' . $media_id);
        return null;
    }

    // Passo 2: baixa o arquivo binário
    $tmpPath = sys_get_temp_dir() . '/wa_audio_' . $media_id . '.ogg';
    $fh = fopen($tmpPath, 'wb');
    if (!$fh) {
        error_log('[WA Media] Não foi possível criar arquivo temporário: ' . $tmpPath);
        return null;
    }

    $ch = curl_init($downloadUrl);
    curl_setopt_array($ch, [
        CURLOPT_FILE           => $fh,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    fclose($fh);

    if ($err || $code !== 200) {
        error_log('[WA Media] Erro ao baixar áudio HTTP ' . $code . ': ' . $err);
        @unlink($tmpPath);
        return null;
    }

    return $tmpPath;
}

/**
 * Baixa e transcreve um áudio do WhatsApp via OpenAI Whisper.
 * Retorna o texto transcrito ou null em caso de erro.
 */
function wa_transcrever_audio(string $media_id, int $clinica_id): ?string {
    if (!defined('OPENAI_API_KEY') || OPENAI_API_KEY === 'SUA_OPENAI_API_KEY') {
        error_log('[WA Audio] OPENAI_API_KEY não configurada.');
        return null;
    }

    $tmpPath = wa_baixar_midia($media_id, $clinica_id);
    if (!$tmpPath) return null;

    $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . OPENAI_API_KEY],
        CURLOPT_POSTFIELDS     => [
            'file'     => new CURLFile($tmpPath, 'audio/ogg', 'voice.ogg'),
            'model'    => 'whisper-1',
            'language' => 'pt',
        ],
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    @unlink($tmpPath);

    if ($err) {
        error_log('[WA Audio] Erro curl Whisper: ' . $err);
        return null;
    }

    $data = json_decode($resp, true);
    if ($code !== 200 || empty($data['text'])) {
        error_log('[WA Audio] Whisper HTTP ' . $code . ': ' . $resp);
        return null;
    }

    return trim($data['text']);
}

/**
 * Envia um template aprovado pela Meta.
 * $components: array de componentes conforme a Graph API
 *   Ex.: [['type'=>'body','parameters'=>[['type'=>'text','text'=>'João']]]]
 * Retorna false e registra o erro se a janela estiver fechada ou o template não existir.
 */
function wa_send_template(string $to, string $name, string $lang, array $components, int $clinica_id): bool {
    $cfg = wa_config($clinica_id);
    $url = 'https://graph.facebook.com/' . WA_API_VERSION . '/' . $cfg['wa_phone_number_id'] . '/messages';

    $payload = [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $to,
        'type'              => 'template',
        'template'          => [
            'name'       => $name,
            'language'   => ['code' => $lang],
            'components' => $components,
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $cfg['wa_access_token'],
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err) {
        error_log('[WA Template] Erro curl: ' . $err);
        return false;
    }

    if ($code < 200 || $code >= 300) {
        // 131047 = janela fechada, 132001 = template não existe — não entrar em loop
        $data   = json_decode($resp, true);
        $ec     = $data['error']['code'] ?? 0;
        $subcode = $data['error']['error_subcode'] ?? 0;
        error_log('[WA Template] HTTP ' . $code . ' code=' . $ec . ' sub=' . $subcode . ' template=' . $name . ': ' . $resp);
        return false;
    }

    return true;
}

/**
 * Marca uma mensagem como lida (duplo check azul).
 */
function wa_mark_read(string $message_id, int $clinica_id): void {
    $cfg = wa_config($clinica_id);
    $url = 'https://graph.facebook.com/' . WA_API_VERSION . '/' . $cfg['wa_phone_number_id'] . '/messages';

    $payload = [
        'messaging_product' => 'whatsapp',
        'status'            => 'read',
        'message_id'        => $message_id,
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $cfg['wa_access_token'],
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    curl_exec($ch);
    curl_close($ch);
}
