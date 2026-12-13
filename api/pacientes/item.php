<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/../../includes/nomes.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$perfil     = $payload['perfil'];
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

$stmt = $pdo->prepare(
    'SELECT p.*, c.nome AS convenio_nome
     FROM pacientes p
     LEFT JOIN convenios c ON c.id = p.convenio_id
     WHERE p.id = ? AND p.clinica_id = ?'
);
$stmt->execute([$id, $clinica_id]);
$pac = $stmt->fetch();
if (!$pac) json_error('Paciente não encontrado.', 404);

if ($method === 'GET') {
    $result = paciente_para_painel($pac, $perfil);

    $stmtC = $pdo->prepare(
        'SELECT pc.*, c.nome AS convenio_nome
         FROM paciente_convenios pc
         JOIN convenios c ON c.id = pc.convenio_id
         WHERE pc.paciente_id = ?'
    );
    $stmtC->execute([$id]);
    $result['paciente_convenios'] = $stmtC->fetchAll();

    json_ok($result);
}

if ($method === 'PUT') {
    $b     = body();
    $antes = paciente_para_painel($pac, 'admin');

    $campos = [];
    $params = [];

    // Campos sensíveis só para admin/financeiro
    $pode_editar_registro = in_array($perfil, ['admin', 'financeiro'], true);

    $permitidos_todos = [
        'nome_social', 'apelido', 'cod_pais', 'telefone_whatsapp', 'email',
        'data_nascimento', 'genero', 'psicologa_id', 'convenio_id',
        'responsavel_nome', 'responsavel_telefone',
        'elegivel_social', 'ativo', 'cidade', 'uf'
    ];
    $permitidos_admin = ['nome_registro', 'cpf'];

    foreach ($permitidos_todos as $c) {
        if (array_key_exists($c, $b)) {
            $campos[] = "$c = ?";
            if (in_array($c, ['elegivel_social', 'ativo'])) {
                $params[] = (int)(bool)$b[$c];
            } elseif (in_array($c, ['psicologa_id', 'convenio_id'])) {
                $params[] = !empty($b[$c]) ? (int)$b[$c] : null;
            } elseif ($c === 'telefone_whatsapp') {
                $params[] = $b[$c] === '' ? null : preg_replace('/\D/', '', $b[$c]);
            } elseif ($c === 'cod_pais') {
                $params[] = $b[$c] === '' ? '55' : preg_replace('/\D/', '', $b[$c]);
            } else {
                $params[] = $b[$c] === '' ? null : $b[$c];
            }
        }
    }
    if ($pode_editar_registro) {
        foreach ($permitidos_admin as $c) {
            if (array_key_exists($c, $b)) {
                $campos[] = "$c = ?";
                $params[] = $b[$c] === '' ? null : $b[$c];
            }
        }
    }

    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    $params[] = $id;
    $params[] = $clinica_id;

    $pdo->prepare('UPDATE pacientes SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
        ->execute($params);

    $depois_raw = $pdo->query("SELECT * FROM pacientes WHERE id = $id")->fetch();
    $depois     = paciente_para_painel($depois_raw, 'admin');
    auditar((string)$payload['sub'], 'atualizar', 'pacientes', $id, $antes, $depois, $clinica_id);
    json_ok(paciente_para_painel($depois_raw, $perfil));
}

if ($method === 'DELETE') {
    auth_role('admin', 'recepcao');
    $pdo->prepare('UPDATE pacientes SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'pacientes', $id, paciente_para_painel($pac, 'admin'), null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
