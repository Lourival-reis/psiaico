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
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

$stmt = $pdo->prepare('SELECT * FROM tipos_atendimento WHERE id = ? AND clinica_id = ?');
$stmt->execute([$id, $clinica_id]);
$tipo = $stmt->fetch();
if (!$tipo) json_error('Tipo de atendimento não encontrado.', 404);

if ($method === 'GET') {
    json_ok($tipo);
}

if ($method === 'PUT') {
    auth_role('admin');
    $b     = body();
    $antes = $tipo;

    $campos = [];
    $params = [];
    $permitidos = [
        'nome', 'duracao_min', 'intervalo_apos_min', 'valor_padrao',
        'permite_recorrencia', 'exige_elegibilidade', 'exige_confirmacao_humana', 'ativo'
    ];
    $bools = ['permite_recorrencia', 'exige_elegibilidade', 'exige_confirmacao_humana', 'ativo'];
    $ints  = ['duracao_min', 'intervalo_apos_min'];
    foreach ($permitidos as $c) {
        if (array_key_exists($c, $b)) {
            $campos[] = "$c = ?";
            if (in_array($c, $bools))      $params[] = (int)(bool)$b[$c];
            elseif (in_array($c, $ints))   $params[] = (int)$b[$c];
            elseif ($c === 'valor_padrao') $params[] = (float)$b[$c];
            else                           $params[] = trim($b[$c]);
        }
    }
    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    $params[] = $id;
    $params[] = $clinica_id;

    $pdo->prepare('UPDATE tipos_atendimento SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
        ->execute($params);

    $depois = $pdo->query("SELECT * FROM tipos_atendimento WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'atualizar', 'tipos_atendimento', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare('UPDATE tipos_atendimento SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'tipos_atendimento', $id, $tipo, null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
