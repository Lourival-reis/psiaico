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
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

// ── Detectar schema v2 (condicoes_acesso) ou v1 (convenios) ─────────────────
$usando_v2 = false;
try {
    $pdo->query('SELECT 1 FROM condicoes_acesso LIMIT 0');
    $usando_v2 = true;
} catch (Throwable $e) {
    $usando_v2 = false;
}

// Migration idempotente: garante colunas novas
foreach (['condicoes_acesso', 'convenios'] as $_tbl) {
    foreach (['data_vencimento_contrato' => 'DATE NULL', 'fone_whatsapp' => 'VARCHAR(20) NULL'] as $_col => $_def) {
        try {
            $r = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$_tbl}' AND COLUMN_NAME='{$_col}'");
            if ((int)$r->fetchColumn() === 0) $pdo->exec("ALTER TABLE {$_tbl} ADD COLUMN {$_col} {$_def}");
        } catch (Throwable $e) {}
    }
}

$table = $usando_v2 ? 'condicoes_acesso' : 'convenios';
$stmt  = $pdo->prepare("SELECT * FROM {$table} WHERE id = ? AND clinica_id = ?");
$stmt->execute([$id, $clinica_id]);
$conv = $stmt->fetch();

if (!$conv) json_error('Convênio não encontrado.', 404);
$conv['apelidos'] = !empty($conv['apelidos']) ? json_decode($conv['apelidos'], true) : [];

// ── Helpers ──────────────────────────────────────────────────────────────────

