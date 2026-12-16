<?php
// api/whatsapp/contas.php — Gestão das contas WhatsApp conectadas via Embedded Signup
// GET  : lista contas (admin)
// POST : action=gerar_link, action=testar
// DELETE ?id= : desconecta (marca como disconnected no Psiaico)

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/whatsapp.php';

header('Content-Type: application/json; charset=utf-8');

$usuario = auth_requer(['admin']);

$method = $_SERVER['REQUEST_METHOD'];
$pdo    = db();

// ── GET — lista todas as contas ───────────────────────────────────────────────
if ($method === 'GET') {
    $rows = $pdo->query("
        SELECT wc.id, wc.clinica_id, wc.waba_id, wc.phone_number_id,
               wc.display_phone_number, wc.display_name, wc.connection_type,
               wc.status, wc.error_step, wc.link_token,
               wc.connected_at, wc.verified_at, wc.token_expiry,
               c.razao_social AS clinica_nome
        FROM whatsapp_contas wc
        LEFT JOIN clinicas c ON c.id = wc.clinica_id
        ORDER BY wc.created_at DESC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Adiciona link de conexão para cada conta (nunca exibe o token de acesso)
    $base_link = APP_PUBLIC_URL . '/pages/conectar-whatsapp.php';
    foreach ($rows as &$row) {
        $row['link_conexao'] = $row['link_token']
            ? $base_link . '?c=' . $row['link_token']
            : null;
        // Nunca retorna access_token
    }
    unset($row);

    echo json_encode(['ok' => true, 'data' => $rows]);
    exit;
}

// ── POST — ações ──────────────────────────────────────────────────────────────
if ($method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $body['action'] ?? '';

    // Gera ou retorna o link_token de uma clínica (identificador opaco)
    if ($action === 'gerar_link') {
        $clinica_id = (int)($body['clinica_id'] ?? 0);
        if (!$clinica_id) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'clinica_id obrigatório']);
            exit;
        }

        // Verifica se a clínica já tem conta — se sim, regenera o link_token
        $token = bin2hex(random_bytes(16)); // 32 chars hex

        // Tenta gravar em wa_link_token na tabela clinicas
        try {
            $pdo->prepare("UPDATE clinicas SET wa_link_token = ? WHERE id = ?")
                ->execute([$token, $clinica_id]);
        } catch (Throwable) {
            // Coluna pode não existir ainda — tenta em whatsapp_contas (linha existente)
            $pdo->prepare("UPDATE whatsapp_contas SET link_token = ? WHERE clinica_id = ?")
                ->execute([$token, $clinica_id]);
        }

        $link = APP_PUBLIC_URL . '/pages/conectar-whatsapp.php?c=' . $token;
        echo json_encode(['ok' => true, 'data' => ['link' => $link, 'token' => $token]]);
        exit;
    }

    // Envia mensagem de teste usando o token e phone_number_id da conta
    if ($action === 'testar') {
        $conta_id  = (int)($body['conta_id'] ?? 0);
        $numero_to = preg_replace('/\D/', '', $body['numero'] ?? '');

        if (!$conta_id || !$numero_to) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'conta_id e numero são obrigatórios']);
            exit;
        }

        $conta = $pdo->prepare(
            "SELECT * FROM whatsapp_contas WHERE id = ? LIMIT 1"
        );
        $conta->execute([$conta_id]);
        $row = $conta->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            echo json_encode(['ok' => false, 'message' => 'Conta não encontrada']);
            exit;
        }

        $token_plain = wa_token_decrypt($row['access_token']);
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

        $data = json_decode($resp, true);
        if ($code >= 200 && $code < 300) {
            echo json_encode(['ok' => true, 'message' => 'Mensagem de teste enviada!']);
        } else {
            $err_msg = $data['error']['message'] ?? ('HTTP ' . $code);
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
    $pdo->prepare(
        "UPDATE whatsapp_contas SET status = 'disconnected' WHERE id = ?"
    )->execute([$id]);

    echo json_encode(['ok' => true, 'message' => 'Conta marcada como desconectada. A revogação real deve ser feita nas configurações da Meta pela clínica.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'message' => 'Método não permitido']);
