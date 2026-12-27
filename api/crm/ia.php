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

$stmt = $pdo->prepare(
    "SELECT id, ia_pausada FROM whatsapp_conversas WHERE id = ? AND clinica_id = ?"
);
$stmt->execute([$id, $clinica_id]);
$contato = $stmt->fetch();
if (!$contato) json_error('Contato não encontrado.', 404);

$novo_estado = $contato['ia_pausada'] ? 0 : 1;

$pdo->prepare(
    "UPDATE whatsapp_conversas SET ia_pausada = ? WHERE id = ? AND clinica_id = ?"
)->execute([$novo_estado, $id, $clinica_id]);

$tipo      = $novo_estado ? 'ia_pausada' : 'ia_retomada';
$descricao = $novo_estado
    ? 'IA pausada — atendimento humano assumido'
    : 'IA retomada — atendimento automático reativado';

$pdo->prepare(
    "INSERT INTO crm_notas_eventos (contato_id, clinica_id, tipo, descricao, usuario_id)
     VALUES (?, ?, ?, ?, ?)"
)->execute([$id, $clinica_id, $tipo, $descricao, (int)$payload['sub']]);

json_ok(['ia_pausada' => (bool)$novo_estado]);
