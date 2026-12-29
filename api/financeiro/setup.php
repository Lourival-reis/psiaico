<?php
/**
 * Financeiro — garante schema de forma idempotente.
 */
function fin_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    // Tabela de contas a pagar (despesas)
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS contas_pagar (
              id              INT AUTO_INCREMENT PRIMARY KEY,
              clinica_id      INT NOT NULL,
              descricao       VARCHAR(200) NOT NULL,
              categoria       VARCHAR(80)  NULL,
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
              INDEX idx_cp_status       (clinica_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('[fin setup] contas_pagar: ' . $e->getMessage());
    }

    // Marcar automaticamente vencidas (status = aberta e vencimento < hoje)
    try {
        $pdo->exec(
            "UPDATE contas_pagar SET status = 'vencida'
             WHERE status = 'aberta' AND vencimento < CURDATE()"
        );
    } catch (Throwable $e) {}

    // Garante coluna forma_pagamento em cobrancas
    try {
        $r = $pdo->query(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cobrancas' AND COLUMN_NAME = 'forma_pagamento'"
        );
        if ((int)$r->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE cobrancas ADD COLUMN forma_pagamento VARCHAR(50) NULL AFTER metodo");
        }
    } catch (Throwable $e) {}

    // Garante coluna valor_pago em cobrancas (pode diferir de valor quando há desconto/acréscimo)
    try {
        $r = $pdo->query(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cobrancas' AND COLUMN_NAME = 'valor_pago'"
        );
        if ((int)$r->fetchColumn() === 0) {
            $pdo->exec("ALTER TABLE cobrancas ADD COLUMN valor_pago DECIMAL(10,2) NULL AFTER forma_pagamento");
        }
    } catch (Throwable $e) {}
}
