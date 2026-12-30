<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/../../includes/nomes.php';
require_once __DIR__ . '/setup.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

fin_ensure_schema($pdo);

// ── GET — lista de sessões a receber ─────────────────────────────────────────
if ($method === 'GET') {
    $di         = $_GET['data_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
    $df         = $_GET['data_fim']    ?? date('Y-m-d', strtotime('+21 days'));
    $psi_id     = !empty($_GET['psicologa_id']) ? (int)$_GET['psicologa_id'] : null;
    $pac_id     = !empty($_GET['paciente_id'])  ? (int)$_GET['paciente_id']  : null;
    $status_pag = $_GET['status_pag'] ?? '';

    $where        = [
        // Recebidos: filtra pelo pago_em. Pendentes: mostra a partir da data de início (pela data da sessão)
        "(cb.pago_em BETWEEN ? AND ? OR (cb.pago_em IS NULL AND DATE(s.inicio) >= ?))",
        // Sessões ativas OU sessões canceladas/falta que tenham cobrança paga (registro financeiro preservado)
        "(s.status NOT IN ('cancelada_paciente','cancelada_paciente_tardio','cancelada_clinica','expirada','falta')
          OR cb.status = 'paga')"
    ];
    $where_params = [$clinica_id, $di, $df, $di];

    if ($psi_id) {
        $where[]        = 's.psicologa_id = ?';
        $where_params[] = $psi_id;
    }
    if ($pac_id) {
        $where[]        = 's.paciente_id = ?';
        $where_params[] = $pac_id;
    }

    $sql = "
        SELECT s.id, s.inicio, s.fim, s.status AS status_sessao,
               s.valor_paciente, s.valor_terceiro,
               p.nome_registro AS paciente_nome,
               ps.nome_exibicao AS psicologa_nome,
               sv.nome AS servico_nome,
               cb.id AS cobranca_id,
               cb.status AS status_cobranca,
               cb.valor AS valor_devido_cob,
               cb.valor_pago,
               cb.pago_em,
               cb.forma_pagamento AS forma_pag_cobranca,
               cb.metodo
        FROM sessoes s
        JOIN pacientes  p  ON p.id  = s.paciente_id  AND p.clinica_id  = ?
        JOIN psicologas ps ON ps.id = s.psicologa_id AND ps.clinica_id = ?
        LEFT JOIN contratos co  ON co.id = s.contrato_id
        LEFT JOIN ofertas   of2 ON of2.id = co.oferta_id
        LEFT JOIN servicos  sv  ON sv.id  = of2.servico_id
        LEFT JOIN cobrancas cb  ON cb.sessao_id = s.id AND cb.clinica_id = ?
        WHERE s.clinica_id = ?
          AND " . implode(' AND ', $where) . "
        ORDER BY COALESCE(cb.pago_em, DATE(s.inicio)) DESC
    ";
    $params = array_merge([$clinica_id, $clinica_id, $clinica_id], $where_params);

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('[fin receber] ' . $e->getMessage());
        json_error('Erro ao consultar recebimentos.', 500);
    }

    foreach ($rows as &$r) {
        $r['status_pag']  = $r['status_cobranca'] === 'paga' ? 'paga' : 'pendente';
        $vt = (float)$r['valor_paciente'] + (float)$r['valor_terceiro'];
        // valor_devido: usa o da cobrança se existir, senão usa o da sessão
        $r['valor_devido'] = $r['valor_devido_cob'] !== null ? (float)$r['valor_devido_cob'] : $vt;
        // valor_pago: usa o da cobrança se existir, senão equals valor_devido
        $r['valor_pago']   = $r['valor_pago'] !== null ? (float)$r['valor_pago'] : $r['valor_devido'];
        $r['valor_total']  = $vt;
    }
    unset($r);

    if ($status_pag === 'paga') {
        $rows = array_values(array_filter($rows, fn($r) => $r['status_pag'] === 'paga'));
    } elseif ($status_pag === 'pendente') {
        $rows = array_values(array_filter($rows, fn($r) => $r['status_pag'] === 'pendente'));
    }

    json_ok($rows);
}

