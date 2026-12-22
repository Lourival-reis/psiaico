<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/disponibilidade.php';

$payload    = auth_required();
$clinica_id = clinica_id($payload);

require_once __DIR__ . '/../../includes/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Método não permitido.', 405);
}

$erros = [];
if (empty($_GET['psicologa_id'])) $erros['psicologa_id'] = 'Obrigatório';
if (empty($_GET['tipo_id']))      $erros['tipo_id']      = 'Obrigatório';
if (empty($_GET['modalidade']))   $erros['modalidade']   = 'Obrigatório';
if (empty($_GET['data_inicio']))  $erros['data_inicio']  = 'Obrigatório';
if (empty($_GET['data_fim']))     $erros['data_fim']     = 'Obrigatório';
if ($erros) json_error('Parâmetros obrigatórios faltando.', 422, $erros);

$psicologa_id = (int)$_GET['psicologa_id'];
$tipo_id      = (int)$_GET['tipo_id'];
$modalidade   = $_GET['modalidade'];
$data_inicio  = $_GET['data_inicio'];
$data_fim     = $_GET['data_fim'];
$convenio_id  = !empty($_GET['convenio_id'])  ? (int)$_GET['convenio_id']  : null;
$abordagem_id = !empty($_GET['abordagem_id']) ? (int)$_GET['abordagem_id'] : null;
$max          = !empty($_GET['max'])          ? (int)$_GET['max']           : 10;

$preferencias = [];
if (!empty($_GET['pref_dias'])) {
    $preferencias['dias'] = array_map('intval', explode(',', $_GET['pref_dias']));
}
if (!empty($_GET['pref_hora_inicio'])) {
    $preferencias['hora_inicio'] = $_GET['pref_hora_inicio'];
}
if (!empty($_GET['pref_hora_fim'])) {
    $preferencias['hora_fim'] = $_GET['pref_hora_fim'];
}

$slots = buscar_horarios(
    $psicologa_id,
    $tipo_id,
    $modalidade,
    $data_inicio,
    $data_fim,
    $convenio_id,
    $abordagem_id,
    $preferencias,
    $max,
    $clinica_id
);

json_ok($slots);
