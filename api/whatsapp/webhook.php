<?php
// api/whatsapp/webhook.php — Webhook Meta WhatsApp Cloud API

// Fuso horário definido aqui (antes de config.php) para garantir datas corretas nos logs
date_default_timezone_set('America/Sao_Paulo');

// ── Log de debug — definido ANTES de qualquer require para capturar erros de boot
function _wa_log(string $msg, mixed $data = null): void {
    $logdir  = __DIR__ . '/../../logs';
    $logfile = $logdir . '/webhook_wa.log';

    // Garante que o diretório existe
    if (!is_dir($logdir)) {
        @mkdir($logdir, 0755, true);
    }

    // Rotaciona se passar de 2MB
    if (@filesize($logfile) > 2 * 1024 * 1024) {
        @rename($logfile, $logfile . '.' . date('Ymd_His') . '.bak');
    }

    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg;
    if ($data !== null) {
        $line .= ' ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    @file_put_contents($logfile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

_wa_log('REQUEST', [
    'method'      => $_SERVER['REQUEST_METHOD'] ?? '',
    'ip'          => $_SERVER['REMOTE_ADDR']    ?? '',
    'user_agent'  => $_SERVER['HTTP_USER_AGENT'] ?? '',
    'query'       => $_SERVER['QUERY_STRING']   ?? '',
]);

// Captura erros fatais do config.php e outros requires
set_error_handler(function(int $errno, string $errstr, string $errfile, int $errline): bool {
    _wa_log('PHP ERROR', ['errno' => $errno, 'msg' => $errstr, 'file' => basename($errfile), 'line' => $errline]);
    return false;
});

// Captura erros fatais (require falhou, etc.) — set_error_handler não os pega
register_shutdown_function(function(): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        _wa_log('PHP FATAL', ['msg' => $e['message'], 'file' => basename($e['file']), 'line' => $e['line']]);
    }
});

require_once __DIR__ . '/../../includes/config.php';

// ── Verificação do webhook (GET) ──────────────────────────────────────────────
// Meta faz um GET para confirmar que a URL pertence a você
// Responde antes de carregar qualquer dependência pesada (DB, agente)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Parseia a query string raw para preservar os pontos nos nomes dos parâmetros
    parse_str($_SERVER['QUERY_STRING'] ?? '', $qs);
    $mode      = $qs['hub.mode']         ?? $qs['hub_mode']         ?? '';
    $token     = $qs['hub.verify_token'] ?? $qs['hub_verify_token'] ?? '';
    $challenge = $qs['hub.challenge']    ?? $qs['hub_challenge']    ?? '';

    if ($mode === 'subscribe' && $token === WA_VERIFY_TOKEN) {
        _wa_log('GET verify OK', ['challenge' => $challenge]);
        http_response_code(200);
        echo $challenge;
    } else {
        _wa_log('GET verify FALHOU', ['mode' => $mode, 'token' => $token]);
        http_response_code(403);
        echo 'Verificação não aconteceu';
    }
    exit;
}

