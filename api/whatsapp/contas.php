<?php
// api/whatsapp/contas.php — Gestão das contas WhatsApp conectadas via Embedded Signup
// GET  : lista contas (admin)
// POST : action=gerar_link, action=testar
// DELETE ?id= : desconecta (marca como disconnected no Psiaico)

// Log de erros fatais para diagnóstico
function _contas_log(string $msg): void {
    $logdir = __DIR__ . '/../../logs';
    if (!is_dir($logdir)) @mkdir($logdir, 0755, true);
    @file_put_contents($logdir . '/contas_wa.log',
        '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
}
set_exception_handler(function(Throwable $e): void {
    _contas_log('FATAL ' . get_class($e) . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'Erro interno: ' . $e->getMessage()]);
});
set_error_handler(function(int $errno, string $errstr, string $errfile, int $errline): bool {
    _contas_log('PHP ERROR ' . $errno . ': ' . $errstr . ' em ' . basename($errfile) . ':' . $errline);
    return false;
});

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

// Fallback para constantes que podem não existir no config.php de produção
if (!defined('APP_PUBLIC_URL')) {
    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    define('APP_PUBLIC_URL', $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/psiaico');
}
if (!defined('WA_API_VERSION')) define('WA_API_VERSION', 'v20.0');

header('Content-Type: application/json; charset=utf-8');

$usuario = auth_role('admin');

$method = $_SERVER['REQUEST_METHOD'];
$pdo    = db();

// ── GET — lista todas as contas ───────────────────────────────────────────────
if ($method === 'GET') {
    try {
        $rows = $pdo->query("
            SELECT wc.id, wc.clinica_id, wc.waba_id, wc.phone_number_id,
                   wc.display_phone_number, wc.display_name, wc.connection_type,
                   wc.status, wc.error_step, wc.link_token,
                   wc.connected_at, wc.verified_at, wc.token_expira_em AS token_expiry,
                   c.nome AS clinica_nome
            FROM whatsapp_contas wc
            LEFT JOIN clinicas c ON c.id = wc.clinica_id
            ORDER BY wc.criado_em DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Tabela ainda não existe (migration v13 pendente)
        echo json_encode(['ok' => true, 'data' => [], 'aviso' => 'Tabela whatsapp_contas não encontrada. Execute a migration v13.']);
        exit;
    }

    $base_link = APP_PUBLIC_URL . '/pages/conectar-whatsapp.php';
    foreach ($rows as &$row) {
        $row['link_conexao'] = $row['link_token']
            ? $base_link . '?c=' . $row['link_token']
            : null;
    }
    unset($row);

    echo json_encode(['ok' => true, 'data' => $rows]);
    exit;
}

// ── POST — ações ──────────────────────────────────────────────────────────────
if ($method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $body['action'] ?? '';

    // Gera link de conexão para uma clínica
    if ($action === 'gerar_link') {
        $clinica_id = !empty($body['clinica_id']) ? (int)$body['clinica_id'] : null;
        $token = bin2hex(random_bytes(16)); // 32 chars hex

        // Se tem clínica vinculada, persiste o token (coluna wa_link_token pode não existir ainda)
        if ($clinica_id) {
            try {
                $pdo->prepare("UPDATE clinicas SET wa_link_token = ? WHERE id = ?")
                    ->execute([$token, $clinica_id]);
            } catch (Throwable $e) {
                // Coluna não existe — vínculo será feito manualmente pelo admin após signup
            }
        }

        $link = APP_PUBLIC_URL . '/pages/conectar-whatsapp.php?c=' . $token;
        echo json_encode(['ok' => true, 'data' => ['link' => $link, 'token' => $token]]);
        exit;
    }

    // Envia mensagem de teste
    if ($action === 'testar') {
        $conta_id  = (int)($body['conta_id'] ?? 0);
        $numero_to = preg_replace('/\D/', '', $body['numero'] ?? '');

        if (!$conta_id || !$numero_to) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'conta_id e numero são obrigatórios']);
            exit;
        }

        try {
            $stmt = $pdo->prepare("SELECT * FROM whatsapp_contas WHERE id = ? LIMIT 1");
            $stmt->execute([$conta_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            echo json_encode(['ok' => false, 'message' => 'Tabela whatsapp_contas não encontrada. Execute a migration v13.']);
            exit;
        }

        if (!$row) {
            echo json_encode(['ok' => false, 'message' => 'Conta não encontrada']);
            exit;
        }

        // Decifra o token localmente (sem depender de whatsapp.php)
        $app_key     = defined('APP_KEY') ? APP_KEY : '';
        $key         = substr(hash('sha256', $app_key, true), 0, 32);
        $enc_data    = base64_decode($row['access_token']);
        $iv          = substr($enc_data, 0, 16);
        $enc         = substr($enc_data, 16);
        $token_plain = (string)openssl_decrypt($enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

        $url = 'https://graph.facebook.com/' . WA_API_VERSION . '/' . $row['phone_number_id'] . '/messages';

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $numero_to,
            'type'              => 'text',
            'text'              => ['preview_url' => false, 'body' => '✅ Teste PsiAiCo — WhatsApp conectado com sucesso!'],
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token_plain,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data    = json_decode($resp, true);
        $err_msg = $data['error']['message'] ?? ('HTTP ' . $code);
        if ($code >= 200 && $code < 300) {
            echo json_encode(['ok' => true, 'message' => 'Mensagem de teste enviada!']);
        } else {
            echo json_encode(['ok' => false, 'message' => 'Erro da Meta: ' . $err_msg]);
        }
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Ação desconhecida']);
    exit;
}

// ── DELETE — desconecta ───────────────────────────────────────────────────────
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'id obrigatório']);
        exit;
    }
    try {
        $pdo->prepare("UPDATE whatsapp_contas SET status = 'disconnected' WHERE id = ?")
            ->execute([$id]);
        echo json_encode(['ok' => true, 'message' => 'Conta marcada como desconectada. A revogação real deve ser feita nas configurações da Meta pela clínica.']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'message' => 'Tabela whatsapp_contas não encontrada. Execute a migration v13.']);
    }
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'message' => 'Método não permitido']);
