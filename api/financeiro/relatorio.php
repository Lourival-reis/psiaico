<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/setup.php';

$payload    = auth_required();
$pdo        = db();
$clinica_id = clinica_id($payload);

fin_ensure_schema($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error('Método não permitido.', 405);

$di = $_GET['data_inicio'] ?? date('Y-m-01');
$df = $_GET['data_fim']    ?? date('Y-m-t');
$v2 = fin_is_v2($pdo);

// ── 1. Recebimentos do período ────────────────────────────────────────────────
$recebido   = 0.0;
$a_receber  = 0.0;
$por_metodo = [];
$recebimentos_detalhe = [];

if ($v2) {
    // Via cobrancas
    try {
        $stmt = $pdo->prepare(
            "SELECT status,
                    COALESCE(metodo, forma_pagamento, 'outro') AS metodo,
                    SUM(valor) AS total
             FROM cobrancas
             WHERE clinica_id = ?
               AND (pago_em BETWEEN ? AND ? OR (status = 'aberta' AND vencimento BETWEEN ? AND ?))
             GROUP BY status, metodo"
        );
        $stmt->execute([$clinica_id, $di, $df, $di, $df]);
        foreach ($stmt->fetchAll() as $r) {
            if ($r['status'] === 'paga') {
                $recebido += (float)$r['total'];
                $met = $r['metodo'] ?: 'outro';
                $por_metodo[$met] = ($por_metodo[$met] ?? 0) + (float)$r['total'];
            } else {
                $a_receber += (float)$r['total'];
            }
        }
    } catch (Throwable $e) {
        error_log('[fin relatorio recebimentos v2] ' . $e->getMessage());
    }

    // Detalhe por profissional/mês
    try {
        $pac_col = fin_pac_nome_col($pdo);
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(s.inicio, '%Y-%m') AS mes,
                    ps.nome_exibicao AS psicologa,
                    COUNT(s.id) AS qtd_sessoes,
                    SUM(s.valor_paciente) AS valor_paciente,
                    SUM(s.valor_terceiro) AS valor_terceiro
             FROM sessoes s
             JOIN psicologas ps ON ps.id = s.psicologa_id
             WHERE s.clinica_id = ?
               AND s.status = 'realizada'
               AND DATE(s.inicio) BETWEEN ? AND ?
             GROUP BY mes, ps.id
             ORDER BY mes, ps.nome_exibicao"
        );
        $stmt->execute([$clinica_id, $di, $df]);
        $recebimentos_detalhe = $stmt->fetchAll();
    } catch (Throwable $e) {}
} else {
    // v1: via sessoes direto
    try {
        $stmt = $pdo->prepare(
            "SELECT SUM(valor_paciente + valor_terceiro) AS total
             FROM sessoes
             WHERE clinica_id = ? AND status = 'realizada'
               AND DATE(inicio) BETWEEN ? AND ?"
        );
        $stmt->execute([$clinica_id, $di, $df]);
        $recebido = (float)($stmt->fetchColumn() ?? 0);
        $a_receber = 0; // sem cobrancas no v1
    } catch (Throwable $e) {}
}

// ── 2. Pagamentos (contas_pagar) ──────────────────────────────────────────────
$pago      = 0.0;
$a_pagar   = 0.0;
$por_categ = [];
$pagamentos_detalhe = [];

