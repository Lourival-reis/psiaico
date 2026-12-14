<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_required();
auth_role('admin', 'psicologa');
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);
$perfil     = $payload['perfil'];
$psi_id     = $payload['psi_id'] ?? null; // null para admin

if ($method === 'GET') {
    $paciente_id = (int)($_GET['paciente_id'] ?? 0);
    if (!$paciente_id) json_error('paciente_id obrigatório.', 400);

    $sql    = 'SELECT pr.id, pr.texto, pr.sessao_id, pr.criado_em, pr.atualizado_em,
                      ps.nome_exibicao AS psicologa_nome
               FROM prontuarios pr
               JOIN psicologas ps ON ps.id = pr.psicologa_id
               WHERE pr.clinica_id = ? AND pr.paciente_id = ?';
    $params = [$clinica_id, $paciente_id];

    // Psicóloga só vê seus próprios registros
    if ($perfil === 'psicologa' && $psi_id) {
        $sql   .= ' AND pr.psicologa_id = ?';
        $params[] = (int)$psi_id;
    }

    $sql .= ' ORDER BY pr.criado_em DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    $b = body();
    if (empty($b['paciente_id'])) json_error('paciente_id obrigatório.', 400);
    if (empty($b['texto']))       json_error('texto obrigatório.', 400);

    // Determina psicologa_id
    if ($perfil === 'psicologa' && $psi_id) {
        $psicologa_id = (int)$psi_id;
    } elseif (!empty($b['psicologa_id'])) {
        $psicologa_id = (int)$b['psicologa_id'];
    } else {
        // Fallback: usa o profissional vinculado ao paciente
        $stmtPsi = $pdo->prepare('SELECT psicologa_id FROM pacientes WHERE id = ? AND clinica_id = ?');
        $stmtPsi->execute([(int)$b['paciente_id'], $clinica_id]);
        $pacRow = $stmtPsi->fetch();
        if (!empty($pacRow['psicologa_id'])) {
            $psicologa_id = (int)$pacRow['psicologa_id'];
        } else {
            json_error('Nenhum profissional vinculado ao paciente. Selecione um profissional.', 400);
        }
    }

    $paciente_id = (int)$b['paciente_id'];
    $sessao_id   = !empty($b['sessao_id']) ? (int)$b['sessao_id'] : null;

    // Verifica paciente pertence à clínica
    $stmtP = $pdo->prepare('SELECT id FROM pacientes WHERE id = ? AND clinica_id = ?');
    $stmtP->execute([$paciente_id, $clinica_id]);
    if (!$stmtP->fetch()) json_error('Paciente não encontrado.', 404);

    $pdo->prepare(
        'INSERT INTO prontuarios (clinica_id, paciente_id, psicologa_id, sessao_id, texto)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([$clinica_id, $paciente_id, $psicologa_id, $sessao_id, trim($b['texto'])]);

    $id   = (int)$pdo->lastInsertId();
    $novo = $pdo->query("SELECT pr.*, ps.nome_exibicao AS psicologa_nome
                         FROM prontuarios pr JOIN psicologas ps ON ps.id = pr.psicologa_id
                         WHERE pr.id = $id")->fetch();

    auditar((string)$payload['sub'], 'criar', 'prontuarios', $id, null, ['paciente_id' => $paciente_id], $clinica_id);
    json_ok($novo, 201);
}

json_error('Método não permitido.', 405);
