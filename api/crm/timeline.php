<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/setup.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

if ($method !== 'GET') json_error('Método não permitido.', 405);

crm_ensure_schema($pdo);

$id = (int)($_GET['id'] ?? 0);
if (!$id) json_error('ID inválido.', 400);

// Busca a conversa
// Detecta coluna de nome do paciente (v1=nome, v2=nome_registro)
$pac_nome_col = 'nome';
try {
    $r = $pdo->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME   = 'pacientes'
           AND COLUMN_NAME  = 'nome_registro'"
    );
    if ((int)$r->fetchColumn() > 0) $pac_nome_col = 'nome_registro';
} catch (Throwable $e) {}

// Detecta tabela de convênios com fone_whatsapp
$conv_table_tl = null;
foreach (['condicoes_acesso', 'convenios'] as $_ct) {
    try {
        $r = $pdo->query(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$_ct}' AND COLUMN_NAME='fone_whatsapp'"
        );
        if ((int)$r->fetchColumn() > 0) { $conv_table_tl = $_ct; break; }
    } catch (Throwable $e) {}
}

$conv_join_tl = $conv_table_tl
    ? "LEFT JOIN {$conv_table_tl} conv ON conv.fone_whatsapp = wc.telefone AND conv.clinica_id = wc.clinica_id"
    : '';
$nome_expr_tl = $conv_table_tl
    ? "COALESCE(p.{$pac_nome_col}, conv.nome, wc.telefone)"
    : "COALESCE(p.{$pac_nome_col}, wc.telefone)";
$tipo_expr_tl = $conv_table_tl
    ? "CASE WHEN p.id IS NOT NULL THEN 'paciente' WHEN conv.id IS NOT NULL THEN 'convenio' ELSE 'desconhecido' END"
    : "CASE WHEN p.id IS NOT NULL THEN 'paciente' ELSE 'desconhecido' END";
$conv_cols_tl = $conv_table_tl
    ? ", conv.id AS convenio_id, conv.nome AS convenio_nome"
    : ", NULL AS convenio_id, NULL AS convenio_nome";

$conversa = null;
try {
    $stmt = $pdo->prepare(
        "SELECT wc.*,
                {$nome_expr_tl} AS nome_contato,
                {$tipo_expr_tl} AS tipo_contato
                {$conv_cols_tl}
         FROM whatsapp_conversas wc
         LEFT JOIN pacientes p ON p.id = wc.paciente_id AND p.clinica_id = wc.clinica_id
         {$conv_join_tl}
         WHERE wc.id = ? AND wc.clinica_id = ?"
    );
    $stmt->execute([$id, $clinica_id]);
    $conversa = $stmt->fetch();
} catch (Throwable $e) {
    error_log('[CRM timeline query] ' . $e->getMessage());
    // Fallback sem JOIN de convênio
    $nome_expr_fb = "COALESCE(p.{$pac_nome_col}, wc.telefone)";
    try {
        $stmt = $pdo->prepare(
            "SELECT wc.*,
                    {$nome_expr_fb} AS nome_contato,
                    CASE WHEN p.id IS NOT NULL THEN 'paciente' ELSE 'desconhecido' END AS tipo_contato,
                    NULL AS convenio_id, NULL AS convenio_nome
             FROM whatsapp_conversas wc
             LEFT JOIN pacientes p ON p.id = wc.paciente_id AND p.clinica_id = wc.clinica_id
             WHERE wc.id = ? AND wc.clinica_id = ?"
        );
        $stmt->execute([$id, $clinica_id]);
        $conversa = $stmt->fetch();
    } catch (Throwable $e2) {
        error_log('[CRM timeline fallback] ' . $e2->getMessage());
        json_error('Erro ao carregar timeline.', 500);
    }
}
if (!$conversa) json_error('Contato não encontrado.', 404);

// Monta itens da timeline a partir do historico JSON
$historico = [];
if (!empty($conversa['historico'])) {
    $raw = json_decode($conversa['historico'], true);
    if (is_array($raw)) $historico = $raw;
}

$timeline = [];

// Processar mensagens do historico
// Atribui timestamps estimados: usa atualizado_em para o bloco e espaça para trás
// (sem timestamps individuais no JSON, usamos posição relativa)
$total_msgs = count($historico);
$base_ts    = strtotime($conversa['atualizado_em'] ?? 'now');
$idx_msg    = 0;

