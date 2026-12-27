<?php
// Diagnóstico temporário — REMOVER após resolver o problema
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);
error_reporting(E_ALL);

$result = [];

try {
    require_once __DIR__ . '/../../includes/db.php';
    require_once __DIR__ . '/../../includes/auth.php';
    require_once __DIR__ . '/../../includes/response.php';
    $result['includes'] = 'ok';
} catch (Throwable $e) {
    echo json_encode(['includes_error' => $e->getMessage()]);
    exit;
}

try {
    $pdo = db();
    $result['pdo'] = 'ok';
} catch (Throwable $e) {
    echo json_encode(['pdo_error' => $e->getMessage()]);
    exit;
}

// Testa auth (apenas verifica se a função existe)
$result['auth_function'] = function_exists('auth_required') ? 'ok' : 'FALTANDO';

// Testa clinica_id sem payload real
try {
    $payload_fake = ['perfil' => 'admin', 'clinica_id' => 1];
    $cid = clinica_id($payload_fake);
    $result['clinica_id_func'] = 'ok (' . $cid . ')';
} catch (Throwable $e) {
    $result['clinica_id_func'] = 'ERRO: ' . $e->getMessage();
}

// Detecta coluna nome do paciente
$pac_nome_col = 'nome';
try {
    $rn = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pacientes' AND COLUMN_NAME='nome_registro'");
    if ((int)$rn->fetchColumn() > 0) $pac_nome_col = 'nome_registro';
} catch (Throwable $e) {}
$result['pac_nome_col'] = $pac_nome_col;

// Testa a query principal de leads com clinica_id=1 (apenas estrutura)
try {
    $sql = "
        SELECT
          wc.id, wc.telefone, wc.paciente_id,
          wc.crm_etapa_id, wc.ia_pausada,
          wc.ultima_msg_direcao, wc.ultima_msg_resumo,
          wc.atualizado_em, wc.criado_em,
          COALESCE(p.{$pac_nome_col}, wc.telefone) AS nome,
          e.slug AS etapa_slug, e.nome AS etapa_nome, e.cor AS etapa_cor
        FROM whatsapp_conversas wc
        LEFT JOIN pacientes   p ON p.id = wc.paciente_id AND p.clinica_id = wc.clinica_id
        LEFT JOIN crm_etapas  e ON e.id = wc.crm_etapa_id
        WHERE wc.clinica_id = :clinica_id
          AND (wc.crm_etapa_id IS NULL OR e.ocultar_no_kanban_padrao = 0)
        ORDER BY wc.atualizado_em DESC
        LIMIT 5
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['clinica_id' => 1]);
    $rows = $stmt->fetchAll();
    $result['query_leads'] = 'ok (' . count($rows) . ' rows)';
} catch (Throwable $e) {
    $result['query_leads'] = 'ERRO: ' . $e->getMessage();
}

// Testa pacientes table
try {
    $pdo->query("SELECT COUNT(*) FROM pacientes")->fetchColumn();
    $result['pacientes'] = 'ok';
} catch (Throwable $e) {
    $result['pacientes'] = 'ERRO: ' . $e->getMessage();
}

// Testa JWT decode (simula o que auth_required faz)
try {
    $token = null;
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/Bearer\s+(.+)/i', $h, $m)) $token = $m[1];
    $result['jwt_header'] = $token ? 'presente' : 'ausente (normal sem login)';
} catch (Throwable $e) {
    $result['jwt_header'] = 'ERRO: ' . $e->getMessage();
}

// Testa se setup.php carrega sem erro
try {
    require_once __DIR__ . '/setup.php';
    $result['setup_include'] = 'ok';
    crm_ensure_schema($pdo);
    $result['setup_run'] = 'ok';
} catch (Throwable $e) {
    $result['setup_include'] = 'ERRO: ' . $e->getMessage();
}

// Versão do PHP
$result['php_version'] = PHP_VERSION;
$result['php_major']   = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