// ── POST — registrar baixa (pagamento recebido) ───────────────────────────────
if ($method === 'POST') {
    auth_role('admin', 'financeiro');
    $b         = body();
    $sessao_id = (int)($b['sessao_id'] ?? 0);
    if (!$sessao_id) json_error('sessao_id obrigatório.', 422);

    $ses = $pdo->prepare(
        'SELECT s.*, p.nome_registro AS paciente_nome
         FROM sessoes s
         JOIN pacientes p ON p.id = s.paciente_id
         WHERE s.id = ? AND s.clinica_id = ?'
    );
    $ses->execute([$sessao_id, $clinica_id]);
    $sessao = $ses->fetch();
    if (!$sessao) json_error('Sessão não encontrada.', 404);

    $vt_sessao  = (float)$sessao['valor_paciente'] + (float)$sessao['valor_terceiro'];
    $pago_em    = $b['pago_em']          ?? date('Y-m-d');
    $forma      = $b['forma_pagamento']  ?? 'outro';
    $val_devido = isset($b['valor_devido']) ? (float)$b['valor_devido'] : $vt_sessao;
    $val_pago   = isset($b['valor_pago'])   ? (float)$b['valor_pago']   : $val_devido;

    try {
        $existing = $pdo->prepare('SELECT id FROM cobrancas WHERE sessao_id = ? AND clinica_id = ?');
        $existing->execute([$sessao_id, $clinica_id]);
        $cob_id = $existing->fetchColumn();

        if ($cob_id) {
            $pdo->prepare(
                "UPDATE cobrancas
                 SET status = 'paga', valor = ?, valor_pago = ?,
                     pago_em = ?, metodo = ?, forma_pagamento = ?, validacao = 'manual'
                 WHERE id = ?"
            )->execute([$val_devido, $val_pago, $pago_em, $forma, $forma, $cob_id]);
        } else {
            $pdo->prepare(
                "INSERT INTO cobrancas
                   (clinica_id, sessao_id, pagador, valor, valor_pago, vencimento,
                    status, metodo, forma_pagamento, pago_em, validacao)
                 VALUES (?, ?, 'paciente', ?, ?, ?, 'paga', ?, ?, ?, 'manual')"
            )->execute([
                $clinica_id, $sessao_id, $val_devido, $val_pago,
                $sessao['inicio'] ? substr($sessao['inicio'], 0, 10) : date('Y-m-d'),
                $forma, $forma, $pago_em,
            ]);
        }
    } catch (Throwable $e) {
        error_log('[fin baixa cobrancas] ' . $e->getMessage());
        json_error('Erro ao registrar baixa.', 500);
    }

    auditar((string)$payload['sub'], 'baixa_recebimento', 'sessoes', $sessao_id,
        null, ['pago_em' => $pago_em, 'forma' => $forma, 'valor_devido' => $val_devido, 'valor_pago' => $val_pago],
        $clinica_id);

    json_ok(['baixa' => true, 'pago_em' => $pago_em, 'valor_devido' => $val_devido, 'valor_pago' => $val_pago]);
}

// ── PUT — estornar pagamento ──────────────────────────────────────────────────
if ($method === 'PUT') {
    auth_role('admin', 'financeiro');
    $cob_id = (int)($_GET['id'] ?? 0);
    if (!$cob_id) json_error('id da cobrança obrigatório.', 422);

    $stmt = $pdo->prepare('SELECT id, sessao_id FROM cobrancas WHERE id = ? AND clinica_id = ?');
    $stmt->execute([$cob_id, $clinica_id]);
    $cob = $stmt->fetch();
    if (!$cob) json_error('Cobrança não encontrada.', 404);

    try {
        $pdo->prepare(
            "UPDATE cobrancas
             SET status = 'aberta', pago_em = NULL, metodo = NULL,
                 forma_pagamento = NULL, valor_pago = NULL, validacao = NULL
             WHERE id = ?"
        )->execute([$cob_id]);
    } catch (Throwable $e) {
        error_log('[fin estorno] ' . $e->getMessage());
        json_error('Erro ao estornar pagamento.', 500);
    }

    auditar((string)$payload['sub'], 'estorno_recebimento', 'cobrancas', $cob_id,
        null, ['cobranca_id' => $cob_id], $clinica_id);

    json_ok(['estornado' => true]);
}

json_error('Método não permitido.', 405);
