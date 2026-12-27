<?php
// Diagnóstico temporário — REMOVER após resolver o problema
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', 0);

$result = [];

try {
    require_once __DIR__ . '/../../includes/db.php';
    $result['db'] = 'ok';
} catch (Throwable $e) {
    $result['db'] = $e->getMessage();
}

try {
    $pdo = db();
    $result['pdo'] = 'ok';
} catch (Throwable $e) {
    $result['pdo'] = $e->getMessage();
}

if (isset($pdo)) {
    // Verifica tabelas CRM
    foreach (['crm_etapas', 'crm_tags', 'crm_contato_tags', 'crm_notas_eventos'] as $t) {
        try {
            $n = $pdo->query("SELECT COUNT(*) FROM {$t}")->fetchColumn();
            $result['tabelas'][$t] = (int)$n;
        } catch (Throwable $e) {
            $result['tabelas'][$t] = 'FALTANDO: ' . $e->getMessage();
        }
    }

    // Verifica colunas CRM em whatsapp_conversas
    foreach (['crm_etapa_id', 'ia_pausada', 'ultima_msg_direcao', 'ultima_msg_resumo'] as $col) {
        try {
            $r = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='whatsapp_conversas' AND COLUMN_NAME=?"
            );
            $r->execute([$col]);
            $result['colunas_wa'][$col] = (int)$r->fetchColumn() > 0 ? 'ok' : 'FALTANDO';
        } catch (Throwable $e) {
            $result['colunas_wa'][$col] = 'ERRO: ' . $e->getMessage();
        }
    }

    // Testa a query principal do leads sem colunas CRM
    try {
        $pdo->query("SELECT COUNT(*) FROM whatsapp_conversas")->fetchColumn();
        $result['whatsapp_conversas'] = 'ok';
    } catch (Throwable $e) {
        $result['whatsapp_conversas'] = 'FALTANDO: ' . $e->getMessage();
    }
}

try {
    require_once __DIR__ . '/setup.php';
    $result['setup_include'] = 'ok';
    if (isset($pdo)) {
        crm_ensure_schema($pdo);
        $result['setup_run'] = 'ok';
    }
} catch (Throwable $e) {
    $result['setup'] = $e->getMessage();
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
