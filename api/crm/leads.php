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
        $where[]          = "(p.{$pac_nome_col} LIKE :busca OR wc.telefone LIKE :busca2)";
        $params['busca']  = '%' . $busca . '%';
        $params['busca2'] = '%' . $busca . '%';
    }

    // Filtro por tag via sub-select
    if ($tag_id !== null) {
        $where[]          = 'EXISTS (SELECT 1 FROM crm_contato_tags ct WHERE ct.contato_id = wc.id AND ct.tag_id = :tag_id)';
        $params['tag_id'] = $tag_id;
    }

    $where_sql = implode(' AND ', $where);

    // Query principal — sem JOIN de convênio para máxima compatibilidade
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
          COALESCE(p.{$pac_nome_col}, wc.telefone) AS nome,
          e.slug   AS etapa_slug,
          e.nome   AS etapa_nome,
          e.cor    AS etapa_cor
        FROM whatsapp_conversas wc
        LEFT JOIN pacientes   p ON p.id = wc.paciente_id AND p.clinica_id = wc.clinica_id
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
        error_log('[CRM leads] ' . $e->getMessage());
        try {
            $fb = $pdo->prepare(
                "SELECT wc.id, wc.telefone, wc.paciente_id,
                        NULL AS crm_etapa_id, 0 AS ia_pausada,
                        NULL AS ultima_msg_direcao, NULL AS ultima_msg_resumo,
                        wc.atualizado_em, wc.criado_em,
                        COALESCE(p.{$pac_nome_col}, wc.telefone) AS nome,
                        NULL AS etapa_slug, NULL AS etapa_nome, NULL AS etapa_cor
                 FROM whatsapp_conversas wc
                 LEFT JOIN pacientes p ON p.id = wc.paciente_id AND p.clinica_id = wc.clinica_id
                 WHERE wc.clinica_id = :clinica_id
                 ORDER BY wc.atualizado_em DESC LIMIT 500"
            );
            $fb->execute(['clinica_id' => $clinica_id]);
            $leads = $fb->fetchAll();
        } catch (Throwable $e2) {
            json_error('Erro ao carregar contatos.', 500);
        }
    }

    // ── Lookup de pacientes por telefone (para conversas sem paciente_id) ───────
    // Cobre o caso de pacientes cadastrados cujas conversas têm paciente_id = NULL
    $pac_fone_map = []; // telefone_conversa => ['id'=>..., 'nome'=>...]
    {
        $fones_sem_pac = array_values(array_unique(array_filter(
            array_map(fn($l) => $l['paciente_id'] ? null : $l['telefone'], $leads)
        )));
        if ($fones_sem_pac) {
            // Gera variações com/sem DDI e com/sem o 9 extra para cada telefone
            $variacoes_map = []; // variacao => telefone_original
            foreach ($fones_sem_pac as $fone) {
                $n = preg_replace('/\D/', '', $fone);
                $vars = [$n];
                // com DDI 55
                if (strlen($n) <= 11) $vars[] = '55' . $n;
                // sem DDI 55
                if (strlen($n) >= 12 && substr($n, 0, 2) === '55') $vars[] = substr($n, 2);
                // sem o 9 extra
                if (strlen($n) === 11 && $n[2] === '9') {
                    $sem9 = substr($n, 0, 2) . substr($n, 3);
                    $vars[] = $sem9;
                    $vars[] = '55' . $sem9;
                }
                // com o 9 extra (cadastros antigos de 10 dígitos)
                if (strlen($n) === 10) {
                    $com9 = substr($n, 0, 2) . '9' . substr($n, 2);
                    $vars[] = $com9;
                    $vars[] = '55' . $com9;
                }
                foreach (array_unique($vars) as $v) {
                    if (!isset($variacoes_map[$v])) $variacoes_map[$v] = $fone;
                }
            }
            if ($variacoes_map) {
                try {
                    $ph_p = implode(',', array_fill(0, count($variacoes_map), '?'));
                    $pstmt = $pdo->prepare(
                        "SELECT p.id, p.{$pac_nome_col} AS nome, p.telefone_e164
                         FROM pacientes p
                         WHERE p.clinica_id = ? AND p.ativo = 1
                           AND p.telefone_e164 IN ({$ph_p})"
                    );
                    $pstmt->execute(array_merge([$clinica_id], array_keys($variacoes_map)));
                    foreach ($pstmt->fetchAll() as $p) {
                        $orig = $variacoes_map[$p['telefone_e164']] ?? null;
                        if ($orig && !isset($pac_fone_map[$orig])) {
                            $pac_fone_map[$orig] = $p;
                            // Atualiza paciente_id no DB em background (best-effort)
                            try {
                                $pdo->prepare(
                                    "UPDATE whatsapp_conversas SET paciente_id = ?
                                     WHERE telefone = ? AND clinica_id = ? AND paciente_id IS NULL"
                                )->execute([$p['id'], $orig, $clinica_id]);
                            } catch (Throwable $e) {}
                        }
                    }
                } catch (Throwable $e) {
                    error_log('[CRM leads pac lookup] ' . $e->getMessage());
                }
            }
        }
    }

    // ── Enriquece com dados de convênio (lookup separado — sem JOIN) ──────────
    $conv_map = []; // telefone => ['id'=>..., 'nome'=>...]
    if ($conv_table) {
        // Coleta telefones que ainda não têm paciente (nem via fone lookup)
        $fones_sem_pac2 = array_values(array_unique(array_filter(
            array_map(fn($l) => ($l['paciente_id'] || isset($pac_fone_map[$l['telefone']])) ? null : $l['telefone'], $leads)
        )));
        if ($fones_sem_pac2) {
            try {
                $ph    = implode(',', array_fill(0, count($fones_sem_pac2), '?'));
                $cstmt = $pdo->prepare(
                    "SELECT id, nome, fone_whatsapp FROM {$conv_table}
                     WHERE fone_whatsapp IN ({$ph}) AND clinica_id = ? AND ativo = 1"
                );
                $cstmt->execute([...$fones_sem_pac2, $clinica_id]);
                foreach ($cstmt->fetchAll() as $c) {
                    $conv_map[$c['fone_whatsapp']] = $c;
                }
            } catch (Throwable $e) {
                error_log('[CRM leads conv lookup] ' . $e->getMessage());
            }
        }
    }

    // Aplica tipo_contato e nome do convênio em cada lead
    foreach ($leads as &$lead) {
        if ($lead['paciente_id']) {
            $lead['tipo_contato']  = 'paciente';
            $lead['convenio_id']   = null;
            $lead['convenio_nome'] = null;
        } elseif (isset($pac_fone_map[$lead['telefone']])) {
            // Paciente encontrado via telefone (paciente_id não estava salvo na conversa)
            $pf = $pac_fone_map[$lead['telefone']];
            $lead['paciente_id']  = (int)$pf['id'];
            $lead['nome']         = $pf['nome'];
            $lead['tipo_contato'] = 'paciente';
            $lead['convenio_id']   = null;
            $lead['convenio_nome'] = null;
        } elseif (isset($conv_map[$lead['telefone']])) {
            $lead['tipo_contato']  = 'convenio';
            $lead['convenio_id']   = $conv_map[$lead['telefone']]['id'];
            $lead['convenio_nome'] = $conv_map[$lead['telefone']]['nome'];
            $lead['nome']          = $conv_map[$lead['telefone']]['nome'];
        } else {
            $lead['tipo_contato']  = 'desconhecido';
            $lead['convenio_id']   = null;
            $lead['convenio_nome'] = null;
        }
    }
    unset($lead);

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