function _get_valores(PDO $pdo, int $id, int $clinica_id, bool $v2): array {
    if ($v2) {
        try {
            $stmt = $pdo->prepare(
                'SELECT of2.id, sv.id AS tipo_id, sv.nome AS tipo_nome,
                        of2.valor_paciente,
                        of2.valor_terceiro AS valor_convenio,
                        of2.percentual_repasse
                 FROM ofertas of2
                 JOIN servicos sv ON sv.id = of2.servico_id
                 WHERE of2.condicao_id = ? AND of2.clinica_id = ? AND of2.ativo = 1
                   AND of2.psicologa_id IS NULL
                 ORDER BY sv.nome'
            );
            $stmt->execute([$id, $clinica_id]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {}
    }

    // v1 fallback
    try {
        $stmt = $pdo->prepare(
            'SELECT cv.tipo_id, ta.nome AS tipo_nome,
                    cv.valor_paciente, cv.valor_convenio,
                    cv.percentual_repasse_psicologa AS percentual_repasse
             FROM convenio_valores cv
             JOIN tipos_atendimento ta ON ta.id = cv.tipo_id
             WHERE cv.convenio_id = ?
             ORDER BY ta.nome'
        );
        $stmt->execute([$id]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function _get_psicologas_vinculadas(PDO $pdo, int $id, bool $v2): array {
    if ($v2) {
        try {
            $stmt = $pdo->prepare(
                'SELECT p.id, p.nome_exibicao, p.crp
                 FROM psicologa_condicoes pc
                 JOIN psicologas p ON p.id = pc.psicologa_id
                 WHERE pc.condicao_id = ? AND p.ativo = 1
                 ORDER BY p.nome_exibicao'
            );
            $stmt->execute([$id]);
            return $stmt->fetchAll();
        } catch (Throwable $e) {}
    }

    // v1 fallback
    try {
        $stmt = $pdo->prepare(
            'SELECT p.id, p.nome_exibicao, p.crp
             FROM psicologa_convenios pc
             JOIN psicologas p ON p.id = pc.psicologa_id
             WHERE pc.convenio_id = ? AND p.ativo = 1
             ORDER BY p.nome_exibicao'
        );
        $stmt->execute([$id]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

// ── GET ──────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    $conv['convenio_valores']    = _get_valores($pdo, $id, $clinica_id, $usando_v2);
    $conv['psicologa_convenios'] = _get_psicologas_vinculadas($pdo, $id, $usando_v2);
    json_ok($conv);
}

// ── PUT ──────────────────────────────────────────────────────────────────────
if ($method === 'PUT') {
    auth_role('admin');
    $b    = body();
    $antes = $conv;

    // Campos básicos permitidos em ambos os schemas
    $comuns = [
        'nome', 'codigo_link', 'forma_cobranca', 'exige_autorizacao',
        'limite_sessoes_periodo', 'periodo_limite', 'prazo_pagamento_dias',
        'instrucoes_agente', 'encaminhamento', 'ativo',
        'data_vencimento_contrato', 'fone_whatsapp',
    ];
    // Campos exclusivos de v2
    $v2_extras = ['tipo', 'apresentacao', 'exige_elegibilidade', 'padrao', 'ordem_apresentacao'];
    // Aceita 'categoria' como alias de 'tipo'
    if (array_key_exists('categoria', $b) && !array_key_exists('tipo', $b)) {
        $b['tipo'] = $b['categoria'];
    }

    $bools   = ['exige_autorizacao', 'exige_elegibilidade', 'ativo', 'padrao'];
    $campos  = [];
    $params  = [];
    $permitidos = $usando_v2 ? array_merge($comuns, $v2_extras) : $comuns;

    foreach ($permitidos as $c) {
        if (array_key_exists($c, $b)) {
            $campos[] = "$c = ?";
            $params[] = in_array($c, $bools) ? (int)(bool)$b[$c] : ($b[$c] === '' ? null : $b[$c]);
        }
    }
    if (array_key_exists('apelidos', $b)) {
        $campos[] = 'apelidos = ?';
        $params[] = is_array($b['apelidos'])
            ? json_encode($b['apelidos'], JSON_UNESCAPED_UNICODE)
            : null;
    }

    if ($campos) {
        $params[] = $id;
        $params[] = $clinica_id;
        $pdo->prepare("UPDATE {$table} SET " . implode(', ', $campos) . ' WHERE id = ? AND clinica_id = ?')
            ->execute($params);
    }

    // ── Preços (valores por tipo/serviço) ────────────────────────────────────
    if (isset($b['valores']) && is_array($b['valores'])) {
        foreach ($b['valores'] as $v) {
            $tipo_id = (int)($v['tipo_id'] ?? 0);
            if (!$tipo_id) continue;
            $vp = (float)($v['valor_paciente'] ?? 0);
            $vc = (float)($v['valor_convenio'] ?? 0);

            if ($usando_v2) {
                // Tenta UPDATE na oferta genérica (psicologa_id IS NULL)
                $upd = $pdo->prepare(
                    'UPDATE ofertas SET valor_paciente = ?, valor_terceiro = ?
                     WHERE condicao_id = ? AND servico_id = ? AND clinica_id = ? AND psicologa_id IS NULL'
                );
                $upd->execute([$vp, $vc, $id, $tipo_id, $clinica_id]);

                // Se não existia oferta, tenta criar buscando um formato_id disponível
                if ($upd->rowCount() === 0) {
                    $fmtRow = $pdo->prepare(
                        'SELECT formato_id FROM ofertas WHERE servico_id = ? AND clinica_id = ? AND ativo = 1 LIMIT 1'
                    );
                    $fmtRow->execute([$tipo_id, $clinica_id]);
                    $fmt = $fmtRow->fetchColumn();

                    if (!$fmt) {
                        $fmtRow2 = $pdo->prepare('SELECT id FROM formatos WHERE clinica_id = ? LIMIT 1');
                        $fmtRow2->execute([$clinica_id]);
                        $fmt = $fmtRow2->fetchColumn();
                    }

                    if ($fmt) {
                        try {
                            $pdo->prepare(
                                'INSERT INTO ofertas
                                   (clinica_id, servico_id, condicao_id, formato_id, modalidade,
                                    valor_paciente, valor_terceiro, unidade_cobranca, ativo)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
                            )->execute([$clinica_id, $tipo_id, $id, $fmt, 'ambas', $vp, $vc, 'sessao']);
                        } catch (Throwable $e) {}
                    }
                }
            } else {
                // v1: UPSERT em convenio_valores
                $pdo->prepare(
                    'INSERT INTO convenio_valores (convenio_id, tipo_id, valor_paciente, valor_convenio)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       valor_paciente = VALUES(valor_paciente),
                       valor_convenio = VALUES(valor_convenio)'
                )->execute([$id, $tipo_id, $vp, $vc]);
            }
        }
    }

    // ── Sincronizar profissionais vinculadas ─────────────────────────────────
    if (isset($b['psicologa_ids']) && is_array($b['psicologa_ids'])) {
        $novos_ids = array_values(array_unique(array_map('intval', $b['psicologa_ids'])));

        if ($usando_v2) {
            $cur = $pdo->prepare('SELECT psicologa_id FROM psicologa_condicoes WHERE condicao_id = ?');
            $cur->execute([$id]);
            $atuais = array_map('intval', array_column($cur->fetchAll(), 'psicologa_id'));

            foreach (array_diff($atuais, $novos_ids) as $pid) {
                $pdo->prepare('DELETE FROM psicologa_condicoes WHERE condicao_id = ? AND psicologa_id = ?')
                    ->execute([$id, $pid]);
            }
            foreach (array_diff($novos_ids, $atuais) as $pid) {
                try {
                    $pdo->prepare('INSERT IGNORE INTO psicologa_condicoes (condicao_id, psicologa_id) VALUES (?, ?)')
                        ->execute([$id, $pid]);
                } catch (Throwable $e) {}
            }
        } else {
            $cur = $pdo->prepare('SELECT psicologa_id FROM psicologa_convenios WHERE convenio_id = ?');
            $cur->execute([$id]);
            $atuais = array_map('intval', array_column($cur->fetchAll(), 'psicologa_id'));

            foreach (array_diff($atuais, $novos_ids) as $pid) {
                $pdo->prepare('DELETE FROM psicologa_convenios WHERE convenio_id = ? AND psicologa_id = ?')
                    ->execute([$id, $pid]);
            }
            foreach (array_diff($novos_ids, $atuais) as $pid) {
                try {
                    $pdo->prepare('INSERT IGNORE INTO psicologa_convenios (convenio_id, psicologa_id) VALUES (?, ?)')
                        ->execute([$id, $pid]);
                } catch (Throwable $e) {}
            }
        }
    }

    $depois = $pdo->query("SELECT * FROM {$table} WHERE id = {$id}")->fetch();
    $depois['apelidos']           = $depois['apelidos'] ? json_decode($depois['apelidos'], true) : [];
    $depois['convenio_valores']   = _get_valores($pdo, $id, $clinica_id, $usando_v2);
    $depois['psicologa_convenios']= _get_psicologas_vinculadas($pdo, $id, $usando_v2);
    auditar((string)$payload['sub'], 'atualizar', $table, $id, $antes, $depois, $clinica_id);
    json_ok($depois);
}

// ── DELETE ───────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    auth_role('admin');
    $pdo->prepare("UPDATE {$table} SET ativo = 0 WHERE id = ? AND clinica_id = ?")
        ->execute([$id, $clinica_id]);
    auditar((string)$payload['sub'], 'inativar', $table, $id, $conv, null, $clinica_id);
    json_ok(['inativado' => true]);
}

json_error('Método não permitido.', 405);
