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

$stmt = $pdo->prepare('SELECT * FROM feriados WHERE id = ? AND clinica_id = ?');
$stmt->execute([$id, $clinica_id]);
$row = $stmt->fetch();
if (!$row) json_error('Feriado não encontrado.', 404);

if ($method === 'PUT') {
    auth_role('admin');
    $b      = body();
    $antes  = $row;
    $campos = [];
    $params = [];

    $cats_validas = ['feriado', 'recesso', 'ferias'];

    if (array_key_exists('data', $b)) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['data'])) {
            json_error('Formato de data inválido (AAAA-MM-DD).', 422);
        }
        $campos[] = 'data = ?';
        $params[] = $b['data'];
    }
    if (array_key_exists('nome', $b)) {
        if (empty($b['nome'])) json_error('Nome obrigatório.', 422);
        $campos[] = 'nome = ?';
        $params[] = trim($b['nome']);
    }
    if (array_key_exists('categoria', $b)) {
        if (!in_array($b['categoria'], $cats_validas, true)) json_error('Categoria inválida.', 422);
        $campos[] = 'categoria = ?';
        $params[] = $b['categoria'];
    }
    if (array_key_exists('descricao', $b)) {
        $campos[] = 'descricao = ?';
        $params[] = !empty($b['descricao']) ? trim($b['descricao']) : null;
    }
    if (array_key_exists('ativo', $b)) {
        $campos[] = 'ativo = ?';
        $params[] = (int)(bool)$b['ativo'];
    }

    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    $params[] = $id;

    try {
        $pdo->prepare('UPDATE feriados SET ' . implode(', ', $campos) . ' WHERE id = ?')
            ->execute($params);
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'uq_feriado')) {
            json_error('Já existe um registro para esta data.', 409);
        }
        throw $e;
    }

    $depois = $pdo->prepare('SELECT * FROM feriados WHERE id = ?');
    $depois->execute([$id]);
    $depois = $depois->fetch();
    auditar((string)$payload['sub'], 'atualizar', 'feriados', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare('DELETE FROM feriados WHERE id = ? AND clinica_id = ?')
        ->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'excluir', 'feriados', $id, $row, null, $clinica_id);
    json_ok(['deleted' => true]);
}

json_error('Método não permitido.', 405);
