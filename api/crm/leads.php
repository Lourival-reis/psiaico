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

crm_ensure_schema($pdo);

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

// Detecta tabela de convênios com fone_whatsapp para identificar contatos de convênio
$conv_table = null;
foreach (['condicoes_acesso', 'convenios'] as $_ct) {
    try {
        $r = $pdo->query(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME   = '{$_ct}'
               AND COLUMN_NAME  = 'fone_whatsapp'"
        );
        if ((int)$r->fetchColumn() > 0) { $conv_table = $_ct; break; }
    } catch (Throwable $e) {}
}

if ($method === 'GET') {
    // Filtros
    $etapa_id      = isset($_GET['etapa_id'])   ? (int)$_GET['etapa_id']   : null;
    $tag_id        = isset($_GET['tag_id'])      ? (int)$_GET['tag_id']     : null;
    $busca         = isset($_GET['q'])           ? trim($_GET['q'])          : '';
    $aguardando    = !empty($_GET['aguardando']); // ultima_msg_direcao = 'entrada'
    $ia_pausada    = !empty($_GET['ia_pausada']);
    $mostrar_ocultos = !empty($_GET['ocultos']);  // paciente_ativo / inativo

    $where  = ['wc.clinica_id = :clinica_id'];
    $params = ['clinica_id' => $clinica_id];

    if ($etapa_id !== null) {
        $where[]              = 'wc.crm_etapa_id = :etapa_id';
        $params['etapa_id']   = $etapa_id;
    } elseif (!$mostrar_ocultos) {
        // Oculta etapas marcadas como ocultar_no_kanban_padrao=1 (paciente_ativo, inativo)
        // mas só se o lead tiver etapa definida
        $where[] = '(wc.crm_etapa_id IS NULL OR e.ocultar_no_kanban_padrao = 0)';
    }

    if ($aguardando) {
        $where[] = "wc.ultima_msg_direcao = 'entrada'";
    }

    if ($ia_pausada) {
        $where[]               = 'wc.ia_pausada = 1';
    }

    if ($busca !== '') {
        if ($conv_table) {
            $where[]          = "(p.{$pac_nome_col} LIKE :busca OR wc.telefone LIKE :busca2 OR conv.nome LIKE :busca3)";
            $params['busca3'] = '%' . $busca . '%';
        } else {
            $where[]          = "(p.{$pac_nome_col} LIKE :busca OR wc.telefone LIKE :busca2)";
        }
        $params['busca']  = '%' . $busca . '%';
        $params['busca2'] = '%' . $busca . '%';
    }

    // Filtro por tag via sub-select
    if ($tag_id !== null) {
        $where[]          = 'EXISTS (SELECT 1 FROM crm_contato_tags ct WHERE ct.contato_id = wc.id AND ct.tag_id = :tag_id)';
        $params['tag_id'] = $tag_id;
    }

    $where_sql = implode(' AND ', $where);

    // Monta JOIN e campos de convênio condicionalmente
    $conv_join = $conv_table
        ? "LEFT JOIN {$conv_table} conv ON conv.fone_whatsapp = wc.telefone AND conv.clinica_id = wc.clinica_id"
        : '';
    $nome_expr = $conv_table
        ? "COALESCE(p.{$pac_nome_col}, conv.nome, wc.telefone)"
        : "COALESCE(p.{$pac_nome_col}, wc.telefone)";
    $tipo_expr = $conv_table
        ? "CASE WHEN p.id IS NOT NULL THEN 'paciente' WHEN conv.id IS NOT NULL THEN 'convenio' ELSE 'desconhecido' END"
        : "CASE WHEN p.id IS NOT NULL THEN 'paciente' ELSE 'desconhecido' END";
    $conv_cols = $conv_table
        ? ", conv.id AS convenio_id, conv.nome AS convenio_nome"
        : ", NULL AS convenio_id, NULL AS convenio_nome";

    $sql = "
        SELECT
          wc.id,
          wc.telefone,
          wc.paciente_id,
          wc.crm_etapa_id,
          wc.ia_pausada,
          wc.ultima_msg_direcao,
          wc.ultima_msg_resumo,
          wc.atualizado_em,
          wc.criado_em,
          {$nome_expr} AS nome,
          {$tipo_expr} AS tipo_contato
          {$conv_cols},
          e.slug   AS etapa_slug,
          e.nome   AS etapa_nome,
          e.cor    AS etapa_cor
        FROM whatsapp_conversas wc
        LEFT JOIN pacientes   p ON p.id = wc.paciente_id AND p.clinica_id = wc.clinica_id
        {$conv_join}
        LEFT JOIN crm_etapas  e ON e.id = wc.crm_etapa_id
        WHERE {$where_sql}
        ORDER BY wc.atualizado_em DESC
        LIMIT 500
    ";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $leads = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('[CRM leads query] ' . $e->getMessage() . ' | SQL: ' . preg_replace('/\s+/', ' ', $sql));
        // Fallback minimal: sem JOIN de convênio, sem colunas CRM — garante que pelo menos lista contatos
        $nome_expr_fb = "COALESCE(p.{$pac_nome_col}, wc.telefone)";
        try {
            $fb = $pdo->prepare(
                "SELECT wc.id, wc.telefone, wc.paciente_id,
                        NULL AS crm_etapa_id, 0 AS ia_pausada,
                        NULL AS ultima_msg_direcao, NULL AS ultima_msg_resumo,
                        wc.atualizado_em, wc.criado_em,
                        {$nome_expr_fb} AS nome,
                        CASE WHEN p.id IS NOT NULL THEN 'paciente' ELSE 'desconhecido' END AS tipo_contato,
                        NULL AS convenio_id, NULL AS convenio_nome,
                        NULL AS etapa_slug, NULL AS etapa_nome, NULL AS etapa_cor
                 FROM whatsapp_conversas wc
                 LEFT JOIN pacientes p ON p.id = wc.paciente_id AND p.clinica_id = wc.clinica_id
                 WHERE wc.clinica_id = :clinica_id
                 ORDER BY wc.atualizado_em DESC LIMIT 500"
            );
            $fb->execute(['clinica_id' => $clinica_id]);
            $leads = $fb->fetchAll();
        } catch (Throwable $e2) {
            error_log('[CRM leads fallback] ' . $e2->getMessage());
            json_error('Erro ao carregar contatos.', 500);
        }
    }

    // Buscar tags de cada lead em batch
    $ids = array_column($leads, 'id');
    $tags_map = [];
    if ($ids) {
        try {
            $ph   = implode(',', array_fill(0, count($ids), '?'));
            $stag = $pdo->prepare(
                "SELECT ct.contato_id, t.id, t.nome, t.cor, t.categoria
                 FROM crm_contato_tags ct
                 JOIN crm_tags t ON t.id = ct.tag_id
                 WHERE ct.contato_id IN ({$ph})"
            );
            $stag->execute($ids);
            foreach ($stag->fetchAll() as $row) {
                $tags_map[$row['contato_id']][] = [
                    'id'        => $row['id'],
                    'nome'      => $row['nome'],
                    'cor'       => $row['cor'],
                    'categoria' => $row['categoria'],
                ];
            }
        } catch (Throwable $e) {
            // tabelas CRM ainda não existem — ignora tags por ora
        }
    }

    foreach ($leads as &$lead) {
        $lead['tags'] = $tags_map[$lead['id']] ?? [];
        // Janela 24h Meta: última interação recebida
        $lead['janela_aberta'] = null;
        $lead['janela_horas']  = null;
        if ($lead['atualizado_em']) {
            $diff = time() - strtotime($lead['atualizado_em']);
            $horas_restantes = 24 - ($diff / 3600);
            $lead['janela_horas'] = round($horas_restantes, 1);
            $lead['janela_aberta'] = $horas_restantes > 0;
        }
    }
    unset($lead);

    // Buscar todas as etapas para o Kanban
    try {
        $etapas = $pdo->query(
            "SELECT id, slug, nome, cor, ordem, ocultar_no_kanban_padrao
             FROM crm_etapas WHERE ativo = 1 ORDER BY ordem"
        )->fetchAll();
    } catch (Throwable $e) {
        $etapas = [];
    }

    // Buscar todas as tags disponíveis
    try {
        $all_tags = $pdo->query(
            "SELECT id, nome, categoria, cor FROM crm_tags ORDER BY categoria, nome"
        )->fetchAll();
    } catch (Throwable $e) {
        $all_tags = [];
    }

    json_ok([
        'leads'   => $leads,
        'etapas'  => $etapas,
        'all_tags'=> $all_tags,
    ]);
}

json_error('Método não permitido.', 405);