try {
    $stmt = $pdo->prepare(
        "SELECT status, categoria,
                SUM(valor) AS total
         FROM contas_pagar
         WHERE clinica_id = ? AND vencimento BETWEEN ? AND ?
         GROUP BY status, categoria"
    );
    $stmt->execute([$clinica_id, $di, $df]);
    foreach ($stmt->fetchAll() as $r) {
        if ($r['status'] === 'paga') {
            $pago += (float)$r['total'];
        } elseif (in_array($r['status'], ['aberta','vencida'])) {
            $a_pagar += (float)$r['total'];
        }
        $cat = $r['categoria'] ?: 'Outros';
        $por_categ[$cat] = ($por_categ[$cat] ?? 0) + (float)$r['total'];
    }

    $stmt2 = $pdo->prepare(
        "SELECT DATE_FORMAT(vencimento, '%Y-%m') AS mes,
                SUM(CASE WHEN status = 'paga' THEN valor ELSE 0 END) AS pago,
                SUM(CASE WHEN status IN ('aberta','vencida') THEN valor ELSE 0 END) AS previsto
         FROM contas_pagar
         WHERE clinica_id = ? AND vencimento BETWEEN ? AND ?
         GROUP BY mes ORDER BY mes"
    );
    $stmt2->execute([$clinica_id, $di, $df]);
    $pagamentos_detalhe = $stmt2->fetchAll();
} catch (Throwable $e) {
    error_log('[fin relatorio pagar] ' . $e->getMessage());
}

// ── 3. Fluxo de caixa por mês ─────────────────────────────────────────────────
$fluxo = [];

// Meses do período
$dt = new DateTime($di);
$dt_fim = new DateTime($df);
while ($dt <= $dt_fim) {
    $mes = $dt->format('Y-m');
    $fluxo[$mes] = ['mes' => $mes, 'entradas' => 0.0, 'saidas' => 0.0, 'saldo' => 0.0];
    $dt->modify('+1 month');
}

// Preenche entradas
if ($v2) {
    try {
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(pago_em, '%Y-%m') AS mes, SUM(valor) AS total
             FROM cobrancas
             WHERE clinica_id = ? AND status = 'paga' AND pago_em BETWEEN ? AND ?
             GROUP BY mes"
        );
        $stmt->execute([$clinica_id, $di, $df]);
        foreach ($stmt->fetchAll() as $r) {
            if (isset($fluxo[$r['mes']])) $fluxo[$r['mes']]['entradas'] += (float)$r['total'];
        }
    } catch (Throwable $e) {}
} else {
    try {
        $stmt = $pdo->prepare(
            "SELECT DATE_FORMAT(inicio, '%Y-%m') AS mes,
                    SUM(valor_paciente + valor_terceiro) AS total
             FROM sessoes
             WHERE clinica_id = ? AND status = 'realizada' AND DATE(inicio) BETWEEN ? AND ?
             GROUP BY mes"
        );
        $stmt->execute([$clinica_id, $di, $df]);
        foreach ($stmt->fetchAll() as $r) {
            if (isset($fluxo[$r['mes']])) $fluxo[$r['mes']]['entradas'] += (float)$r['total'];
        }
    } catch (Throwable $e) {}
}

// Preenche saídas
try {
    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(pago_em, '%Y-%m') AS mes, SUM(valor) AS total
         FROM contas_pagar
         WHERE clinica_id = ? AND status = 'paga' AND pago_em BETWEEN ? AND ?
         GROUP BY mes"
    );
    $stmt->execute([$clinica_id, $di, $df]);
    foreach ($stmt->fetchAll() as $r) {
        if (isset($fluxo[$r['mes']])) $fluxo[$r['mes']]['saidas'] += (float)$r['total'];
    }
} catch (Throwable $e) {}

foreach ($fluxo as &$f) {
    $f['saldo'] = $f['entradas'] - $f['saidas'];
}
unset($f);

// ── Resposta ──────────────────────────────────────────────────────────────────
json_ok([
    'resumo' => [
        'recebido'  => round($recebido,  2),
        'a_receber' => round($a_receber, 2),
        'pago'      => round($pago,      2),
        'a_pagar'   => round($a_pagar,   2),
        'saldo'     => round($recebido - $pago, 2),
    ],
    'por_metodo'            => $por_metodo,
    'por_categoria_despesa' => $por_categ,
    'recebimentos_detalhe'  => $recebimentos_detalhe,
    'pagamentos_detalhe'    => $pagamentos_detalhe,
    'fluxo_caixa'           => array_values($fluxo),
]);
