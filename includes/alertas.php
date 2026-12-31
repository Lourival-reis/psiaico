<?php
// includes/alertas.php — Alertas internos do sistema (SOS, comprovantes, etc.)

/**
 * Garante que a tabela alertas_internos existe.
 */
function alertas_ensure_schema(PDO $pdo): void {
    static $ok = false;
    if ($ok) return;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS alertas_internos (
            id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            clinica_id  INT NOT NULL,
            tipo        VARCHAR(40) NOT NULL,          -- 'sos' | 'comprovante'
            de_numero   VARCHAR(30)  NOT NULL DEFAULT '',
            mensagem    TEXT         NOT NULL,
            lido        TINYINT(1)   NOT NULL DEFAULT 0,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_clinica_lido (clinica_id, lido),
            INDEX idx_created     (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ok = true;
}

/**
 * Salva um alerta interno.
 *
 * @param int    $clinica_id
 * @param string $tipo       'sos' ou 'comprovante'
 * @param string $de_numero  Número do paciente (origem)
 * @param string $mensagem   Texto do alerta
 */
function alerta_salvar(int $clinica_id, string $tipo, string $de_numero, string $mensagem): int {
    $pdo = db();
    alertas_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        'INSERT INTO alertas_internos (clinica_id, tipo, de_numero, mensagem)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$clinica_id, $tipo, $de_numero, $mensagem]);
    return (int) $pdo->lastInsertId();
}

/**
 * Retorna alertas não lidos de uma clínica.
 */
function alertas_pendentes(int $clinica_id): array {
    $pdo = db();
    alertas_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        'SELECT id, tipo, de_numero, mensagem, created_at
         FROM alertas_internos
         WHERE clinica_id = ? AND lido = 0
         ORDER BY created_at DESC
         LIMIT 50'
    );
    $stmt->execute([$clinica_id]);
    return $stmt->fetchAll();
}

/**
 * Conta alertas não lidos.
 */
function alertas_count(int $clinica_id): int {
    $pdo = db();
    alertas_ensure_schema($pdo);
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM alertas_internos WHERE clinica_id = ? AND lido = 0'
    );
    $stmt->execute([$clinica_id]);
    return (int) $stmt->fetchColumn();
}

/**
 * Marca alertas como lidos.
 *
 * @param int        $clinica_id
 * @param int[]|null $ids   null = todos os não lidos
 */
function alertas_marcar_lidos(int $clinica_id, ?array $ids = null): void {
    $pdo = db();
    alertas_ensure_schema($pdo);
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        $pdo->prepare(
            "UPDATE alertas_internos SET lido = 1 WHERE clinica_id = ? AND id IN ($in)"
        )->execute([$clinica_id]);
    } else {
        $pdo->prepare(
            'UPDATE alertas_internos SET lido = 1 WHERE clinica_id = ?'
        )->execute([$clinica_id]);
    }
}
