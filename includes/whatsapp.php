<?php
// includes/whatsapp.php — Helpers para envio via Meta WhatsApp Cloud API

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

/**
 * Carrega as configurações WhatsApp de uma clínica a partir da tabela configuracoes.
 * Chaves esperadas: wa_phone_number_id, wa_access_token, wa_nome_agente, wa_ativo
 */
function wa_config(int $clinica_id): array {
    static $cache = [];
    if (isset($cache[$clinica_id])) return $cache[$clinica_id];

    $pdo  = db();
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

    $cache[$clinica_id] = $cfg;
    return $cfg;
}

/**
 * Encontra o clinica_id pelo phone_number_id registrado em configuracoes.
 * Usado no webhook para identificar a clínica antes de qualquer processamento.
 */
function wa_clinica_por_phone_id(string $phone_number_id): ?int {
    if (!$phone_number_id) return null;

    $stmt = db()->prepare(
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
