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
$pdo        = db();
$clinica_id = clinica_id($payload);

// ── Detectar coluna de vínculo com psicóloga via INFORMATION_SCHEMA ──────────
function _psi_col(PDO $pdo): string {
    static $cache = null;
    if ($cache !== null) return $cache;
    $r = $pdo->query(
        "SELECT COLUMN_NAME
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME   = 'usuarios'
           AND COLUMN_NAME IN ('psicologa_id','psicologa_referencia_id')
         LIMIT 1"
    );
    $col = $r ? $r->fetchColumn() : false;
    $cache = $col ?: 'NULL';
    return $cache;
}

if ($method === 'GET') {
    $psi_col = _psi_col($pdo);
    try {
        $stmt = $pdo->prepare(
            "SELECT id, nome, email, perfil, {$psi_col} AS psicologa_id, ativo, criado_em
             FROM usuarios WHERE clinica_id = ? ORDER BY nome, email"
        );
        $stmt->execute([$clinica_id]);
        json_ok($stmt->fetchAll());
    } catch (Throwable $e) {
        json_error('Erro ao carregar usuários: ' . $e->getMessage(), 500);
    }
}

if ($method === 'POST') {
    $b     = body();
    $erros = [];
    if (empty($b['nome']))   $erros['nome']   = 'Obrigatório';
    if (empty($b['email']))  $erros['email']  = 'Obrigatório';
    if (empty($b['senha']))  $erros['senha']  = 'Obrigatório';
    if (empty($b['perfil'])) $erros['perfil'] = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $perfis_validos = ['admin', 'recepcao', 'psicologa', 'financeiro'];
    if (!in_array($b['perfil'], $perfis_validos, true)) {
        json_error('Perfil inválido.', 422, ['perfil' => 'Valor inválido']);
    }

    $check = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? AND clinica_id = ?');
    $check->execute([trim($b['email']), $clinica_id]);
    if ($check->fetch()) json_error('E-mail já cadastrado.', 409);

    $psi_col = _psi_col($pdo);
    $hash    = password_hash($b['senha'], PASSWORD_BCRYPT);
    try {
        if ($psi_col !== 'NULL') {
            $pdo->prepare(
                "INSERT INTO usuarios (clinica_id, nome, email, senha_hash, perfil, {$psi_col})
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([
                $clinica_id,
                trim($b['nome']),
                trim($b['email']),
                $hash,
                $b['perfil'],
                !empty($b['psicologa_id']) ? (int)$b['psicologa_id'] : null,
            ]);
        } else {
            $pdo->prepare(
                'INSERT INTO usuarios (clinica_id, nome, email, senha_hash, perfil)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([
                $clinica_id,
                trim($b['nome']),
                trim($b['email']),
                $hash,
                $b['perfil'],
            ]);
        }
        $newId = (int)$pdo->lastInsertId();
        $novo  = $pdo->query(
            "SELECT id, nome, email, perfil, {$psi_col} AS psicologa_id, ativo, criado_em
             FROM usuarios WHERE id = {$newId}"
        )->fetch();
        auditar((string)$payload['sub'], 'criar', 'usuarios', $newId, null, $novo, $clinica_id);
        json_ok($novo, 201);
    } catch (Throwable $e) {
        json_error('Erro ao criar usuário: ' . $e->getMessage(), 500);
    }
}

json_error('Método não permitido.', 405);
