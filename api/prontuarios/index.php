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

    // v2: prontuarios é tabela-header; entradas clínicas ficam em evolucoes
    // Retorna evoluções com referência ao prontuário para compatibilidade com frontend
    $sql    = 'SELECT ev.id, ev.texto_crypt AS texto, ev.sessao_id, ev.criado_em, ev.atualizado_em,
                      ps.nome_exibicao AS psicologa_nome,
                      pr.id AS prontuario_id
               FROM evolucoes ev
               JOIN prontuarios pr ON pr.id = ev.prontuario_id
               JOIN psicologas  ps ON ps.id = ev.psicologa_id
               WHERE pr.clinica_id = ? AND pr.paciente_id = ?';
    $params = [$clinica_id, $paciente_id];

    // Psicóloga só vê seus próprios registros
    if ($perfil === 'psicologa' && $psi_id) {
        $sql   .= ' AND ev.psicologa_id = ?';
        $params[] = (int)$psi_id;
    }

    $sql .= ' ORDER BY ev.criado_em DESC';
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
        // Fallback: usa o profissional vinculado ao paciente (v2: psicologa_referencia_id)
        $stmtPsi = $pdo->prepare('SELECT psicologa_referencia_id FROM pacientes WHERE id = ? AND clinica_id = ?');
        $stmtPsi->execute([(int)$b['paciente_id'], $clinica_id]);
        $pacRow = $stmtPsi->fetch();
        if (!empty($pacRow['psicologa_referencia_id'])) {
            $psicologa_id = (int)$pacRow['psicologa_referencia_id'];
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

    // v2: garante que existe um prontuário-header para este par paciente+psicóloga
    $stmtPr = $pdo->prepare(
        'SELECT id FROM prontuarios WHERE clinica_id = ? AND paciente_id = ? AND psicologa_id = ? AND status = ?'
    );
    $stmtPr->execute([$clinica_id, $paciente_id, $psicologa_id, 'ativo']);
    $prontuario_row = $stmtPr->fetch();

    if ($prontuario_row) {
        $prontuario_id = (int)$prontuario_row['id'];
    } else {
        $pdo->prepare(
            'INSERT INTO prontuarios (clinica_id, paciente_id, psicologa_id, status)
             VALUES (?, ?, ?, ?)'
        )->execute([$clinica_id, $paciente_id, $psicologa_id, 'ativo']);
        $prontuario_id = (int)$pdo->lastInsertId();
    }

    // v2: conteúdo vai em evolucoes (texto_crypt armazena texto plain por enquanto)
    $pdo->prepare(
        'INSERT INTO evolucoes (prontuario_id, psicologa_id, sessao_id, texto_crypt)
         VALUES (?, ?, ?, ?)'
    )->execute([$prontuario_id, $psicologa_id, $sessao_id, trim($b['texto'])]);

    $id   = (int)$pdo->lastInsertId();
    $novo = $pdo->query("SELECT ev.*, ev.texto_crypt AS texto, ps.nome_exibicao AS psicologa_nome
                         FROM evolucoes ev JOIN psicologas ps ON ps.id = ev.psicologa_id
                         WHERE ev.id = $id")->fetch();

    auditar((string)$payload['sub'], 'criar', 'evolucoes', $id, null, ['paciente_id' => $paciente_id], $clinica_id);
    json_ok($novo, 201);
}

json_error('Método não permitido.', 405);
