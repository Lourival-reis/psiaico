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

$v2       = fin_is_v2($pdo);
$pac_nome = fin_pac_nome_col($pdo);

// ── GET — lista de sessões a receber ─────────────────────────────────────────
if ($method === 'GET') {
    $di         = $_GET['data_inicio'] ?? date('Y-m-01');
    $df         = $_GET['data_fim']    ?? date('Y-m-t');
    $psi_id     = !empty($_GET['psicologa_id']) ? (int)$_GET['psicologa_id'] : null;
    $status_pag = $_GET['status_pag'] ?? ''; // 'paga' | 'pendente' | ''

    $where        = ["DATE(s.inicio) BETWEEN ? AND ?", "s.status = 'realizada'"];
    $where_params = [$clinica_id, $di, $df]; // WHERE: s.clinica_id, di, df

    if ($psi_id) {
        $where[]        = 's.psicologa_id = ?';
        $where_params[] = $psi_id;
    }

    // Query v2 (com contratos/ofertas/servicos)
    if ($v2) {
        $sql = "
            SELECT s.id, s.inicio, s.fim, s.status,
                   s.valor_paciente, s.valor_terceiro,
                   p.{$pac_nome} AS paciente_nome,
                   ps.nome_exibicao AS psicologa_nome,
                   sv.nome AS servico_nome,
                   cb.id AS cobranca_id,
                   cb.status AS status_cobranca,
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
            ORDER BY s.inicio DESC
        ";
        // JOINs: p.clinica_id, ps.clinica_id, cb.clinica_id; then WHERE params
        $params = array_merge([$clinica_id, $clinica_id, $clinica_id], $where_params);
    } else {
        // v1 fallback: sem contratos
        $sql = "
            SELECT s.id, s.inicio, s.fim, s.status,
                   s.valor_paciente, s.valor_terceiro,
                   p.{$pac_nome} AS paciente_nome,
                   ps.nome_exibicao AS psicologa_nome,
                   ta.nome AS servico_nome,
                   NULL AS cobranca_id,
                   NULL AS status_cobranca,
                   NULL AS pago_em,
                   NULL AS forma_pag_cobranca,
                   NULL AS metodo
            FROM sessoes s
            JOIN pacientes  p  ON p.id  = s.paciente_id  AND p.clinica_id  = ?
            JOIN psicologas ps ON ps.id = s.psicologa_id AND ps.clinica_id = ?
            LEFT JOIN tipos_atendimento ta ON ta.id = s.tipo_id
            WHERE s.clinica_id = ?
              AND " . implode(' AND ', $where) . "
            ORDER BY s.inicio DESC
        ";
        // JOINs: p.clinica_id, ps.clinica_id; then WHERE params
        $params = array_merge([$clinica_id, $clinica_id], $where_params);
    }

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('[fin receber] ' . $e->getMessage());
        json_error('Erro ao consultar recebimentos.', 500);
    }

    // Normaliza status de pagamento
    foreach ($rows as &$r) {
        if ($r['status_cobranca'] === 'paga') {
            $r['status_pag'] = 'paga';
        } else {
            $r['status_pag'] = 'pendente';
        }
        $r['valor_total'] = (float)$r['valor_paciente'] + (float)$r['valor_terceiro'];
    }
    unset($r);

    // Filtro por status_pag após query
    if ($status_pag === 'paga') {
        $rows = array_values(array_filter($rows, fn($r) => $r['status_pag'] === 'paga'));
    } elseif ($status_pag === 'pendente') {
        $rows = array_values(array_filter($rows, fn($r) => $r['status_pag'] === 'pendente'));
    }

    json_ok($rows);
}

// ── POST — registrar baixa (pagamento recebido) ───────────────────────────────
if ($method === 'POST') {
    auth_role(['admin', 'financeiro']);
    $b         = body();
    $sessao_id = (int)($b['sessao_id'] ?? 0);
    if (!$sessao_id) json_error('sessao_id obrigatório.', 422);

    // Busca sessão
    $ses = $pdo->prepare(
        'SELECT s.*, p.' . fin_pac_nome_col($pdo) . ' AS paciente_nome
         FROM sessoes s
         JOIN pacientes p ON p.id = s.paciente_id
         WHERE s.id = ? AND s.clinica_id = ?'
    );
    $ses->execute([$sessao_id, $clinica_id]);
    $sessao = $ses->fetch();
    if (!$sessao) json_error('Sessão não encontrada.', 404);

    $pago_em    = $b['pago_em']    ?? date('Y-m-d');
    $forma      = $b['forma_pagamento'] ?? 'outro';
    $obs        = $b['observacoes'] ?? null;
    $val_pago   = isset($b['valor_pago'])
                    ? (float)$b['valor_pago']
                    : ((float)$sessao['valor_paciente'] + (float)$sessao['valor_terceiro']);

    if ($v2) {
        // Upsert em cobrancas
        try {
            $existing = $pdo->prepare(
                'SELECT id FROM cobrancas WHERE sessao_id = ? AND clinica_id = ?'
            );
            $existing->execute([$sessao_id, $clinica_id]);
            $cob_id = $existing->fetchColumn();

            if ($cob_id) {
                $pdo->prepare(
                    "UPDATE cobrancas SET status = 'paga', pago_em = ?, metodo = ?, forma_pagamento = ?, validacao = 'manual'
                     WHERE id = ?"
                )->execute([$pago_em, $forma, $forma, $cob_id]);
            } else {
                $pdo->prepare(
                    "INSERT INTO cobrancas
                       (clinica_id, sessao_id, pagador, valor, vencimento, status, metodo, forma_pagamento, pago_em, validacao)
                     VALUES (?, ?, 'paciente', ?, ?, 'paga', ?, ?, ?, 'manual')"
                )->execute([
                    $clinica_id, $sessao_id, $val_pago,
                    $sessao['inicio'] ? substr($sessao['inicio'], 0, 10) : date('Y-m-d'),
                    $forma, $forma, $pago_em,
                ]);
            }
        } catch (Throwable $e) {
            error_log('[fin baixa cobrancas] ' . $e->getMessage());
            json_error('Erro ao registrar baixa.', 500);
        }
    }

    auditar((string)$payload['sub'], 'baixa_recebimento', 'sessoes', $sessao_id,
        null, ['pago_em' => $pago_em, 'forma' => $forma, 'valor' => $val_pago],
        $clinica_id);

    json_ok(['baixa' => true, 'pago_em' => $pago_em, 'valor' => $val_pago]);
}

json_error('Método não permitido.', 405);
