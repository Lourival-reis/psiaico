<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);
$id         = (int)($_GET['id'] ?? 0);
if (!$id) json_error('ID inválido.', 400);

// Buscar bloqueio
$stmt = $pdo->prepare('SELECT * FROM bloqueios WHERE id = ?');
$stmt->execute([$id]);
$bloqueio = $stmt->fetch();
if (!$bloqueio) json_error('Não encontrado.', 404);

// Verificar permissão: psicóloga só acessa seus próprios
if ($payload['perfil'] === 'psicologa' && $bloqueio['psicologa_id'] != ($payload['psi_id'] ?? 0)) {
    json_error('Acesso negado.', 403);
}

if ($method === 'GET') {
    json_ok($bloqueio);
}

if ($method === 'PUT') {
    $b     = body();
    $erros = [];
    if (isset($b['inicio']) && empty($b['inicio'])) $erros['inicio'] = 'Obrigatório';
    if (isset($b['fim'])    && empty($b['fim']))    $erros['fim']    = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $pdo->prepare(
        'UPDATE bloqueios SET inicio = ?, fim = ?, motivo = ? WHERE id = ?'
    )->execute([
        $b['inicio'] ?? $bloqueio['inicio'],
        $b['fim']    ?? $bloqueio['fim'],
        array_key_exists('motivo', $b) ? ($b['motivo'] ?: null) : $bloqueio['motivo'],
        $id,
    ]);
    $atualizado = $pdo->query("SELECT * FROM bloqueios WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'atualizar', 'bloqueios', $id, $bloqueio, $atualizado, $clinica_id);
    json_ok($atualizado);
}

if ($method === 'DELETE') {
    $pdo->prepare('DELETE FROM bloqueios WHERE id = ?')->execute([$id]);
    auditar((string)$payload['sub'], 'excluir', 'bloqueios', $id, $bloqueio, null, $clinica_id);
    json_ok(['excluido' => true]);
}

json_error('Método não permitido.', 405);
