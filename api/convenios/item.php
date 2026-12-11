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

$stmt = $pdo->prepare('SELECT * FROM convenios WHERE id = ? AND clinica_id = ?');
$stmt->execute([$id, $clinica_id]);
$conv = $stmt->fetch();
if (!$conv) json_error('Convênio não encontrado.', 404);
$conv['apelidos'] = $conv['apelidos'] ? json_decode($conv['apelidos'], true) : [];

if ($method === 'GET') {
    // Include valores and psicologas
    $stmtV = $pdo->prepare(
        'SELECT cv.*, ta.nome AS tipo_nome
         FROM convenio_valores cv
         JOIN tipos_atendimento ta ON ta.id = cv.tipo_id
         WHERE cv.convenio_id = ?'
    );
    $stmtV->execute([$id]);
    $conv['convenio_valores'] = $stmtV->fetchAll();

    $stmtP = $pdo->prepare(
        'SELECT p.id, p.nome_exibicao, p.crp
         FROM psicologa_convenios pc
         JOIN psicologas p ON p.id = pc.psicologa_id
         WHERE pc.convenio_id = ?'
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
    $permitidos = [
        'nome', 'codigo_link', 'categoria', 'forma_cobranca', 'exige_autorizacao',
        'limite_sessoes_periodo', 'periodo_limite', 'prazo_pagamento_dias',
        'instrucoes_agente', 'encaminhamento', 'ativo'
    ];
    $bools = ['exige_autorizacao', 'ativo'];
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
        $pdo->prepare('UPDATE convenios SET ' . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
            ->execute($params);
    }

    // Replace convenio_valores if provided
    if (isset($b['valores']) && is_array($b['valores'])) {
        $pdo->prepare('DELETE FROM convenio_valores WHERE convenio_id = ?')->execute([$id]);
        $stmtIns = $pdo->prepare(
            'INSERT INTO convenio_valores
                (convenio_id, tipo_id, valor_paciente, valor_convenio, percentual_repasse_psicologa)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($b['valores'] as $v) {
            if (empty($v['tipo_id'])) continue;
            $stmtIns->execute([
                $id,
                (int)$v['tipo_id'],
                (float)($v['valor_paciente'] ?? 0),
                (float)($v['valor_convenio'] ?? 0),
                isset($v['percentual_repasse_psicologa']) ? (float)$v['percentual_repasse_psicologa'] : null,
            ]);
        }
    }

    $depois = $pdo->query("SELECT * FROM convenios WHERE id = $id")->fetch();
    $depois['apelidos'] = $depois['apelidos'] ? json_decode($depois['apelidos'], true) : [];
    auditar((string)$payload['sub'], 'atualizar', 'convenios', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare('UPDATE convenios SET ativo = 0 WHERE id = ? AND clinica_id = ?')->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', 'convenios', $id, $conv, null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
