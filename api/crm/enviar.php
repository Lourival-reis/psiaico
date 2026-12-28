<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/whatsapp.php';
require_once __DIR__ . '/setup.php';

$payload    = auth_required();
$pdo        = db();
$clinica_id = clinica_id($payload);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Método não permitido.', 405);

$id   = (int)($_GET['id'] ?? 0);
$body = json_decode(file_get_contents('php://input'), true) ?? [];
$texto = trim($body['texto'] ?? '');

if (!$id)    json_error('ID inválido.', 400);
if (!$texto) json_error('Texto obrigatório.', 400);
if (mb_strlen($texto) > 4096) json_error('Mensagem muito longa (máx 4096 caracteres).', 400);

crm_ensure_schema($pdo);

// Busca conversa
$stmt = $pdo->prepare("SELECT * FROM whatsapp_conversas WHERE id = ? AND clinica_id = ?");
$stmt->execute([$id, $clinica_id]);
$conversa = $stmt->fetch();
if (!$conversa) json_error('Contato não encontrado.', 404);

// Envia via WhatsApp API
$ok = wa_send_text($conversa['telefone'], $texto, $clinica_id);
if (!$ok) json_error('Falha ao enviar via WhatsApp. Verifique a janela de 24h e as configurações da conta.', 502);

// Busca nome do atendente
$usuario_id = (int)($payload['sub'] ?? 0);
$u = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ?");
$u->execute([$usuario_id]);
$urow  = $u->fetch();
$autor = $urow['nome'] ?? 'Atendente';

// Salva na timeline como wa_humano
$ins = $pdo->prepare(
    "INSERT INTO crm_notas_eventos (contato_id, clinica_id, tipo, descricao, usuario_id)
     VALUES (?, ?, 'wa_humano', ?, ?)"
);
$ins->execute([$id, $clinica_id, $texto, $usuario_id]);

// Atualiza resumo e direção da última mensagem
try {
    $resumo = mb_substr($texto, 0, 100);
    $pdo->prepare(
        "UPDATE whatsapp_conversas
         SET ultima_msg_direcao = 'saida',
             ultima_msg_resumo  = ?,
             atualizado_em      = NOW()
         WHERE id = ? AND clinica_id = ?"
    )->execute([$resumo, $id, $clinica_id]);
} catch (Throwable $e) {
    // Colunas CRM ainda não existem — ignora
}

json_ok(['enviado' => true, 'autor' => $autor]);
