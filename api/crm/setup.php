<?php
/**
 * CRM Setup — aplica migration de forma idempotente via INFORMATION_SCHEMA.
 * Cada seção tem try/catch próprio para tolerar falhas parciais.
 */
function crm_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    // ── 1. Colunas em whatsapp_conversas ──────────────────────────────────────
    $colunas = [
        'crm_etapa_id'       => 'INT NULL',
        'ia_pausada'         => 'TINYINT(1) NOT NULL DEFAULT 0',
        'ultima_msg_direcao' => "ENUM('entrada','saida') NULL",
        'ultima_msg_resumo'  => 'VARCHAR(255) NULL',
    ];
    foreach ($colunas as $col => $def) {
        try {
            $r = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME   = 'whatsapp_conversas'
                   AND COLUMN_NAME  = ?"
            );
            $r->execute([$col]);
            if ((int)$r->fetchColumn() === 0) {
                $pdo->exec("ALTER TABLE whatsapp_conversas ADD COLUMN {$col} {$def}");
            }
        } catch (Throwable $e) {
            error_log("[CRM setup] coluna {$col}: " . $e->getMessage());
        }
    }

    // ── 2. Índices ────────────────────────────────────────────────────────────
    $indices = [
        'idx_crm_etapa'  => 'crm_etapa_id',
        'idx_ia_pausada' => 'ia_pausada',
    ];
    foreach ($indices as $idx_nome => $col) {
        try {
            $r = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME   = 'whatsapp_conversas'
                   AND INDEX_NAME   = ?"
            );
            $r->execute([$idx_nome]);
            if ((int)$r->fetchColumn() === 0) {
                $pdo->exec("ALTER TABLE whatsapp_conversas ADD INDEX {$idx_nome} ({$col})");
            }
        } catch (Throwable $e) {
            error_log("[CRM setup] índice {$idx_nome}: " . $e->getMessage());
        }
    }

    // ── 3. Novas tabelas ──────────────────────────────────────────────────────
    $tabelas = [
        "CREATE TABLE IF NOT EXISTS crm_etapas (
          id                       INT AUTO_INCREMENT PRIMARY KEY,
          slug                     VARCHAR(50)  NOT NULL UNIQUE,
          nome                     VARCHAR(80)  NOT NULL,
          cor                      VARCHAR(20)  NOT NULL DEFAULT '#6B7280',
          ordem                    INT          NOT NULL DEFAULT 0,
          ativo                    TINYINT(1)   NOT NULL DEFAULT 1,
          ocultar_no_kanban_padrao TINYINT(1)   NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS crm_tags (
          id        INT AUTO_INCREMENT PRIMARY KEY,
          nome      VARCHAR(60) NOT NULL UNIQUE,
          categoria VARCHAR(40) NULL,
          cor       VARCHAR(20) NOT NULL DEFAULT '#3B82F6'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS crm_contato_tags (
          contato_id INT      NOT NULL,
          tag_id     INT      NOT NULL,
          criado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (contato_id, tag_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS crm_notas_eventos (
          id         INT AUTO_INCREMENT PRIMARY KEY,
          contato_id INT  NOT NULL,
          clinica_id INT  NOT NULL,
          tipo       ENUM('nota_interna','mudanca_etapa','ia_pausada','ia_retomada','agendamento','sistema') NOT NULL,
          descricao  TEXT NOT NULL,
          usuario_id INT  NULL,
          criado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          INDEX idx_contato_data (contato_id, criado_em),
          INDEX idx_clinica      (clinica_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
    foreach ($tabelas as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            error_log('[CRM setup] criar tabela: ' . $e->getMessage());
        }
    }

    // ── 4. Seed etapas ────────────────────────────────────────────────────────
    try {
        $pdo->exec("
            INSERT INTO crm_etapas (slug, nome, cor, ordem, ocultar_no_kanban_padrao) VALUES
              ('novo',               'Novo Contato',          '#3B82F6',  1, 0),
              ('triagem',            'Em Triagem',             '#F59E0B', 2, 0),
              ('aguardando_horario', 'Aguardando Escolha',     '#8B5CF6', 3, 0),
              ('agendado',           'Agendado (1ª Consulta)', '#10B981', 4, 0),
              ('paciente_ativo',     'Paciente Ativo',         '#059669', 5, 1),
              ('inativo',            'Inativo',                '#6B7280', 6, 1)
            ON DUPLICATE KEY UPDATE nome = VALUES(nome), cor = VALUES(cor), ordem = VALUES(ordem)
        ");
    } catch (Throwable $e) {
        error_log('[CRM setup] seed etapas: ' . $e->getMessage());
    }

    // ── 5. Corrige conversas existentes sem etapa → Novo Contato ─────────────
    try {
        $pdo->exec(
            "UPDATE whatsapp_conversas wc
             JOIN crm_etapas e ON e.slug = 'novo' AND e.ativo = 1
             SET wc.crm_etapa_id = e.id
             WHERE wc.clinica_id IS NOT NULL
               AND wc.crm_etapa_id IS NULL"
        );
    } catch (Throwable $e) {
        // Tabela crm_etapas pode não existir ainda — será resolvido após seed
    }

    // ── 6. Extende ENUM crm_notas_eventos.tipo com wa_humano ─────────────────
    try {
        $r = $pdo->query(
            "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME   = 'crm_notas_eventos'
               AND COLUMN_NAME  = 'tipo'"
        );
        $col_type = $r->fetchColumn();
        if ($col_type && strpos($col_type, 'wa_humano') === false) {
            $pdo->exec(
                "ALTER TABLE crm_notas_eventos MODIFY COLUMN tipo
                 ENUM('nota_interna','mudanca_etapa','ia_pausada','ia_retomada','agendamento','sistema','wa_humano') NOT NULL"
            );
        }
    } catch (Throwable $e) {
        error_log('[CRM setup] enum wa_humano: ' . $e->getMessage());
    }

    // ── 6. Seed tags ──────────────────────────────────────────────────────────
    try {
        $ins = $pdo->prepare(
            "INSERT IGNORE INTO crm_tags (nome, categoria, cor) VALUES (?, ?, ?)"
        );
        foreach ([
            ['Instagram',           'Origem',     '#E1306C'],
            ['Google',              'Origem',     '#4285F4'],
            ['Site',                'Origem',     '#10B981'],
            ['Indicação',           'Origem',     '#F59E0B'],
            ['Primeira consulta',   'Tipo',       '#3B82F6'],
            ['Retorno',             'Tipo',       '#6366F1'],
            ['Recorrente',          'Tipo',       '#8B5CF6'],
            ['Particular',          'Tipo',       '#0EA5E9'],
            ['Social',              'Tipo',       '#14B8A6'],
            ['Retornar hoje',       'Prioridade', '#EF4444'],
            ['Aguardando pagamento','Prioridade', '#F97316'],
            ['Acolhimento urgente', 'Prioridade', '#DC2626'],
        ] as [$nome, $cat, $cor]) {
            $ins->execute([$nome, $cat, $cor]);
        }
    } catch (Throwable $e) {
        error_log('[CRM setup] seed tags: ' . $e->getMessage());
    }
}
