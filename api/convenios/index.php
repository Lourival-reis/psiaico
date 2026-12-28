<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

// ── Migration idempotente: garante colunas novas em ambos os schemas ──────────
_convenios_ensure_columns($pdo);

function _convenios_ensure_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    foreach (['condicoes_acesso', 'convenios'] as $tbl) {
        foreach ([
            'data_vencimento_contrato' => 'DATE NULL',
            'fone_whatsapp'            => 'VARCHAR(20) NULL',
        ] as $col => $def) {
            try {
                $r = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$tbl}' AND COLUMN_NAME='{$col}'");
                if ((int)$r->fetchColumn() === 0) {
                    $pdo->exec("ALTER TABLE {$tbl} ADD COLUMN {$col} {$def}");
                }
            } catch (Throwable $e) {
                // Tabela pode não existir neste schema — ignora
            }
        }
    }
}

if ($method === 'GET') {
    // v2: condicoes_acesso   v1: convenios
    $ativo_filter = isset($_GET['ativo']) ? ' AND ativo = ?' : '';
    $ativo_param  = isset($_GET['ativo']) ? [(int)$_GET['ativo']] : [];

    try {
        $stmt = $pdo->prepare(
            "SELECT id, nome, tipo, apelidos, codigo_link, forma_cobranca,
                    exige_autorizacao, instrucoes_agente, encaminhamento, ativo,
                    data_vencimento_contrato, fone_whatsapp
             FROM condicoes_acesso
             WHERE clinica_id = ?{$ativo_filter}
             ORDER BY nome"
        );
        $stmt->execute(array_merge([$clinica_id], $ativo_param));
    } catch (Throwable $e) {
        // v1 fallback: convenios
        $stmt = $pdo->prepare(
            "SELECT * FROM convenios WHERE clinica_id = ?{$ativo_filter} ORDER BY nome"
        );
        $stmt->execute(array_merge([$clinica_id], $ativo_param));
    }

    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['apelidos'] = !empty($r['apelidos']) ? json_decode($r['apelidos'], true) : [];
    }
    json_ok($rows);
}

if ($method === 'POST') {
    auth_role('admin');
    $b     = body();
    $erros = [];
    if (empty($b['nome']))           $erros['nome']           = 'Obrigatório';
    if (empty($b['forma_cobranca'])) $erros['forma_cobranca'] = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $apelidos = isset($b['apelidos']) && is_array($b['apelidos'])
        ? json_encode($b['apelidos'], JSON_UNESCAPED_UNICODE)
        : null;

    // v2: condicoes_acesso; v1 fallback: convenios
    $table = 'condicoes_acesso';
    try {
        $pdo->query('SELECT 1 FROM condicoes_acesso LIMIT 0');
    } catch (Throwable $e) {
        $table = 'convenios';
    }

    if ($table === 'condicoes_acesso') {
        // v2: forma_cobranca muda 'convenio_paga_clinica' → 'terceiro_paga_clinica'
        $fc = $b['forma_cobranca'];
        if ($fc === 'convenio_paga_clinica') $fc = 'terceiro_paga_clinica';
        $tipo = $b['tipo'] ?? ($b['categoria'] === 'plano_saude' ? 'convenio' : ($b['categoria'] ?? 'outro'));

        $stmt = $pdo->prepare(
            'INSERT INTO condicoes_acesso
                (clinica_id, tipo, nome, apelidos, codigo_link, forma_cobranca, exige_autorizacao,
                 limite_sessoes_periodo, periodo_limite, prazo_pagamento_dias,
                 instrucoes_agente, encaminhamento,
                 data_vencimento_contrato, fone_whatsapp)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $clinica_id,
            $tipo,
            trim($b['nome']),
            $apelidos,
            $b['codigo_link']            ?? null,
            $fc,
            isset($b['exige_autorizacao']) ? (int)(bool)$b['exige_autorizacao'] : 0,
            $b['limite_sessoes_periodo'] ?? null,
            $b['periodo_limite']         ?? null,
            $b['prazo_pagamento_dias']   ?? null,
            $b['instrucoes_agente']      ?? null,
            $b['encaminhamento']         ?? 'agente',
            $b['data_vencimento_contrato'] ?? null,
            $b['fone_whatsapp']            ?? null,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO convenios
                (clinica_id, nome, apelidos, codigo_link, categoria, forma_cobranca, exige_autorizacao,
                 limite_sessoes_periodo, periodo_limite, prazo_pagamento_dias,
                 instrucoes_agente, encaminhamento,
                 data_vencimento_contrato, fone_whatsapp)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $clinica_id,
            trim($b['nome']),
            $apelidos,
            $b['codigo_link']            ?? null,
            $b['categoria']              ?? 'outro',
            $b['forma_cobranca'],
            isset($b['exige_autorizacao']) ? (int)(bool)$b['exige_autorizacao'] : 0,
            $b['limite_sessoes_periodo'] ?? null,
            $b['periodo_limite']         ?? null,
            $b['prazo_pagamento_dias']   ?? null,
            $b['instrucoes_agente']      ?? null,
            $b['encaminhamento']         ?? 'agente',
            $b['data_vencimento_contrato'] ?? null,
            $b['fone_whatsapp']            ?? null,
        ]);
    }

    $new_id = $pdo->lastInsertId();
    $novo   = $pdo->query("SELECT * FROM {$table} WHERE id = {$new_id}")->fetch();
    $novo['apelidos'] = $novo['apelidos'] ? json_decode($novo['apelidos'], true) : [];
    auditar((string)$payload['sub'], 'criar', $table, $new_id, null, $novo, $clinica_id);
    json_ok($novo, 201);
}

json_error('Método não permitido.', 405);
