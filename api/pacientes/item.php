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
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$perfil     = $payload['perfil'];
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

$stmt = $pdo->prepare(
    'SELECT p.*,
            (SELECT ca.nome FROM paciente_condicoes pc2
             JOIN condicoes_acesso ca ON ca.id = pc2.condicao_id
             WHERE pc2.paciente_id = p.id AND pc2.principal = 1 AND pc2.ativo = 1 LIMIT 1) AS convenio_nome,
            (SELECT pc3.condicao_id FROM paciente_condicoes pc3
             WHERE pc3.paciente_id = p.id AND pc3.principal = 1 AND pc3.ativo = 1 LIMIT 1) AS convenio_id
     FROM pacientes p
     WHERE p.id = ? AND p.clinica_id = ?'
);
$stmt->execute([$id, $clinica_id]);
$pac = $stmt->fetch();
if (!$pac) json_error('Paciente não encontrado.', 404);

if ($method === 'GET') {
    $result = paciente_para_painel($pac, $perfil);

    // Condições de acesso do paciente (substitui paciente_convenios)
    $stmtC = $pdo->prepare(
        'SELECT pc.*, ca.nome AS convenio_nome
         FROM paciente_condicoes pc
         JOIN condicoes_acesso ca ON ca.id = pc.condicao_id
         WHERE pc.paciente_id = ?'
    );
    $stmtC->execute([$id]);
    $result['paciente_convenios'] = $stmtC->fetchAll();

    json_ok($result);
}

if ($method === 'PUT') {
    $b     = body();
    $antes = paciente_para_painel($pac, 'admin');

    $campos = [];
    $params = [];

    // Campos sensíveis só para admin/financeiro
    $pode_editar_registro = in_array($perfil, ['admin', 'financeiro'], true);

    // Mapeamento frontend → banco v2
    // telefone_whatsapp  → telefone_e164
    // cod_pais           → removido (embutido em telefone_e164)
    // psicologa_id       → psicologa_referencia_id
    // convenio_id        → removido (gerenciado via paciente_condicoes)
    // elegivel_social    → removido
    // responsavel_telefone → responsavel_telefone_e164
    // genero_pronomes    → pronomes (campo pronomes)
    $permitidos_todos = [
        'nome_social', 'apelido', 'telefone_whatsapp', 'email',
        'data_nascimento', 'pronomes', 'psicologa_id',
        'responsavel_nome', 'responsavel_telefone',
        'ativo', 'cidade', 'uf', 'pais'
    ];
    $permitidos_admin = ['nome_registro', 'cpf'];

    // Campos ignorados por remoção no v2 (aceitos do frontend para não quebrar, mas descartados)
    $ignorados = ['cod_pais', 'convenio_id', 'elegivel_social', 'genero_pronomes'];

    foreach ($permitidos_todos as $c) {
        if (array_key_exists($c, $b)) {
            // Mapeia campo frontend para coluna v2
            if ($c === 'telefone_whatsapp') {
                $digits = preg_replace('/\D/', '', $b[$c] ?? '');
                if ($digits === '') continue; // NOT NULL — não atualiza se vazio
                if (strpos($digits, '55') !== 0) $digits = '55' . $digits;
                $campos[] = 'telefone_e164 = ?';
                $params[] = $digits;
            } elseif ($c === 'psicologa_id') {
                $campos[] = 'psicologa_referencia_id = ?';
                $params[] = !empty($b[$c]) ? (int)$b[$c] : null;
            } elseif ($c === 'responsavel_telefone') {
                $campos[] = 'responsavel_telefone_e164 = ?';
                $params[] = $b[$c] === '' ? null : preg_replace('/\D/', '', $b[$c]);
            } elseif ($c === 'ativo') {
                $campos[] = 'ativo = ?';
                $params[] = (int)(bool)$b[$c];
            } else {
                $campos[] = "$c = ?";
                $params[] = $b[$c] === '' ? null : $b[$c];
            }
        }
    }
    if ($pode_editar_registro) {
        foreach ($permitidos_admin as $c) {
            if (array_key_exists($c, $b)) {
                // cpf → cpf_crypt no v2
                $col = ($c === 'cpf') ? 'cpf_crypt' : $c;
                $campos[] = "$col = ?";
                $params[] = $b[$c] === '' ? null : $b[$c];
            }
        }
    }

    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    $params[] = $id;
    $params[] = $clinica_id;

    try {
        $pdo->prepare('UPDATE pacientes SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
            ->execute($params);
    } catch (PDOException $e) {
        json_error('Erro ao atualizar paciente: ' . $e->getMessage(), 500);
    }

    $depois_raw = $pdo->prepare(
        'SELECT p.*, pc.condicao_id AS convenio_id, ca.nome AS convenio_nome
         FROM pacientes p
         LEFT JOIN paciente_condicoes pc ON pc.paciente_id = p.id AND pc.principal = 1 AND pc.ativo = 1
         LEFT JOIN condicoes_acesso ca ON ca.id = pc.condicao_id
         WHERE p.id = ? AND p.clinica_id = ?'
    );
    $depois_raw->execute([$id, $clinica_id]);
    $depois_row = $depois_raw->fetch();
    $depois     = paciente_para_painel($depois_row, 'admin');
    auditar((string)$payload['sub'], 'atualizar', 'pacientes', $id, $antes, $depois, $clinica_id);
    json_ok(paciente_para_painel($depois_row, $perfil));
}

if ($method === 'DELETE') {
    auth_role('admin', 'recepcao');
    $pdo->prepare('UPDATE pacientes SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'pacientes', $id, paciente_para_painel($pac, 'admin'), null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
