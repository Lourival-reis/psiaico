<?php
/**
 * migrate_local_v2.php
 * Migra o banco local (v1) para ter as tabelas/colunas v2 necessárias.
 * Idempotente — pode rodar quantas vezes quiser.
 * Usage: /c/xampp/php/php.exe sql/migrate_local_v2.php
 */
require __DIR__ . '/../includes/db.php';

$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

$ok = 0; $skip = 0; $err = 0;

function run(PDO $pdo, string $desc, string $sql): void {
    global $ok, $skip, $err;
    // Check IF NOT EXISTS or IF EXISTS logic handled by SQL itself
    try {
        $pdo->exec($sql);
        echo "  ✓ $desc\n"; $ok++;
    } catch (Throwable $e) {
        // Duplicate column/key = already applied
        if (str_contains($e->getMessage(), 'Duplicate column')
            || str_contains($e->getMessage(), 'already exists')
            || str_contains($e->getMessage(), "Can't DROP")) {
            echo "  · $desc (já aplicado)\n"; $skip++;
        } else {
            echo "  ✗ $desc: " . $e->getMessage() . "\n"; $err++;
        }
    }
}

function col_exists(PDO $pdo, string $table, string $col): bool {
    $r = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE()
                        AND TABLE_NAME = '$table' AND COLUMN_NAME = '$col'");
    return (int)$r->fetchColumn() > 0;
}

function table_exists(PDO $pdo, string $table): bool {
    $r = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'");
    return (int)$r->fetchColumn() > 0;
}

echo "\n=== PsiAiCo — Migração local para v2 ===\n\n";

// ─────────────────────────────────────────────────────────────
// 1. SESSOES — colunas faltando
// ─────────────────────────────────────────────────────────────
echo "[ sessoes ]\n";

if (!col_exists($pdo, 'sessoes', 'clinica_id')) {
    run($pdo, 'ADD sessoes.clinica_id',
        "ALTER TABLE sessoes ADD COLUMN clinica_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id");
    run($pdo, 'UPDATE sessoes.clinica_id = 1',
        "UPDATE sessoes SET clinica_id = 1");
} else { echo "  · sessoes.clinica_id (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'sessoes', 'valor_terceiro')) {
    run($pdo, 'ADD sessoes.valor_terceiro',
        "ALTER TABLE sessoes ADD COLUMN valor_terceiro DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER valor_paciente");
    run($pdo, 'COPY valor_convenio → valor_terceiro',
        "UPDATE sessoes SET valor_terceiro = COALESCE(valor_convenio, 0)");
} else { echo "  · sessoes.valor_terceiro (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'sessoes', 'contrato_id')) {
    run($pdo, 'ADD sessoes.contrato_id',
        "ALTER TABLE sessoes ADD COLUMN contrato_id INT UNSIGNED NULL AFTER clinica_id");
} else { echo "  · sessoes.contrato_id (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'sessoes', 'cancelada_por')) {
    run($pdo, 'ADD sessoes.cancelada_por',
        "ALTER TABLE sessoes ADD COLUMN cancelada_por ENUM('paciente','psicologa','clinica','sistema') NULL AFTER cancelada_em");
} else { echo "  · sessoes.cancelada_por (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'sessoes', 'cancelada_paciente_tardio')) {
    // Add cancelada_paciente_tardio to status enum if not present
    // Check if enum already has the value
    $r = $pdo->query("SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sessoes' AND COLUMN_NAME = 'status'");
    $type = $r->fetchColumn();
    if (!str_contains($type, 'cancelada_paciente_tardio')) {
        run($pdo, 'ADD cancelada_paciente_tardio to sessoes.status enum',
            "ALTER TABLE sessoes MODIFY COLUMN status ENUM('agendada','confirmada','realizada','falta','cancelada_paciente','cancelada_paciente_tardio','cancelada_clinica','pendente_aprovacao','expirada') NOT NULL DEFAULT 'agendada'");
    } else { echo "  · sessoes.status enum (já tem cancelada_paciente_tardio)\n"; $skip++; }
}

if (!col_exists($pdo, 'sessoes', 'expirada')) {
    // already handled above
}

// ─────────────────────────────────────────────────────────────
// 2. PACIENTES — colunas faltando
// ─────────────────────────────────────────────────────────────
echo "\n[ pacientes ]\n";

