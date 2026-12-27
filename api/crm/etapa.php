<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

if ($method !== 'POST') json_error('Método não permitido.', 405);

$id = (int)($_GET['id'] ?? 0);
if (!$id) json_error('ID inválido.', 400);

$b = body();
$nova_etapa_id = isset($b['etapa_id']) ? (int)$b['etapa_id'] : null;

// Verifica que o contato existe e pertence à clínica
$stmt = $pdo->prepare(
    "SELECT id, crm_etapa_id FROM whatsapp_conversas WHERE id = ? AND clinica_id = ?"
);
$stmt->execute([$id, $clinica_id]);
$contato = $stmt->fetch();
if (!$contato) json_error('Contato não encontrado.', 404);

// Busca nomes das etapas para o log
$etapa_ant = null;
$etapa_nov = null;
if ($contato['crm_etapa_id']) {
    $r = $pdo->prepare("SELECT nome FROM crm_etapas WHERE id = ?");
    $r->execute([$contato['crm_etapa_id']]);
    $etapa_ant = $r->fetchColumn() ?: 'Sem etapa';
}
if ($nova_etapa_id) {
    $r = $pdo->prepare("SELECT id, nome FROM crm_etapas WHERE id = ?");
    $r->execute([$nova_etapa_id]);
    $row_etapa = $r->fetch();
    if (!$row_etapa) json_error('Etapa não encontrada.', 404);
    $etapa_nov = $row_etapa['nome'];
}

// Atualiza
$pdo->prepare(
    "UPDATE whatsapp_conversas SET crm_etapa_id = ? WHERE id = ? AND clinica_id = ?"
)->execute([$nova_etapa_id ?: null, $id, $clinica_id]);

// Registra evento
$descricao = $etapa_ant
    ? "Etapa alterada de \"{$etapa_ant}\" para \"{$etapa_nov}\""
    : "Etapa definida como \"{$etapa_nov}\"";
if (!$nova_etapa_id) $descricao = "Etapa removida (era \"{$etapa_ant}\")";

$pdo->prepare(
    "INSERT INTO crm_notas_eventos (contato_id, clinica_id, tipo, descricao, usuario_id)
     VALUES (?, ?, 'mudanca_etapa', ?, ?)"
)->execute([$id, $clinica_id, $descricao, (int)$payload['sub']]);

json_ok(['etapa_id' => $nova_etapa_id]);
