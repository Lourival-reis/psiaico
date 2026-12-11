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

if ($method === 'GET') {
    $sql    = 'SELECT * FROM tipos_atendimento WHERE clinica_id = ?';
    $params = [$clinica_id];
    if (isset($_GET['ativo'])) {
        $sql   .= ' AND ativo = ?';
        $params[] = (int)$_GET['ativo'];
    }
    $sql .= ' ORDER BY nome';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    auth_role('admin');
    $b     = body();
    $erros = [];
    if (empty($b['nome']))         $erros['nome']        = 'Obrigatório';
    if (empty($b['duracao_min']))  $erros['duracao_min'] = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $stmt = $pdo->prepare(
        'INSERT INTO tipos_atendimento
            (clinica_id, nome, duracao_min, intervalo_apos_min, valor_padrao,
             permite_recorrencia, exige_elegibilidade, exige_confirmacao_humana)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $clinica_id,
        trim($b['nome']),
        (int)$b['duracao_min'],
        isset($b['intervalo_apos_min'])       ? (int)$b['intervalo_apos_min']             : 10,
        isset($b['valor_padrao'])             ? (float)$b['valor_padrao']                 : 0.00,
        isset($b['permite_recorrencia'])      ? (int)(bool)$b['permite_recorrencia']      : 1,
        isset($b['exige_elegibilidade'])      ? (int)(bool)$b['exige_elegibilidade']      : 0,
        isset($b['exige_confirmacao_humana']) ? (int)(bool)$b['exige_confirmacao_humana'] : 0,
    ]);
    $id   = $pdo->lastInsertId();
    $novo = $pdo->query("SELECT * FROM tipos_atendimento WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'criar', 'tipos_atendimento', $id, null, $novo, $clinica_id);
    json_ok($novo, 201);
}

json_error('Método não permitido.', 405);
