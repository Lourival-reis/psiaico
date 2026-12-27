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

$stmt = $pdo->prepare("SELECT id FROM whatsapp_conversas WHERE id = ? AND clinica_id = ?");
$stmt->execute([$id, $clinica_id]);
if (!$stmt->fetch()) json_error('Contato não encontrado.', 404);

$b = body();
$texto = trim($b['texto'] ?? '');
if ($texto === '') json_error('Texto da nota é obrigatório.', 422);

$pdo->prepare(
    "INSERT INTO crm_notas_eventos (contato_id, clinica_id, tipo, descricao, usuario_id)
     VALUES (?, ?, 'nota_interna', ?, ?)"
)->execute([$id, $clinica_id, $texto, (int)$payload['sub']]);

$nota_id = (int)$pdo->lastInsertId();

json_ok([
    'id'        => $nota_id,
    'tipo'      => 'nota_interna',
    'texto'     => $texto,
    'criado_em' => date('Y-m-d H:i:s'),
], 201);
