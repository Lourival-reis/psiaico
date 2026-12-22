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
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$clinica_id = clinica_id($payload);
$perfil     = $payload['perfil'];
$psi_id     = $payload['psi_id'] ?? null;

if (!$id) json_error('ID inválido.', 400);

// v2: entradas de prontuário ficam em evolucoes; prontuarios é tabela-header
// O id recebido aqui é o id de evolucoes (compatibilidade com frontend)
$stmt = $pdo->prepare(
    'SELECT ev.*, ev.texto_crypt AS texto, ps.nome_exibicao AS psicologa_nome, pr.clinica_id
     FROM evolucoes ev
     JOIN prontuarios pr ON pr.id = ev.prontuario_id
     JOIN psicologas  ps ON ps.id = ev.psicologa_id
     WHERE ev.id = ? AND pr.clinica_id = ?'
);
$stmt->execute([$id, $clinica_id]);
$reg = $stmt->fetch();
if (!$reg) json_error('Registro não encontrado.', 404);

// Psicóloga só acessa seus próprios registros
if ($perfil === 'psicologa' && $psi_id && (int)$reg['psicologa_id'] !== (int)$psi_id) {
    json_error('Acesso negado.', 403);
}

if ($method === 'GET') {
    json_ok($reg);
}

if ($method === 'PUT') {
    $b = body();
    if (empty($b['texto'])) json_error('texto obrigatório.', 400);

    $pdo->prepare(
        'UPDATE evolucoes SET texto_crypt = ?, atualizado_em = NOW() WHERE id = ?'
    )->execute([trim($b['texto']), $id]);

    auditar((string)$payload['sub'], 'atualizar', 'evolucoes', $id, ['texto' => $reg['texto']], ['texto' => $b['texto']], $clinica_id);
    $atualizado = $pdo->query("SELECT ev.*, ev.texto_crypt AS texto, ps.nome_exibicao AS psicologa_nome
                               FROM evolucoes ev JOIN psicologas ps ON ps.id = ev.psicologa_id
                               WHERE ev.id = $id")->fetch();
    json_ok($atualizado);
}

if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare('DELETE FROM evolucoes WHERE id = ?')->execute([$id]);
    auditar((string)$payload['sub'], 'excluir', 'evolucoes', $id, $reg, null, $clinica_id);
    json_ok(['excluido' => true]);
}

json_error('Método não permitido.', 405);
