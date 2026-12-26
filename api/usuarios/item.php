<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_role('admin');
$method     = $_SERVER['REQUEST_METHOD'];
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

// ── Detectar coluna de vínculo com psicóloga via INFORMATION_SCHEMA ──────────
$r = $pdo->query(
    "SELECT COLUMN_NAME
     FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME   = 'usuarios'
       AND COLUMN_NAME IN ('psicologa_id','psicologa_referencia_id')
     LIMIT 1"
);
$psi_col = ($r ? $r->fetchColumn() : false) ?: 'NULL';

$stmt = $pdo->prepare(
    "SELECT id, nome, email, perfil, {$psi_col} AS psicologa_id, ativo, criado_em
     FROM usuarios WHERE id = ? AND clinica_id = ?"
);
$stmt->execute([$id, $clinica_id]);
$usr = $stmt->fetch();
if (!$usr) json_error('Usuário não encontrado.', 404);

if ($method === 'GET') {
    json_ok($usr);
}

if ($method === 'PUT') {
    $b     = body();
    $antes = $usr;

    $campos = [];
    $params = [];

    if (array_key_exists('nome', $b) && !empty($b['nome'])) {
        $campos[] = 'nome = ?';
        $params[] = trim($b['nome']);
    }
    if (array_key_exists('email', $b) && !empty($b['email'])) {
        $check = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? AND clinica_id = ? AND id != ?');
        $check->execute([trim($b['email']), $clinica_id, $id]);
        if ($check->fetch()) json_error('E-mail já em uso por outro usuário.', 409);
        $campos[] = 'email = ?';
        $params[] = trim($b['email']);
    }
    if (array_key_exists('perfil', $b)) {
        $perfis_validos = ['admin', 'recepcao', 'psicologa', 'financeiro'];
        if (!in_array($b['perfil'], $perfis_validos, true)) {
            json_error('Perfil inválido.', 422, ['perfil' => 'Valor inválido']);
        }
        $campos[] = 'perfil = ?';
        $params[] = $b['perfil'];
    }
    if (array_key_exists('psicologa_id', $b) && $psi_col !== 'NULL') {
        $campos[] = "{$psi_col} = ?";
        $params[] = $b['psicologa_id'] ? (int)$b['psicologa_id'] : null;
    }
    if (array_key_exists('ativo', $b)) {
        $campos[] = 'ativo = ?';
        $params[] = (int)(bool)$b['ativo'];
    }
    if (!empty($b['nova_senha'])) {
        $campos[] = 'senha_hash = ?';
        $params[] = password_hash($b['nova_senha'], PASSWORD_BCRYPT);
    }

    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    $params[] = $id;
    $params[] = $clinica_id;

    $pdo->prepare('UPDATE usuarios SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
        ->execute($params);

    $depois = $pdo->query(
        "SELECT id, nome, email, perfil, {$psi_col} AS psicologa_id, ativo, criado_em
         FROM usuarios WHERE id = {$id}"
    )->fetch();
    auditar((string)$payload['sub'], 'atualizar', 'usuarios', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

if ($method === 'DELETE') {
    $pdo->prepare('UPDATE usuarios SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'usuarios', $id, $usr, null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