foreach ($historico as $i => $msg) {
    $role    = $msg['role'] ?? '';
    $content = $msg['content'] ?? '';

    // Pular tool_use e tool_result (são operações internas da IA)
    if (is_array($content)) {
        $tipos = array_column($content, 'type');
        if (in_array('tool_use', $tipos) || in_array('tool_result', $tipos)) {
            continue;
        }
        // Extrair texto de arrays de content blocks
        $texto = '';
        foreach ($content as $bloco) {
            if (($bloco['type'] ?? '') === 'text') {
                $texto .= $bloco['text'];
            }
        }
        $content = $texto;
    }

    if (!is_string($content) || trim($content) === '') continue;

    // Estimar timestamp: distribui mensagens no tempo de forma aproximada
    // (sem dados reais de timestamp por mensagem)
    $offset = ($total_msgs - $i - 1) * 60; // ~1 min entre mensagens (estimativa)
    $ts     = $base_ts - $offset;

    if ($role === 'user') {
        $tipo_wa = 'wa_paciente';
        $autor   = $conversa['nome_contato'];
    } elseif ($role === 'assistant') {
        $tipo_wa = 'wa_ia';
        $autor   = 'Secretária Virtual';
    } else {
        continue;
    }

    $timeline[] = [
        'tipo'      => $tipo_wa,
        'autor'     => $autor,
        'texto'     => $content,
        'criado_em' => date('Y-m-d H:i:s', $ts),
        '_ts'       => $ts,
    ];
}

// Buscar eventos e notas do CRM
$stmt = $pdo->prepare(
    "SELECT ne.*, u.nome AS usuario_nome
     FROM crm_notas_eventos ne
     LEFT JOIN usuarios u ON u.id = ne.usuario_id
     WHERE ne.contato_id = ? AND ne.clinica_id = ?
     ORDER BY ne.criado_em ASC"
);
$stmt->execute([$id, $clinica_id]);
$eventos = $stmt->fetchAll();

foreach ($eventos as $ev) {
    $timeline[] = [
        'tipo'         => $ev['tipo'],
        'autor'        => $ev['usuario_nome'] ?? 'Sistema',
        'texto'        => $ev['descricao'],
        'criado_em'    => $ev['criado_em'],
        '_ts'          => strtotime($ev['criado_em']),
        'nota_id'      => $ev['id'],
    ];
}

// Ordenar por timestamp
usort($timeline, fn($a, $b) => $a['_ts'] <=> $b['_ts']);

// Remover campo auxiliar _ts
foreach ($timeline as &$item) {
    unset($item['_ts']);
}
unset($item);

// Dados do lead para o cabeçalho do drawer
$stmt_tags = $pdo->prepare(
    "SELECT t.id, t.nome, t.cor, t.categoria
     FROM crm_contato_tags ct
     JOIN crm_tags t ON t.id = ct.tag_id
     WHERE ct.contato_id = ?"
);
$stmt_tags->execute([$id]);
$tags = $stmt_tags->fetchAll();

$stmt_etapa = $pdo->prepare(
    "SELECT id, slug, nome, cor FROM crm_etapas WHERE id = ?"
);
$stmt_etapa->execute([$conversa['crm_etapa_id'] ?? 0]);
$etapa = $stmt_etapa->fetch() ?: null;

$all_etapas = $pdo->query(
    "SELECT id, slug, nome, cor, ordem FROM crm_etapas WHERE ativo = 1 ORDER BY ordem"
)->fetchAll();

$all_tags = $pdo->query(
    "SELECT id, nome, categoria, cor FROM crm_tags ORDER BY categoria, nome"
)->fetchAll();

json_ok([
    'lead' => [
        'id'                 => (int)$conversa['id'],
        'nome'               => $conversa['nome_contato'],
        'telefone'           => $conversa['telefone'],
        'paciente_id'        => $conversa['paciente_id'],
        'tipo_contato'       => $conversa['tipo_contato'] ?? 'desconhecido',
        'convenio_id'        => $conversa['convenio_id']  ?? null,
        'convenio_nome'      => $conversa['convenio_nome'] ?? null,
        'crm_etapa_id'       => $conversa['crm_etapa_id'],
        'ia_pausada'         => (bool)$conversa['ia_pausada'],
        'ultima_msg_direcao' => $conversa['ultima_msg_direcao'],
        'ultima_msg_resumo'  => $conversa['ultima_msg_resumo'],
        'atualizado_em'      => $conversa['atualizado_em'],
        'etapa'              => $etapa,
        'tags'               => $tags,
    ],
    'timeline'   => $timeline,
    'all_etapas' => $all_etapas,
    'all_tags'   => $all_tags,
]);
