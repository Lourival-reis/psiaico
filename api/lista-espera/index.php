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
    // v2: lista_espera usa contato_id (não paciente_id), servico_id (não tipo_id), condicao_id
    // Para compatibilidade com frontend que espera paciente_nome e tipo_nome, fazemos JOINs
    $stmt = $pdo->prepare(
        'SELECT le.*,
                COALESCE(p.nome_social, p.nome_registro) AS paciente_nome,
                sv.nome AS tipo_nome,
                ps.nome_exibicao AS psicologa_nome
         FROM lista_espera le
         LEFT JOIN pacientes  p  ON p.id  = le.paciente_id AND p.clinica_id = ?
         LEFT JOIN servicos   sv ON sv.id = le.servico_id
         LEFT JOIN psicologas ps ON ps.id = le.psicologa_id
         WHERE le.clinica_id = ? AND le.status = ?
         ORDER BY le.criado_em ASC'
    );
    $stmt->execute([$clinica_id, $clinica_id, 'aguardando']);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    $b = body();
    // v2: servico_id obrigatório (aceita tipo_id como compat alias)
    $servico_id = !empty($b['servico_id']) ? (int)$b['servico_id'] : (!empty($b['tipo_id']) ? (int)$b['tipo_id'] : 0);
    if (empty($b['paciente_id']) || !$servico_id) {
        json_error('paciente_id e servico_id (ou tipo_id) são obrigatórios.', 422);
    }

    // v2: lista_espera requer contato_id; usa paciente_id como proxy (cria contato se necessário)
    // Por ora usa paciente_id diretamente enquanto tabela contatos não está totalmente populada
    $paciente_id = (int)$b['paciente_id'];
    $condicao_id = !empty($b['convenio_id']) ? (int)$b['convenio_id'] : (!empty($b['condicao_id']) ? (int)$b['condicao_id'] : null);

    // Busca contato_id associado ao paciente
    $stmtCt = $pdo->prepare('SELECT c.id FROM contatos c JOIN pacientes p ON p.telefone_e164 = c.telefone_e164 WHERE p.id = ? AND c.clinica_id = ? LIMIT 1');
    $stmtCt->execute([$paciente_id, $clinica_id]);
    $contato_row = $stmtCt->fetch();
    if (!$contato_row) json_error('Contato não encontrado para este paciente.', 404);
    $contato_id = (int)$contato_row['id'];

    $stmt = $pdo->prepare(
        'INSERT INTO lista_espera (clinica_id, contato_id, paciente_id, servico_id, condicao_id, psicologa_id, preferencias, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $clinica_id,
        $contato_id,
        $paciente_id,
        $servico_id,
        $condicao_id,
        !empty($b['psicologa_id']) ? (int)$b['psicologa_id'] : null,
        isset($b['preferencias']) ? json_encode($b['preferencias']) : null,
        'aguardando',
    ]);
    $id   = $pdo->lastInsertId();
    $nova = $pdo->query("SELECT * FROM lista_espera WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'criar', 'lista_espera', $id, null, $nova, $clinica_id);
    json_ok($nova, 201);
}

json_error('Método não permitido.', 405);
