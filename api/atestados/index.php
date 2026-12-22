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

// ── GET: listar atestados de um paciente ──────────────────────────────────────
if ($method === 'GET') {
    $pac_id = (int)($_GET['paciente_id'] ?? 0);
    if (!$pac_id) json_error('paciente_id obrigatório.', 400);

    // v2: tabela atestados → documentos_emitidos
    $stmt = $pdo->prepare(
        'SELECT a.*, ps.nome_exibicao AS psicologa_nome, pac.nome_registro AS paciente_nome
         FROM documentos_emitidos a
         JOIN psicologas ps  ON ps.id = a.psicologa_id
         JOIN pacientes  pac ON pac.id = a.paciente_id
         WHERE a.clinica_id = ? AND a.paciente_id = ?
         ORDER BY a.gerado_em DESC'
    );
    $stmt->execute([$clinica_id, $pac_id]);
    json_ok($stmt->fetchAll());
}

// ── POST: gerar atestado ──────────────────────────────────────────────────────
if ($method === 'POST') {
    $b = body();

    $pac_id = (int)($b['paciente_id'] ?? 0);
    if (!$pac_id) json_error('paciente_id obrigatório.', 400);
    if (empty($b['data_atendimento'])) json_error('data_atendimento obrigatório.', 400);

    // Busca paciente — v2: cpf → cpf_crypt, psicologa_id → psicologa_referencia_id
    $stmtPac = $pdo->prepare(
        'SELECT id, nome_registro, nome_social, cpf_crypt AS cpf, psicologa_referencia_id AS psicologa_id
         FROM pacientes WHERE id = ? AND clinica_id = ?'
    );
    $stmtPac->execute([$pac_id, $clinica_id]);
    $pac = $stmtPac->fetch();
    if (!$pac) json_error('Paciente não encontrado.', 404);

    // Resolve psicologa_id
    $psi_id = !empty($b['psicologa_id']) ? (int)$b['psicologa_id'] : (int)($pac['psicologa_id'] ?? 0);
    if (!$psi_id) json_error('psicologa_id obrigatório (paciente não tem profissional vinculado).', 400);

    // Busca psicóloga — crp pode ou não existir
    try {
        $stmtPsi = $pdo->prepare('SELECT id, nome_exibicao, crp FROM psicologas WHERE id = ? AND clinica_id = ?');
        $stmtPsi->execute([$psi_id, $clinica_id]);
        $psi = $stmtPsi->fetch();
    } catch (\PDOException $e) {
        // Fallback: coluna crp pode não existir
        $stmtPsi = $pdo->prepare('SELECT id, nome_exibicao FROM psicologas WHERE id = ? AND clinica_id = ?');
        $stmtPsi->execute([$psi_id, $clinica_id]);
        $psi = $stmtPsi->fetch();
        if ($psi) $psi['crp'] = '';
    }
    if (!$psi) json_error('Psicóloga não encontrada.', 404);

    // Busca configurações da clínica
    $stmtCfg = $pdo->prepare(
        "SELECT chave, valor FROM configuracoes WHERE clinica_id = ? AND chave IN ('nome_clinica','endereco','telefone','logo_path')"
    );
    $stmtCfg->execute([$clinica_id]);
    $cfg = [];
    foreach ($stmtCfg->fetchAll() as $row) $cfg[$row['chave']] = $row['valor'];

    // Gera hash único
    $hash = bin2hex(random_bytes(32));

    $public_base = defined('APP_PUBLIC_URL')
        ? APP_PUBLIC_URL
        : ((!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . APP_BASE);
    $verify_url = $public_base . '/api/atestados/verificar.php?h=' . $hash;

    // v2: tipos válidos em documentos_emitidos.tipo ENUM
    $tipos_validos = ['declaracao','atestado_psicologico','relatorio','relatorio_multiprofissional',
                      'laudo','parecer','encaminhamento','outro'];
    // Mapeia tipos legados para v2
    $tipo_mapa = ['comparecimento' => 'declaracao'];
    $tipo_input = $b['tipo'] ?? 'comparecimento';
    $tipo = in_array($tipo_input, $tipos_validos, true)
            ? $tipo_input
            : ($tipo_mapa[$tipo_input] ?? 'declaracao');

    $finalidade = !empty($b['finalidade']) ? trim($b['finalidade']) : null;
    $sessao_id  = !empty($b['sessao_id']) ? (int)$b['sessao_id'] : null;
    $hora_ini   = !empty($b['hora_inicio']) ? $b['hora_inicio'] : null;
    $hora_fim   = !empty($b['hora_fim'])    ? $b['hora_fim']    : null;
    $gerado_por = (int)$payload['sub'];

    // v2: INSERT em documentos_emitidos
    $stmt = $pdo->prepare(
        'INSERT INTO documentos_emitidos
            (clinica_id, paciente_id, psicologa_id, sessao_id, tipo, finalidade, hash_verificacao,
             data_atendimento, hora_inicio, hora_fim, gerado_em, gerado_por)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)'
    );
    $stmt->execute([
        $clinica_id,
        $pac_id,
        $psi_id,
        $sessao_id,
        $tipo,
        $finalidade,
        $hash,
        $b['data_atendimento'],
        $hora_ini,
        $hora_fim,
        $gerado_por,
    ]);
    $id = (int)$pdo->lastInsertId();

    json_ok([
        'id'               => $id,
        'hash_verificacao' => $hash,
        'verify_url'       => $verify_url,
    ], 201);
}

json_error('Método não permitido.', 405);