// ── Recebimento de mensagens (POST) ───────────────────────────────────────────
// Carrega dependências pesadas só aqui — o GET de verificação não precisa delas
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../../includes/db.php';
    require_once __DIR__ . '/../../includes/whatsapp.php';
    require_once __DIR__ . '/../../includes/agent_wa.php';
    require_once __DIR__ . '/../../includes/alertas.php';

    // Valida assinatura X-Hub-Signature-256
    // Quando META_APP_SECRET está configurado, a assinatura é SEMPRE obrigatória
    $raw = file_get_contents('php://input');
    $sig_header = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    if (defined('META_APP_SECRET') && META_APP_SECRET !== 'SUA_META_APP_SECRET') {
        if (!$sig_header) {
            _wa_log('POST assinatura AUSENTE', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
            http_response_code(403);
            exit;
        }
        $expected = 'sha256=' . hash_hmac('sha256', $raw, META_APP_SECRET);
        if (!hash_equals($expected, $sig_header)) {
            _wa_log('POST assinatura INVÁLIDA', ['ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
            http_response_code(403);
            exit;
        }
    }

    // Responde 200 imediatamente — Meta não fará retry
    http_response_code(200);
    echo 'OK';

    // Garante tempo suficiente para processar após fechar a conexão
    @set_time_limit(120);
    @ignore_user_abort(true);

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        ob_end_flush();
        flush();
    }

    $data = json_decode($raw, true);

    _wa_log('POST payload', $data ?? ['raw' => substr($raw, 0, 500)]);

    if (!$data || ($data['object'] ?? '') !== 'whatsapp_business_account') {
        _wa_log('POST ignorado — objeto inválido ou payload vazio');
        exit;
    }

    foreach ($data['entry'] ?? [] as $entry) {
        foreach ($entry['changes'] ?? [] as $change) {
            $field = $change['field'] ?? '';

            // Eventos de atualização de conta (revogação, desconexão)
            if ($field === 'account_update') {
                $event = $change['value']['event'] ?? '';
                $waba  = $change['value']['waba_id'] ?? ($entry['id'] ?? '');
                _wa_log('account_update', ['event' => $event, 'waba_id' => $waba]);
                if (in_array($event, ['DISABLED_UPDATE', 'PARTNER_REVOKED'], true) && $waba) {
                    try {
                        db()->prepare(
                            "UPDATE whatsapp_contas SET status = 'disconnected' WHERE waba_id = ?"
                        )->execute([$waba]);
                    } catch (Throwable $e) {}
                }
                continue;
            }

            if ($field !== 'messages') continue;

            $value = $change['value'] ?? [];

            // Identifica a clínica pelo phone_number_id do payload
            $phone_number_id = $value['metadata']['phone_number_id'] ?? '';
            $clinica_id      = wa_clinica_por_phone_id($phone_number_id);
            if (!$clinica_id) {
                error_log('[WA Webhook] phone_number_id desconhecido: ' . $phone_number_id);
                continue;
            }

            // Verifica se o agente está ativo para esta clínica
            $cfg = wa_config($clinica_id);
            if (($cfg['wa_ativo'] ?? '0') !== '1') continue;

            // Eventos de status de mensagem (sent/delivered/read/failed) — apenas loga
            foreach ($value['statuses'] ?? [] as $st) {
                $st_id     = $st['id']     ?? '';
                $st_status = $st['status'] ?? '';
                $st_error  = $st['errors'][0]['title'] ?? null;
                _wa_log('status_msg', array_filter(['id' => $st_id, 'status' => $st_status, 'erro' => $st_error]));
            }

            // Número do próprio negócio — para filtrar ecos de coexistência
            $business_phone = preg_replace('/\D/', '', $value['metadata']['display_phone_number'] ?? '');

            foreach ($value['messages'] ?? [] as $msg) {
                $tipo_msg   = $msg['type'] ?? '';
                $from       = $msg['from'] ?? '';
                $message_id = $msg['id']   ?? '';

                // Comprovante de pagamento — imagem ou documento
                if (in_array($tipo_msg, ['image', 'document'], true)) {
                    if (!$from) continue;
                    if (!_wa_marcar_processada($message_id)) continue;
                    wa_mark_read($message_id, $clinica_id);

                    // Agradece ao paciente
                    wa_send_text($from,
                        "Recebemos seu comprovante, obrigado! ✅\nNossa equipe financeira irá confirmar o pagamento em breve. 🙏",
                        $clinica_id);

                    // Salva alerta interno (confiável, independe da janela WA de 24h)
                    $nome_tipo = $tipo_msg === 'image' ? 'imagem' : 'documento';
                    alerta_salvar($clinica_id, 'comprovante', $from,
                        "Comprovante ({$nome_tipo}) recebido de +{$from}.");

                    // Tenta também notificar o número financeiro via WA
                    // (funciona se o número tiver conversado nas últimas 24h;
                    //  caso contrário o alerta interno garante a notificação)
                    $cfg_op = clinica_config($clinica_id,
                        ['fone_financeiro'], ['fone_financeiro' => '']);
                    $fone_fin = preg_replace('/\D/', '', $cfg_op['fone_financeiro'] ?? '');
                    if ($fone_fin) {
                        $ok_fin = wa_send_text($fone_fin,
                            "📎 *Comprovante recebido*\nDe: +{$from}\nTipo: {$nome_tipo}\n\nO paciente enviou um comprovante de pagamento pelo WhatsApp.",
                            $clinica_id);
                        _wa_log('comprovante_financeiro',
                            ['from' => $from, 'fone_fin' => $fone_fin, 'wa_ok' => $ok_fin]);
                    }
                    continue;
                }

                // Aceita texto e áudio (mensagem de voz)
                if (!in_array($tipo_msg, ['text', 'audio'], true)) continue;
                if (!$from) continue;

                // Eco de coexistência — mensagem enviada pela clínica pelo app WA Business
                if ($business_phone && preg_replace('/\D/', '', $from) === $business_phone) {
                    _wa_log('eco_coexistencia ignorado', ['from' => $from]);
                    continue;
                }

                // Extrai ou transcreve o texto
                if ($tipo_msg === 'text') {
                    $texto = $msg['text']['body'] ?? '';
                } else {
                    // Áudio: baixa e transcreve via Whisper
                    $media_id = $msg['audio']['id'] ?? '';
                    if (!$media_id) continue;
                    $texto = wa_transcrever_audio($media_id, $clinica_id);
                    if (!$texto) {
                        _wa_log('Audio sem transcrição', ['media_id' => $media_id, 'from' => $from]);
                        // Avisa o paciente que não conseguiu processar
                        wa_send_text($from, 'Desculpe, não consegui processar o áudio. Pode enviar sua mensagem por texto? 🙏', $clinica_id);
                        continue;
                    }
                    _wa_log('Audio transcrito', ['from' => $from, 'texto' => substr($texto, 0, 100)]);
                }

                if (!$texto) continue;

                // Deduplicação atômica — INSERT IGNORE retorna false se já existia
                if (!_wa_marcar_processada($message_id)) continue;

                // Marca como lida (duplo check azul)
                wa_mark_read($message_id, $clinica_id);

                // Redirecionamento via wa.me: mensagem de plataforma/convênio que contém
                // apenas o nome da origem + link wa.me com o telefone do paciente.
                // Ex.: "Zenklub\nhttps://wa.me/5531999887766"
                // Nesse caso o agente não responde ao remetente (plataforma) mas sim
                // ao número extraído do link, usando o texto restante como primeira mensagem.
                $numero_redirect = _wa_extrair_numero_wame($texto);
                if ($numero_redirect) {
                    _wa_log('redirect_wame', [
                        'remetente_original' => $from,
                        'responder_para'     => $numero_redirect,
                        'texto_original'     => $texto,
                    ]);
                    $from  = $numero_redirect;
                    // Remove o link; o que restar (ex.: "Zenklub") vai para o agente
                    // para disparar a detecção de convênio. Se sobrar vazio, usa "Olá".
                    $texto = trim(preg_replace('#https?://wa\.me/\S+#i', '', $texto));
                    if ($texto === '') $texto = 'Olá';
                }

                // Processa com o agente e responde (vazio = IA pausada pelo CRM)
                try {
                    $resposta = agent_processar($from, $texto, $clinica_id);
                    if ($resposta !== '') {
                        wa_send_text($from, $resposta, $clinica_id);
                    }
                } catch (Throwable $e) {
                    error_log('[WA Webhook] Erro ao processar mensagem de ' . $from . ': ' . $e->getMessage());
                    wa_send_text($from, 'Desculpe, ocorreu um erro interno. Por favor, tente novamente em alguns instantes. 🙏', $clinica_id);
                }
            }
        }
    }

    exit;
}

http_response_code(405);

// ── Deduplicação de mensagens ─────────────────────────────────────────────────

/**
 * Extrai o número de telefone de um link wa.me presente no texto.
 * Aceita https://wa.me/5531999887766 ou wa.me/5531999887766 (sem protocolo).
 * Retorna o número limpo (só dígitos) ou null se não encontrar.
 */
function _wa_extrair_numero_wame(string $texto): ?string {
    if (preg_match('#(?:https?://)?wa\.me/(\d{10,15})#i', $texto, $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Tenta marcar a mensagem como processada de forma atômica via INSERT IGNORE.
 * Retorna true se foi inserida agora (mensagem nova), false se já existia (duplicata).
 */
function _wa_marcar_processada(string $message_id): bool {
    if (!$message_id) return false;
    try {
        $stmt = db()->prepare('INSERT IGNORE INTO whatsapp_mensagens (message_id) VALUES (?)');
        $stmt->execute([$message_id]);
        return $stmt->rowCount() === 1;
    } catch (Throwable $e) {
        // Em caso de erro de DB, permite processamento para não perder mensagens
        return true;
    }
}
