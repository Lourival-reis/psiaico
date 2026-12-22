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

// v2: tabela convenios → condicoes_acesso
$stmt = $pdo->prepare('SELECT * FROM condicoes_acesso WHERE id = ? AND clinica_id = ?');
$stmt->execute([$id, $clinica_id]);
$conv = $stmt->fetch();
if (!$conv) json_error('Convênio não encontrado.', 404);
$conv['apelidos'] = $conv['apelidos'] ? json_decode($conv['apelidos'], true) : [];

if ($method === 'GET') {
    // v2: convenio_valores → ofertas (valores definidos por oferta, não por convenio diretamente)
    $stmtV = $pdo->prepare(
        'SELECT of2.id, sv.nome AS tipo_nome, of2.valor_paciente, of2.valor_terceiro AS valor_convenio,
                of2.percentual_repasse
         FROM ofertas of2
         JOIN servicos sv ON sv.id = of2.servico_id
         WHERE of2.condicao_id = ? AND of2.clinica_id = ? AND of2.ativo = 1'
    );
    $stmtV->execute([$id, $clinica_id]);
    $conv['convenio_valores'] = $stmtV->fetchAll();

    // v2: psicologa_convenios → psicologa_condicoes
    $stmtP = $pdo->prepare(
        'SELECT p.id, p.nome_exibicao, p.crp
         FROM psicologa_condicoes pc
         JOIN psicologas p ON p.id = pc.psicologa_id
         WHERE pc.condicao_id = ?'
    );
    $stmtP->execute([$id]);
    $conv['psicologa_convenios'] = $stmtP->fetchAll();

    json_ok($conv);
}

if ($method === 'PUT') {
    auth_role('admin');
    $b     = body();
    $antes = $conv;

    $campos = [];
    $params = [];
    // v2: categoria → tipo; campos com nomes compatíveis mantidos
    $permitidos = [
        'nome', 'codigo_link', 'tipo', 'forma_cobranca', 'exige_autorizacao', 'exige_elegibilidade',
        'limite_sessoes_periodo', 'periodo_limite', 'prazo_pagamento_dias',
        'instrucoes_agente', 'encaminhamento', 'ativo', 'apresentacao'
    ];
    // Aceita 'categoria' do frontend como alias de 'tipo'
    if (array_key_exists('categoria', $b) && !array_key_exists('tipo', $b)) {
        $b['tipo'] = $b['categoria'];
    }
    $bools = ['exige_autorizacao', 'exige_elegibilidade', 'ativo'];
    foreach ($permitidos as $c) {
        if (array_key_exists($c, $b)) {
            $campos[] = "$c = ?";
            $params[] = in_array($c, $bools) ? (int)(bool)$b[$c] : $b[$c];
        }
    }
    if (array_key_exists('apelidos', $b)) {
        $campos[] = 'apelidos = ?';
        $params[] = is_array($b['apelidos'])
            ? json_encode($b['apelidos'], JSON_UNESCAPED_UNICODE)
            : null;
    }

    if ($campos) {
        $params[] = $id;
        $params[] = $clinica_id;
        $pdo->prepare('UPDATE condicoes_acesso SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
            ->execute($params);
    }

    // v2: valores definidos nas ofertas, não em convenio_valores
    // Mantém suporte legado ao campo 'valores' para não quebrar o frontend
    if (isset($b['valores']) && is_array($b['valores'])) {
        // Atualiza valor_paciente e valor_terceiro nas ofertas desta condição
        foreach ($b['valores'] as $v) {
            if (empty($v['tipo_id'])) continue;
            // Busca oferta pela condição + serviço correspondente ao tipo antigo
            $pdo->prepare(
                'UPDATE ofertas SET valor_paciente = ?, valor_terceiro = ?
                 WHERE condicao_id = ? AND clinica_id = ? AND servico_id = ?'
            )->execute([
                (float)($v['valor_paciente'] ?? 0),
                (float)($v['valor_convenio'] ?? 0),
                $id,
                $clinica_id,
                (int)$v['tipo_id'],
            ]);
        }
    }

    $depois = $pdo->query("SELECT * FROM condicoes_acesso WHERE id = $id")->fetch();
    $depois['apelidos'] = $depois['apelidos'] ? json_decode($depois['apelidos'], true) : [];
    auditar((string)$payload['sub'], 'atualizar', 'condicoes_acesso', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare('UPDATE condicoes_acesso SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'condicoes_acesso', $id, $conv, null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
