<?php
// api/anamnese/bloco_a.php — Bloco A: dados cadastrais (não clínicos)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_role('admin', 'recepcao', 'psicologa');
$method     = $_SERVER['REQUEST_METHOD'];
$paciente_id = (int)($_GET['paciente_id'] ?? 0);
$clinica_id = clinica_id($payload);
$pdo        = db();

if (!$paciente_id) json_error('paciente_id é obrigatório.', 400);

// Verifica que o paciente pertence à clínica
$stmt = $pdo->prepare('SELECT * FROM pacientes WHERE id = ? AND clinica_id = ?');
$stmt->execute([$paciente_id, $clinica_id]);
$pac = $stmt->fetch();
if (!$pac) json_error('Paciente não encontrado.', 404);

$campos_bloco_a = [
    'nome_registro', 'nome_social', 'data_nascimento', 'cpf',
    'genero', 'genero_pronomes', 'estado_civil', 'escolaridade', 'profissao',
    'composicao_familiar', 'cod_pais', 'telefone_whatsapp', 'email',
    'cidade', 'uf', 'endereco_json', 'contato_emergencia_json',
    'responsavel_nome', 'responsavel_telefone',
];

if ($method === 'GET') {
    $result = [];
    foreach ($campos_bloco_a as $campo) {
        $result[$campo] = $pac[$campo] ?? null;
    }
    $result['id'] = $pac['id'];
    json_ok($result);
}

if ($method === 'PUT') {
    $b = body();

    // Apenas admin/psicologa podem editar nome_registro e cpf
    $pode_editar_sensivel = in_array($payload['perfil'], ['admin', 'psicologa'], true);

    $campos_edit = [
        'nome_social', 'data_nascimento', 'genero', 'genero_pronomes',
        'estado_civil', 'escolaridade', 'profissao', 'composicao_familiar',
        'cod_pais', 'telefone_whatsapp', 'email', 'cidade', 'uf',
        'endereco_json', 'contato_emergencia_json',
        'responsavel_nome', 'responsavel_telefone',
    ];
    if ($pode_editar_sensivel) {
        $campos_edit[] = 'nome_registro';
        $campos_edit[] = 'cpf';
    }

    $sets   = [];
    $params = [];
    foreach ($campos_edit as $c) {
        if (array_key_exists($c, $b)) {
            $sets[]   = "$c = ?";
            $params[] = ($b[$c] === '' || $b[$c] === null) ? null : $b[$c];
        }
    }

    if (!$sets) json_error('Nenhum campo para atualizar.', 400);

    $params[] = $paciente_id;
    $params[] = $clinica_id;
    $pdo->prepare('UPDATE pacientes SET ' . implode(', ', $sets) . ' WHERE id = ? AND clinica_id = ?')
        ->execute($params);

    $depois_stmt = $pdo->prepare('SELECT * FROM pacientes WHERE id = ?');
    $depois_stmt->execute([$paciente_id]);
    $depois_raw = $depois_stmt->fetch();

    $depois_log = [];
    foreach ($campos_bloco_a as $c) {
        $depois_log[$c] = $depois_raw[$c] ?? null;
    }

    auditar((string)$payload['sub'], 'atualizar', 'anamnese_bloco_a', $paciente_id, null, $depois_log, $clinica_id);

    $result = [];
    foreach ($campos_bloco_a as $campo) {
        $result[$campo] = $depois_raw[$campo] ?? null;
    }
    $result['id'] = $paciente_id;
    json_ok($result);
}

json_error('Método não permitido.', 405);
