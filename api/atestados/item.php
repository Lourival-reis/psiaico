<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';

$payload    = auth_required();
auth_role('admin', 'psicologa');
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

if ($method !== 'GET') json_error('Método não permitido.', 405);

$id = (int)($_GET['id'] ?? 0);
if (!$id) json_error('ID obrigatório.', 400);

// v2: tabela atestados → documentos_emitidos; cpf → cpf_crypt
$stmtA = $pdo->prepare(
    'SELECT a.*, pac.nome_registro AS paciente_nome, pac.nome_social AS paciente_nome_social,
            pac.cpf_crypt AS paciente_cpf
     FROM documentos_emitidos a
     JOIN pacientes pac ON pac.id = a.paciente_id
     WHERE a.id = ? AND a.clinica_id = ?'
);
$stmtA->execute([$id, $clinica_id]);
$atestado = $stmtA->fetch();
if (!$atestado) json_error('Atestado não encontrado.', 404);

// Busca psicóloga — crp pode não existir
try {
    $stmtPsi = $pdo->prepare('SELECT id, nome_exibicao, crp FROM psicologas WHERE id = ?');
    $stmtPsi->execute([$atestado['psicologa_id']]);
    $psi = $stmtPsi->fetch();
} catch (\PDOException $e) {
    $stmtPsi = $pdo->prepare('SELECT id, nome_exibicao FROM psicologas WHERE id = ?');
    $stmtPsi->execute([$atestado['psicologa_id']]);
    $psi = $stmtPsi->fetch();
    if ($psi) $psi['crp'] = '';
}

// Busca configurações da clínica
$stmtCfg = $pdo->prepare(
    "SELECT chave, valor FROM configuracoes WHERE clinica_id = ? AND chave IN ('nome_clinica','endereco','telefone','logo_path','cidade','uf')"
);
$stmtCfg->execute([$clinica_id]);
$cfg = [];
foreach ($stmtCfg->fetchAll() as $row) $cfg[$row['chave']] = $row['valor'];

$public_base = defined('APP_PUBLIC_URL')
    ? APP_PUBLIC_URL
    : ((!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . APP_BASE);
$verify_url = $public_base . '/api/atestados/verificar.php?h=' . $atestado['hash_verificacao'];

// Nome do paciente (nome_social se existir, caso contrário nome_registro)
$paciente_nome = !empty($atestado['paciente_nome_social'])
    ? $atestado['paciente_nome_social']
    : $atestado['paciente_nome'];

$cidade_uf = trim(($cfg['cidade'] ?? '') . (isset($cfg['uf']) && $cfg['uf'] ? '/' . $cfg['uf'] : ''));

json_ok([
    'id'                => $atestado['id'],
    'tipo'              => $atestado['tipo'],
    'finalidade'        => $atestado['finalidade'] ?? '',
    'data_atendimento'  => $atestado['data_atendimento'],
    'hora_inicio'       => $atestado['hora_inicio'],
    'hora_fim'          => $atestado['hora_fim'],
    'gerado_em'         => $atestado['gerado_em'],
    'hash_verificacao'  => $atestado['hash_verificacao'],
    'verify_url'        => $verify_url,
    'paciente_id'       => $atestado['paciente_id'],
    'paciente_nome'     => $paciente_nome,
    'paciente_cpf'      => $atestado['paciente_cpf'] ?? '',
    'psicologa_id'      => $atestado['psicologa_id'],
    'psicologa_nome'    => $psi['nome_exibicao'] ?? '',
    'psicologa_crp'     => $psi['crp'] ?? '',
    'clinica_nome'      => $cfg['nome_clinica'] ?? '',
    'clinica_endereco'  => $cfg['endereco'] ?? '',
    'clinica_telefone'  => $cfg['telefone'] ?? '',
    'clinica_logo_path' => $cfg['logo_path'] ?? '',
    'clinica_logo_url'  => !empty($cfg['logo_path']) ? APP_BASE . '/' . $cfg['logo_path'] : '',
    'cidade_uf'         => $cidade_uf,
]);
