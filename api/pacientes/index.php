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
$pdo        = db();
$perfil     = $payload['perfil'];
$clinica_id = clinica_id($payload);

if ($method === 'GET') {
    $sql    = 'SELECT p.*, c.nome AS convenio_nome
               FROM pacientes p
               LEFT JOIN convenios c ON c.id = p.convenio_id
               WHERE p.clinica_id = ?';
    $params = [$clinica_id];

    if (isset($_GET['ativo'])) {
        $sql   .= ' AND p.ativo = ?';
        $params[] = (int)$_GET['ativo'];
    }
    if (!empty($_GET['psicologa_id'])) {
        $sql   .= ' AND p.psicologa_id = ?';
        $params[] = (int)$_GET['psicologa_id'];
    }
    if (!empty($_GET['q'])) {
        $like    = '%' . $_GET['q'] . '%';
        $sql    .= ' AND (p.nome_registro LIKE ? OR p.nome_social LIKE ? OR p.telefone_whatsapp LIKE ?)';
        $params  = array_merge($params, [$like, $like, $like]);
    }

    $sql .= ' ORDER BY p.nome_registro';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $result = array_map(fn($p) => paciente_para_painel($p, $perfil), $rows);
    json_ok($result);
}

if ($method === 'POST') {
    $b     = body();
    $erros = [];
    if (empty($b['nome_registro']))      $erros['nome_registro']      = 'Obrigatório';
    if (empty($b['telefone_whatsapp']))  $erros['telefone_whatsapp']  = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $stmt = $pdo->prepare(
        'INSERT INTO pacientes
            (clinica_id, nome_registro, nome_social, apelido, cod_pais, telefone_whatsapp, email,
             data_nascimento, genero, cpf, psicologa_id, convenio_id,
             responsavel_nome, responsavel_telefone, cidade, uf, consentimento_lgpd_em)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([
        $clinica_id,
        trim($b['nome_registro']),
        $b['nome_social']           ?? null,
        $b['apelido']               ?? null,
        preg_replace('/\D/', '', $b['cod_pais'] ?? '55') ?: '55',
        preg_replace('/\D/', '', $b['telefone_whatsapp']),
        $b['email']                 ?? null,
        $b['data_nascimento']       ?? null,
        $b['genero']                ?? null,
        $b['cpf']                   ?? null,
        !empty($b['psicologa_id'])  ? (int)$b['psicologa_id'] : null,
        !empty($b['convenio_id'])   ? (int)$b['convenio_id']  : null,
        $b['responsavel_nome']      ?? null,
        $b['responsavel_telefone']  ?? null,
        $b['cidade']                ?? null,
        $b['uf']                    ?? null,
    ]);
    $id   = $pdo->lastInsertId();
    $novo = $pdo->query("SELECT * FROM pacientes WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'criar', 'pacientes', $id, null, paciente_para_painel($novo, 'admin'), $clinica_id);
    json_ok(paciente_para_painel($novo, $perfil), 201);
}

json_error('Método não permitido.', 405);