if (!col_exists($pdo, 'pacientes', 'telefone_e164')) {
    run($pdo, 'ADD pacientes.telefone_e164',
        "ALTER TABLE pacientes ADD COLUMN telefone_e164 VARCHAR(20) NULL AFTER apelido");
    run($pdo, 'COPY telefone_whatsapp → telefone_e164',
        "UPDATE pacientes SET telefone_e164 = CASE
            WHEN telefone_whatsapp IS NOT NULL AND telefone_whatsapp != ''
                THEN CONCAT('55', REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', ''))
            ELSE NULL
         END");
} else { echo "  · pacientes.telefone_e164 (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'pacientes', 'psicologa_referencia_id')) {
    run($pdo, 'ADD pacientes.psicologa_referencia_id',
        "ALTER TABLE pacientes ADD COLUMN psicologa_referencia_id INT UNSIGNED NULL");
    run($pdo, 'COPY psicologa_id → psicologa_referencia_id',
        "UPDATE pacientes SET psicologa_referencia_id = psicologa_id WHERE psicologa_id IS NOT NULL");
} else { echo "  · pacientes.psicologa_referencia_id (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'pacientes', 'pronomes')) {
    run($pdo, 'ADD pacientes.pronomes',
        "ALTER TABLE pacientes ADD COLUMN pronomes VARCHAR(50) NULL AFTER genero");
    run($pdo, 'COPY genero_pronomes → pronomes',
        "UPDATE pacientes SET pronomes = genero_pronomes WHERE genero_pronomes IS NOT NULL");
} else { echo "  · pacientes.pronomes (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'pacientes', 'cpf_crypt')) {
    run($pdo, 'ADD pacientes.cpf_crypt',
        "ALTER TABLE pacientes ADD COLUMN cpf_crypt TEXT NULL");
    run($pdo, 'COPY cpf → cpf_crypt',
        "UPDATE pacientes SET cpf_crypt = cpf WHERE cpf IS NOT NULL");
} else { echo "  · pacientes.cpf_crypt (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'pacientes', 'responsavel_telefone_e164')) {
    run($pdo, 'ADD pacientes.responsavel_telefone_e164',
        "ALTER TABLE pacientes ADD COLUMN responsavel_telefone_e164 VARCHAR(20) NULL");
    run($pdo, 'COPY responsavel_telefone → responsavel_telefone_e164',
        "UPDATE pacientes SET responsavel_telefone_e164 = CASE
            WHEN responsavel_telefone IS NOT NULL AND responsavel_telefone != ''
                THEN CONCAT('55', REGEXP_REPLACE(responsavel_telefone, '[^0-9]', ''))
            ELSE NULL
         END");
} else { echo "  · pacientes.responsavel_telefone_e164 (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'pacientes', 'uf')) {
    run($pdo, 'ADD pacientes.uf',
        "ALTER TABLE pacientes ADD COLUMN uf CHAR(2) NULL");
} else { echo "  · pacientes.uf (já existe)\n"; $skip++; }

if (!col_exists($pdo, 'pacientes', 'pais')) {
    run($pdo, 'ADD pacientes.pais',
        "ALTER TABLE pacientes ADD COLUMN pais VARCHAR(80) NULL DEFAULT 'Brasil'");
} else { echo "  · pacientes.pais (já existe)\n"; $skip++; }

// ─────────────────────────────────────────────────────────────
// 3. TABELAS NOVAS — sem FK constraints para evitar problemas
// ─────────────────────────────────────────────────────────────
echo "\n[ novas tabelas ]\n";

if (!table_exists($pdo, 'servicos')) {
    run($pdo, 'CREATE servicos',
        "CREATE TABLE IF NOT EXISTS servicos (
          id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinica_id  INT UNSIGNED NOT NULL,
          nome        VARCHAR(150) NOT NULL,
          descricao_publica TEXT NULL,
          porta_entrada TINYINT(1) NOT NULL DEFAULT 0,
          ordem       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
          ativo       TINYINT(1) NOT NULL DEFAULT 1,
          PRIMARY KEY (id),
          KEY idx_servicos_clinica (clinica_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · servicos (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'condicoes_acesso')) {
    run($pdo, 'CREATE condicoes_acesso',
        "CREATE TABLE IF NOT EXISTS condicoes_acesso (
          id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinica_id INT UNSIGNED NOT NULL,
          tipo       ENUM('particular','valor_acessivel','convenio','plataforma','empresa','outro') NOT NULL DEFAULT 'particular',
          nome       VARCHAR(150) NOT NULL,
          padrao     TINYINT(1) NOT NULL DEFAULT 0,
          forma_cobranca ENUM('paciente_paga_clinica','terceiro_paga_clinica','coparticipacao','pago_na_plataforma') NOT NULL DEFAULT 'paciente_paga_clinica',
          ativo      TINYINT(1) NOT NULL DEFAULT 1,
          PRIMARY KEY (id),
          KEY idx_condicoes_clinica (clinica_id, ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · condicoes_acesso (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'formatos')) {
    run($pdo, 'CREATE formatos',
        "CREATE TABLE IF NOT EXISTS formatos (
          id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinica_id INT UNSIGNED NOT NULL,
          nome       VARCHAR(100) NOT NULL,
          PRIMARY KEY (id),
          KEY idx_formatos_clinica (clinica_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · formatos (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'formato_etapas')) {
    run($pdo, 'CREATE formato_etapas',
        "CREATE TABLE IF NOT EXISTS formato_etapas (
          id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
          formato_id  INT UNSIGNED NOT NULL,
          ordem       TINYINT UNSIGNED NOT NULL,
          nome        VARCHAR(100) NOT NULL,
          duracao_min SMALLINT UNSIGNED NOT NULL,
          intervalo_apos_min SMALLINT UNSIGNED NOT NULL DEFAULT 10,
          PRIMARY KEY (id),
          KEY idx_fetapa_formato (formato_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · formato_etapas (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'ofertas')) {
    run($pdo, 'CREATE ofertas',
        "CREATE TABLE IF NOT EXISTS ofertas (
          id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinica_id      INT UNSIGNED NOT NULL,
          servico_id      INT UNSIGNED NOT NULL,
          condicao_id     INT UNSIGNED NOT NULL,
          psicologa_id    INT UNSIGNED NULL,
          formato_id      INT UNSIGNED NOT NULL,
          modalidade      ENUM('online','presencial','ambas') NOT NULL DEFAULT 'ambas',
          valor_paciente  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          valor_terceiro  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
          unidade_cobranca ENUM('sessao','ciclo','pacote') NOT NULL DEFAULT 'sessao',
          percentual_repasse DECIMAL(5,2) NULL,
          ativo           TINYINT(1) NOT NULL DEFAULT 1,
          PRIMARY KEY (id),
          KEY idx_ofertas_busca (clinica_id, servico_id, condicao_id, ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · ofertas (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'psicologa_condicoes')) {
    run($pdo, 'CREATE psicologa_condicoes',
        "CREATE TABLE IF NOT EXISTS psicologa_condicoes (
          psicologa_id INT UNSIGNED NOT NULL,
          condicao_id  INT UNSIGNED NOT NULL,
          PRIMARY KEY (psicologa_id, condicao_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · psicologa_condicoes (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'paciente_condicoes')) {
    run($pdo, 'CREATE paciente_condicoes',
        "CREATE TABLE IF NOT EXISTS paciente_condicoes (
          id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
          paciente_id  INT UNSIGNED NOT NULL,
          condicao_id  INT UNSIGNED NOT NULL,
          principal    TINYINT(1) NOT NULL DEFAULT 0,
          ativo        TINYINT(1) NOT NULL DEFAULT 1,
          PRIMARY KEY (id),
          KEY idx_pac_cond (paciente_id, principal, ativo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · paciente_condicoes (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'contratos')) {
    run($pdo, 'CREATE contratos',
        "CREATE TABLE IF NOT EXISTS contratos (
          id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinica_id   INT UNSIGNED NOT NULL,
          paciente_id  INT UNSIGNED NOT NULL,
          psicologa_id INT UNSIGNED NOT NULL,
          oferta_id    INT UNSIGNED NOT NULL,
          tipo         ENUM('avulso','mensalidade','pacote') NOT NULL DEFAULT 'avulso',
          modalidade   ENUM('presencial','online') NOT NULL DEFAULT 'presencial',
          data_inicio  DATE NOT NULL,
          data_fim     DATE NULL,
          status       ENUM('pre_reserva','ativo','pausado','encerrado','cancelado') NOT NULL DEFAULT 'ativo',
          origem       ENUM('painel','agente') NOT NULL DEFAULT 'painel',
          criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_contr_paciente (paciente_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · contratos (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'cobrancas')) {
    run($pdo, 'CREATE cobrancas',
        "CREATE TABLE IF NOT EXISTS cobrancas (
          id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinica_id   INT UNSIGNED NOT NULL,
          paciente_id  INT UNSIGNED NULL,
          condicao_id  INT UNSIGNED NULL,
          contrato_id  INT UNSIGNED NULL,
          sessao_id    INT UNSIGNED NULL,
          pagador      ENUM('paciente','terceiro') NOT NULL DEFAULT 'paciente',
          valor        DECIMAL(10,2) NOT NULL,
          vencimento   DATETIME NOT NULL,
          status       ENUM('aberta','paga','vencida','cancelada','estornada') NOT NULL DEFAULT 'aberta',
          metodo       VARCHAR(50) NULL,
          forma_pagamento VARCHAR(50) NULL,
          gateway      VARCHAR(40) NULL,
          gateway_ref  VARCHAR(120) NULL,
          pago_em      DATETIME NULL,
          validacao    ENUM('gateway','manual') NULL,
          validado_por INT UNSIGNED NULL,
          criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_cob_status (clinica_id, status, vencimento),
          KEY idx_cob_sessao (sessao_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · cobrancas (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'repasses')) {
    run($pdo, 'CREATE repasses',
        "CREATE TABLE IF NOT EXISTS repasses (
          id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
          clinica_id       INT UNSIGNED NOT NULL,
          psicologa_id     INT UNSIGNED NOT NULL,
          competencia      CHAR(7) NOT NULL,
          valor_bruto      DECIMAL(10,2) NOT NULL,
          valor_clinica    DECIMAL(10,2) NOT NULL,
          valor_psicologa  DECIMAL(10,2) NOT NULL,
          status           ENUM('calculado','pago') NOT NULL DEFAULT 'calculado',
          pago_em          DATETIME NULL,
          PRIMARY KEY (id),
          UNIQUE KEY uq_repasse (psicologa_id, competencia)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · repasses (já existe)\n"; $skip++; }

if (!table_exists($pdo, 'contas_pagar')) {
    run($pdo, 'CREATE contas_pagar',
        "CREATE TABLE IF NOT EXISTS contas_pagar (
          id              INT AUTO_INCREMENT PRIMARY KEY,
          clinica_id      INT NOT NULL,
          descricao       VARCHAR(200) NOT NULL,
          categoria       VARCHAR(80) NULL,
          fornecedor      VARCHAR(150) NULL,
          valor           DECIMAL(10,2) NOT NULL,
          vencimento      DATE NOT NULL,
          status          ENUM('aberta','paga','vencida','cancelada') NOT NULL DEFAULT 'aberta',
          pago_em         DATE NULL,
          forma_pagamento VARCHAR(50) NULL,
          observacoes     TEXT NULL,
          criado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          usuario_id      INT NULL,
          INDEX idx_cp_clinica_venc (clinica_id, vencimento),
          INDEX idx_cp_status (clinica_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else { echo "  · contas_pagar (já existe)\n"; $skip++; }

// ─────────────────────────────────────────────────────────────
// 4. Migrar paciente_convenios → paciente_condicoes
// ─────────────────────────────────────────────────────────────
echo "\n[ migrar dados v1 → v2 ]\n";

// Migrar convenios → condicoes_acesso (se não houver nenhum ainda)
$cnt = (int)$pdo->query("SELECT COUNT(*) FROM condicoes_acesso")->fetchColumn();
if ($cnt === 0 && table_exists($pdo, 'convenios')) {
    run($pdo, 'Migrar convenios → condicoes_acesso',
        "INSERT INTO condicoes_acesso (clinica_id, tipo, nome, ativo)
         SELECT clinica_id, 'convenio', nome, ativo FROM convenios");
}

// Migrar tipos_atendimento → servicos (se não houver nenhum ainda)
$cnt = (int)$pdo->query("SELECT COUNT(*) FROM servicos")->fetchColumn();
if ($cnt === 0 && table_exists($pdo, 'tipos_atendimento')) {
    run($pdo, 'Migrar tipos_atendimento → servicos',
        "INSERT INTO servicos (clinica_id, nome, ativo)
         SELECT clinica_id, nome, ativo FROM tipos_atendimento");
}

// Garantir que pacientes com convenio_id tenham entrada em paciente_condicoes
// (via convenios → condicoes_acesso mapping)
$cnt = (int)$pdo->query("SELECT COUNT(*) FROM paciente_condicoes")->fetchColumn();
if ($cnt === 0 && col_exists($pdo, 'pacientes', 'convenio_id') && table_exists($pdo, 'convenios')) {
    run($pdo, 'Migrar paciente.convenio_id → paciente_condicoes',
        "INSERT IGNORE INTO paciente_condicoes (paciente_id, condicao_id, principal, ativo)
         SELECT p.id, ca.id, 1, 1
         FROM pacientes p
         JOIN convenios conv ON conv.id = p.convenio_id
         JOIN condicoes_acesso ca ON ca.nome = conv.nome AND ca.clinica_id = p.clinica_id
         WHERE p.convenio_id IS NOT NULL");
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "\n=== Concluído: $ok aplicados, $skip já existiam, $err erros ===\n\n";
