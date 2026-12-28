<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/setup.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

fin_ensure_schema($pdo);

// ── GET — lista contas a pagar ────────────────────────────────────────────────
if ($method === 'GET') {
    $di       = $_GET['data_inicio'] ?? date('Y-m-01');
    $df       = $_GET['data_fim']    ?? date('Y-m-t');
    $status   = $_GET['status']      ?? '';
    $categ    = $_GET['categoria']   ?? '';

    $where  = ['clinica_id = ?', 'vencimento BETWEEN ? AND ?'];
    $params = [$clinica_id, $di, $df];

    if ($status)  { $where[] = 'status = ?';    $params[] = $status; }
    if ($categ)   { $where[] = 'categoria = ?'; $params[] = $categ; }

    $stmt = $pdo->prepare(
        'SELECT * FROM contas_pagar WHERE ' . implode(' AND ', $where) . ' ORDER BY vencimento ASC'
    );
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

// ── POST — criar conta a pagar ────────────────────────────────────────────────
if ($method === 'POST') {
    auth_role(['admin', 'financeiro']);
    $b     = body();
    $erros = [];
    if (empty($b['descricao']))  $erros['descricao']  = 'Obrigatório';
    if (empty($b['valor']))      $erros['valor']       = 'Obrigatório';
    if (empty($b['vencimento'])) $erros['vencimento']  = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $stmt = $pdo->prepare(
        'INSERT INTO contas_pagar
           (clinica_id, descricao, categoria, fornecedor, valor, vencimento,
            forma_pagamento, observacoes, usuario_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $clinica_id,
        trim($b['descricao']),
        $b['categoria']       ?? null,
        $b['fornecedor']      ?? null,
        (float)$b['valor'],
        $b['vencimento'],
        $b['forma_pagamento'] ?? null,
        $b['observacoes']     ?? null,
        (int)$payload['sub'],
    ]);
    $id   = (int)$pdo->lastInsertId();
    $novo = $pdo->query("SELECT * FROM contas_pagar WHERE id = {$id}")->fetch();
    auditar((string)$payload['sub'], 'criar', 'contas_pagar', $id, null, $novo, $clinica_id);
    json_ok($novo, 201);
}

// ── PUT — atualizar ou registrar baixa ───────────────────────────────────────
if ($method === 'PUT') {
    auth_role(['admin', 'financeiro']);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_error('ID inválido.', 400);

    $stmt = $pdo->prepare('SELECT * FROM contas_pagar WHERE id = ? AND clinica_id = ?');
    $stmt->execute([$id, $clinica_id]);
    $antes = $stmt->fetch();
    if (!$antes) json_error('Conta não encontrada.', 404);

    $b = body();

    // Ação de baixa
    if (!empty($b['acao']) && $b['acao'] === 'baixa') {
        $pago_em = $b['pago_em'] ?? date('Y-m-d');
        $forma   = $b['forma_pagamento'] ?? ($antes['forma_pagamento'] ?? 'outro');
        $pdo->prepare(
            "UPDATE contas_pagar SET status = 'paga', pago_em = ?, forma_pagamento = ? WHERE id = ?"
        )->execute([$pago_em, $forma, $id]);
        $depois = $pdo->query("SELECT * FROM contas_pagar WHERE id = {$id}")->fetch();
        auditar((string)$payload['sub'], 'baixa_pagamento', 'contas_pagar', $id, $antes, $depois, $clinica_id);
        json_ok($depois);
    }

    // Edição de campos
    $campos  = [];
    $params  = [];
    $editaveis = ['descricao','categoria','fornecedor','valor','vencimento','forma_pagamento','observacoes','status'];
    foreach ($editaveis as $c) {
        if (array_key_exists($c, $b)) {
            $campos[] = "$c = ?";
            $params[] = $c === 'valor' ? (float)$b[$c] : ($b[$c] === '' ? null : $b[$c]);
        }
    }
    if (!$campos) json_error('Nenhum campo para atualizar.', 422);
    $params[] = $id;
    $pdo->prepare('UPDATE contas_pagar SET ' . implode(', ', $campos) . ' WHERE id = ?')
        ->execute($params);
    $depois = $pdo->query("SELECT * FROM contas_pagar WHERE id = {$id}")->fetch();
    auditar((string)$payload['sub'], 'atualizar', 'contas_pagar', $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

// ── DELETE — cancelar conta ───────────────────────────────────────────────────
if ($method === 'DELETE') {
    auth_role(['admin', 'financeiro']);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_error('ID inválido.', 400);
    $stmt = $pdo->prepare('SELECT * FROM contas_pagar WHERE id = ? AND clinica_id = ?');
    $stmt->execute([$id, $clinica_id]);
    $antes = $stmt->fetch();
    if (!$antes) json_error('Conta não encontrada.', 404);

    $pdo->prepare("UPDATE contas_pagar SET status = 'cancelada' WHERE id = ?")
        ->execute([$id]);
    auditar((string)$payload['sub'], 'cancelar', 'contas_pagar', $id, $antes, null, $clinica_id);
    json_ok(['cancelada' => true]);
}

json_error('Método não permitido.', 405);
