<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/../../includes/nomes.php';
require_once __DIR__ . '/../../includes/disponibilidade.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$id         = (int)($_GET['id'] ?? 0);
$pdo        = db();
$clinica_id = clinica_id($payload);

if (!$id) json_error('ID inválido.', 400);

$stmt = $pdo->prepare(
    'SELECT s.* FROM sessoes s
     JOIN pacientes p ON p.id = s.paciente_id AND p.clinica_id = ?
     WHERE s.id = ?'
);
$stmt->execute([$clinica_id, $id]);
$ses = $stmt->fetch();
if (!$ses) json_error('Sessão não encontrada.', 404);

if ($method === 'GET') {
    // Enrich with related data
    $stmtP = $pdo->prepare('SELECT * FROM pacientes WHERE id = ?');
    $stmtP->execute([$ses['paciente_id']]);
    $pac = $stmtP->fetch();

    $stmtPsi = $pdo->prepare('SELECT id, nome_exibicao, crp FROM psicologas WHERE id = ?');
    $stmtPsi->execute([$ses['psicologa_id']]);

    // v2: tipo vem via contratos→ofertas→servicos/formatos
    $stmtT2 = $pdo->prepare(
        'SELECT sv.id, sv.nome, fe.duracao_min
         FROM sessoes s2
         JOIN contratos co ON co.id = s2.contrato_id
         JOIN ofertas of2  ON of2.id = co.oferta_id
         JOIN servicos sv  ON sv.id  = of2.servico_id
         JOIN formatos fm  ON fm.id  = of2.formato_id
         JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = s2.etapa_ordem
         WHERE s2.id = ?'
    );
    $stmtT2->execute([$id]);

    // v2: nome do usuário que criou a sessão
    $criado_por_nome = null;
    if (!empty($ses['criado_por_usuario_id'])) {
        $stmtU = $pdo->prepare('SELECT nome FROM usuarios WHERE id = ?');
        $stmtU->execute([$ses['criado_por_usuario_id']]);
        $criado_por_nome = $stmtU->fetchColumn() ?: null;
    }

    $result = $ses;
    $result['paciente']          = $pac ? paciente_para_painel($pac, $payload['perfil']) : null;
    $result['psicologa']         = $stmtPsi->fetch();
    $result['tipo']              = $stmtT2->fetch() ?: null;
    $result['criado_por_nome']   = $criado_por_nome;
    json_ok($result);
}

if ($method === 'PUT') {
    $b     = body();
    $antes = $ses;

    // Remarcar série: altera hora (e opcionalmente dia da semana) de todas as sessões futuras da série
    if (!empty($b['remarcar_serie']) && !empty($ses['contrato_id'])) {
        $nova_hora = $b['nova_hora'] ?? null;
        if (!$nova_hora || !preg_match('/^\d{2}:\d{2}$/', $nova_hora)) {
            json_error('Nova hora inválida.', 422);
        }
        [$h, $m] = explode(':', $nova_hora);
        $h = (int)$h; $m = (int)$m;
        if ($h < 0 || $h > 23 || $m < 0 || $m > 59) {
            json_error('Nova hora inválida.', 422);
        }

        $novo_dia = isset($b['novo_dia_semana']) ? (int)$b['novo_dia_semana'] : null;

        // Derive durations from current session
        $ini_dt        = new DateTime($ses['inicio']);
        $fim_dt        = new DateTime($ses['fim']);
        $ocup_dt       = new DateTime($ses['ocupado_ate']);
        $duracao_min   = (int)(($fim_dt->getTimestamp() - $ini_dt->getTimestamp()) / 60);
        $intervalo_min = (int)(($ocup_dt->getTimestamp() - $fim_dt->getTimestamp()) / 60);
        if ($duracao_min <= 0)  $duracao_min   = 50;
        if ($intervalo_min < 0) $intervalo_min = 0;

        // Fetch all non-terminal future sessions of the same contract (including current)
        $stmtSr = $pdo->prepare(
            "SELECT id, inicio, psicologa_id, google_event_id, google_psi_event_id FROM sessoes
             WHERE contrato_id = ?
               AND DATE(inicio) >= CURDATE()
               AND status NOT IN ('realizada','falta','cancelada_paciente',
                                  'cancelada_paciente_tardio','cancelada_clinica','expirada')
             ORDER BY inicio ASC"
        );
        $stmtSr->execute([$ses['contrato_id']]);
        $sessoes_serie = $stmtSr->fetchAll();

        $remarcadas = 0;
        $conflitos  = 0;
        $stmtUpd = $pdo->prepare(
            'UPDATE sessoes SET inicio = ?, fim = ?, ocupado_ate = ? WHERE id = ?'
        );
        foreach ($sessoes_serie as $sr) {
            $novo_ini = new DateTime($sr['inicio']);
            // Apply day offset if requested
            if ($novo_dia !== null) {
                $dia_atual   = (int)$novo_ini->format('w'); // 0=sun, 6=sat
                $offset_dias = $novo_dia - $dia_atual;
                if ($offset_dias < 0) $offset_dias += 7;
                if ($offset_dias > 0) $novo_ini->modify("+{$offset_dias} days");
            }
            // Apply new time
            $novo_ini->setTime($h, $m, 0);
            $novo_fim  = clone $novo_ini;
            $novo_fim->modify("+{$duracao_min} minutes");
            $novo_ocup = clone $novo_fim;
            $novo_ocup->modify("+{$intervalo_min} minutes");

            // Feriado check — conta como conflito
            if (verificar_feriado($novo_ini, $clinica_id, $pdo)) {
                $conflitos++;
                continue;
            }

            // Conflict check (exclude this session)
            if (verificar_conflito_sessao(
                (int)$sr['psicologa_id'], $novo_ini, $novo_fim, $intervalo_min, (int)$sr['id']
            )) {
                $conflitos++;
                continue;
            }

            $stmtUpd->execute([
                $novo_ini->format('Y-m-d H:i:s'),
                $novo_fim->format('Y-m-d H:i:s'),
                $novo_ocup->format('Y-m-d H:i:s'),
                (int)$sr['id'],
            ]);
            $remarcadas++;

            // Atualiza evento no Google Calendar da série
            try {
                require_once __DIR__ . '/../../includes/google_calendar.php';
                require_once __DIR__ . '/../../includes/google_calendar_psicologa.php';
                if (!empty($sr['google_event_id'])) {
                    google_atualizar_evento($sr['google_event_id'], $novo_ini->format('Y-m-d H:i:s'), $novo_fim->format('Y-m-d H:i:s'), $clinica_id, $pdo);
                }
                if (!empty($sr['google_psi_event_id'])) {
                    psi_google_atualizar_evento($sr['google_psi_event_id'], $novo_ini->format('Y-m-d H:i:s'), $novo_fim->format('Y-m-d H:i:s'), (int)$sr['psicologa_id'], $clinica_id, $pdo);
                }
            } catch (Throwable $e) {
                error_log('[Google Calendar serie reschedule] ' . $e->getMessage());
            }
        }

        auditar((string)$payload['sub'], 'remarcar_serie', 'sessoes', $ses['contrato_id'], $antes, [
            'nova_hora'          => $nova_hora,
            'novo_dia_semana'    => $novo_dia,
            '_serie_remarcadas'  => $remarcadas,
            '_serie_conflitos'   => $conflitos,
        ], $clinica_id);

        json_ok(['_serie_remarcadas' => $remarcadas, '_serie_conflitos' => $conflitos]);
    }

    // Sessões finalizadas são somente-leitura
    $status_final = ['realizada', 'falta', 'cancelada_paciente', 'cancelada_paciente_tardio', 'cancelada_clinica', 'expirada'];
    if (in_array($ses['status'], $status_final, true)) {
        json_error('Sessão já finalizada e não pode ser alterada.', 409);
    }

    $campos = [];
    $params = [];

    // Allow status update — v2 has cancelada_paciente_tardio status too
    $statuses_validos = ['agendada', 'confirmada', 'realizada', 'falta',
                         'cancelada_paciente', 'cancelada_paciente_tardio',
                         'cancelada_clinica', 'pendente_aprovacao'];
    if (array_key_exists('status', $b)) {
        if (!in_array($b['status'], $statuses_validos, true)) {
            json_error('Status inválido.', 422);
        }
        $campos[] = 'status = ?';
        $params[] = $b['status'];

        // Handle cancellation
        $status_cancelado = in_array($b['status'], ['cancelada_paciente', 'cancelada_paciente_tardio', 'cancelada_clinica'], true);
        if ($status_cancelado) {
            $campos[] = 'cancelada_em = NOW()';
            // v2: cancelada_por é ENUM, mapeia o status para o valor
            $cancelada_por = str_starts_with($b['status'], 'cancelada_paciente') ? 'paciente' : 'clinica';
            $campos[] = 'cancelada_por = ?';
            $params[] = $cancelada_por;
            if (!empty($b['motivo_cancelamento'])) {
                $campos[] = 'motivo_cancelamento = ?';
                $params[] = $b['motivo_cancelamento'];
            }
        }
    }

    // Allow remarcar (change inicio/fim)
    if (!empty($b['inicio'])) {
        // v2: duracao vem via contratos→ofertas→formatos→formato_etapas
        $stmtT = $pdo->prepare(
            'SELECT fe.duracao_min, fe.intervalo_apos_min
             FROM sessoes s2
             JOIN contratos co ON co.id = s2.contrato_id
             JOIN ofertas of2  ON of2.id = co.oferta_id
             JOIN formatos fm  ON fm.id  = of2.formato_id
             JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = s2.etapa_ordem
             WHERE s2.id = ?'
        );
        $stmtT->execute([$id]);
        $tipo = $stmtT->fetch() ?: ['duracao_min' => 50, 'intervalo_apos_min' => 10];

        $novo_inicio = new DateTime($b['inicio']);
        $novo_fim    = clone $novo_inicio;
        $novo_fim->modify('+' . (int)$tipo['duracao_min'] . ' minutes');

        // fim override
        if (!empty($b['fim'])) {
            $novo_fim = new DateTime($b['fim']);
        }

        // Conflict check (exclude current session)
        if (verificar_conflito_sessao(
            (int)$ses['psicologa_id'],
            $novo_inicio,
            $novo_fim,
            (int)$tipo['intervalo_apos_min'],
            $id
        )) {
            json_error('Conflito de horário: psicóloga já possui sessão neste período.', 409);
        }

        $novo_ocupado_ate = clone $novo_fim;
        $novo_ocupado_ate->modify('+' . (int)$tipo['intervalo_apos_min'] . ' minutes');

        $campos[] = 'inicio = ?';
        $params[] = $novo_inicio->format('Y-m-d H:i:s');
        $campos[] = 'fim = ?';
        $params[] = $novo_fim->format('Y-m-d H:i:s');
        $campos[] = 'ocupado_ate = ?';
        $params[] = $novo_ocupado_ate->format('Y-m-d H:i:s');
    }

    // numero_autorizacao
    if (array_key_exists('numero_autorizacao', $b)) {
        $campos[] = 'numero_autorizacao = ?';
        $params[] = $b['numero_autorizacao'] ?: null;
    }

    // ── Campos financeiros ────────────────────────────────────────────────────
    // Detecta nome da coluna de valor de terceiro/convênio (v2=valor_terceiro, v1=valor_convenio)
    static $col_valor_terceiro = null;
    if ($col_valor_terceiro === null) {
        try {
            $r = $pdo->query(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sessoes' AND COLUMN_NAME = 'valor_terceiro'"
            );
            $col_valor_terceiro = (int)$r->fetchColumn() > 0 ? 'valor_terceiro' : 'valor_convenio';
        } catch (Throwable $e) { $col_valor_terceiro = 'valor_terceiro'; }
    }

    if (array_key_exists('valor_paciente', $b)) {
        $campos[] = 'valor_paciente = ?';
        $params[] = (float)$b['valor_paciente'];
    }
    if (array_key_exists('valor_terceiro', $b)) {
        $campos[] = "{$col_valor_terceiro} = ?";
        $params[] = (float)$b['valor_terceiro'];
    }

    if (!$campos) json_error('Nenhum campo para atualizar.', 400);
    // clinica_id já verificado no fetch inicial via JOIN — atualiza apenas pelo id
    $params[] = $id;

    $pdo->prepare('UPDATE sessoes SET ' . implode(', ', $campos) . ' WHERE id = ?')
        ->execute($params);

    $stmtD = $pdo->prepare('SELECT * FROM sessoes WHERE id = ?');
    $stmtD->execute([$id]);
    $depois = $stmtD->fetch();
    auditar((string)$payload['sub'], 'atualizar', 'sessoes', $id, $antes, $depois, $clinica_id);

    // ── Replicar valores para toda a série ───────────────────────────────────
    if (!empty($b['aplicar_serie']) && !empty($ses['contrato_id'])
        && (array_key_exists('valor_paciente', $b) || array_key_exists('valor_terceiro', $b))) {
        $campos_serie = [];
        $params_serie = [];
        if (array_key_exists('valor_paciente', $b)) {
            $campos_serie[] = 'valor_paciente = ?';
            $params_serie[] = (float)$b['valor_paciente'];
        }
        if (array_key_exists('valor_terceiro', $b)) {
            $campos_serie[] = "{$col_valor_terceiro} = ?";
            $params_serie[] = (float)$b['valor_terceiro'];
        }
        $params_serie[] = $ses['contrato_id'];
        $params_serie[] = $id;
        try {
            $pdo->prepare(
                "UPDATE sessoes SET " . implode(', ', $campos_serie) . "
                 WHERE contrato_id = ? AND id != ?
                   AND status NOT IN ('realizada','falta','cancelada_paciente',
                                      'cancelada_paciente_tardio','cancelada_clinica','expirada')"
            )->execute($params_serie);
        } catch (Throwable $e) {
            error_log('[sessoes item] aplicar_serie erro: ' . $e->getMessage());
        }
    }

    // ── Registrar pagamento em cobrancas (v2) quando status = realizada ──────
    $status_novo_fin = $b['status'] ?? null;
    if ($status_novo_fin === 'realizada' && !empty($b['pago_em'])) {
        try {
            $pdo->query('SELECT 1 FROM contratos LIMIT 0'); // confirma v2
            $vp_fin   = isset($b['valor_paciente']) ? (float)$b['valor_paciente'] : ((float)($depois['valor_paciente'] ?? 0));
            $vt_fin   = isset($b['valor_terceiro']) ? (float)$b['valor_terceiro'] : ((float)($depois[$col_valor_terceiro] ?? 0));
            $val_pago = $vp_fin + $vt_fin;
            $forma    = $b['forma_pagamento'] ?? 'outro';
            $pago_em  = $b['pago_em'];
            $venc     = substr($ses['inicio'], 0, 10);

            $existing = $pdo->prepare('SELECT id FROM cobrancas WHERE sessao_id = ? AND clinica_id = ?');
            $existing->execute([$id, $clinica_id]);
            $cob_id = $existing->fetchColumn();

            if ($cob_id) {
                $pdo->prepare(
                    "UPDATE cobrancas SET status = 'paga', pago_em = ?, metodo = ?,
                                         forma_pagamento = ?, validacao = 'manual' WHERE id = ?"
                )->execute([$pago_em, $forma, $forma, $cob_id]);
            } else {
                $pdo->prepare(
                    "INSERT INTO cobrancas
                       (clinica_id, sessao_id, pagador, valor, vencimento, status,
                        metodo, forma_pagamento, pago_em, validacao)
                     VALUES (?, ?, 'paciente', ?, ?, 'paga', ?, ?, ?, 'manual')"
                )->execute([$clinica_id, $id, $val_pago, $venc, $forma, $forma, $pago_em]);
            }
        } catch (Throwable $e) {
            // cobrancas não existe em v1 — ignora silenciosamente
        }
    }

    // Remarcamento: atualiza eventos no Google Calendar
    if (!empty($b['inicio'])) {
        require_once __DIR__ . '/../../includes/google_calendar.php';
        require_once __DIR__ . '/../../includes/google_calendar_psicologa.php';
        try {
            if (!empty($antes['google_event_id'])) {
                google_atualizar_evento(
                    $antes['google_event_id'],
                    $novo_inicio->format('Y-m-d H:i:s'),
                    $novo_fim->format('Y-m-d H:i:s'),
                    $clinica_id,
                    $pdo
                );
            }
            if (!empty($antes['google_psi_event_id'])) {
                psi_google_atualizar_evento(
                    $antes['google_psi_event_id'],
                    $novo_inicio->format('Y-m-d H:i:s'),
                    $novo_fim->format('Y-m-d H:i:s'),
                    (int)$ses['psicologa_id'],
                    $clinica_id,
                    $pdo
                );
            }
        } catch (Throwable $e) {
            error_log('[Google Calendar reschedule] ' . $e->getMessage());
        }
    }

    // Cancelamento: remove eventos do Google Calendar
    $status_novo = $b['status'] ?? null;
    if (in_array($status_novo, ['cancelada_paciente', 'cancelada_paciente_tardio', 'cancelada_clinica'], true)) {
        require_once __DIR__ . '/../../includes/google_calendar.php';
        require_once __DIR__ . '/../../includes/google_calendar_psicologa.php';
        try {
            // Calendário da clínica
            if (!empty($antes['google_event_id'])) {
                google_deletar_evento($antes['google_event_id'], $clinica_id, $pdo);
            }
            // Calendário pessoal da profissional
            if (!empty($antes['google_psi_event_id'])) {
                psi_google_deletar_evento(
                    $antes['google_psi_event_id'],
                    (int)$antes['psicologa_id'],
                    $clinica_id,
                    $pdo
                );
            }
        } catch (Throwable $e) {
            error_log('[Google Calendar cancel] ' . $e->getMessage());
        }
    }

    // Cancelamento em série: cancela todas as sessões futuras do mesmo contrato
    $serie_canceladas = 0;
    if (!empty($b['cancelar_serie']) && ($status_cancelado ?? false) && !empty($ses['contrato_id'])) {
        $cancelada_por_serie = str_starts_with($b['status'], 'cancelada_paciente') ? 'paciente' : 'clinica';
        $stmtSerie = $pdo->prepare(
            "UPDATE sessoes
             SET status = ?, cancelada_em = NOW(), cancelada_por = ?, motivo_cancelamento = ?
             WHERE contrato_id = ? AND id != ?
               AND inicio > NOW()
               AND status NOT IN ('realizada','falta','cancelada_paciente',
                                  'cancelada_paciente_tardio','cancelada_clinica','expirada')"
        );
        $stmtSerie->execute([
            $b['status'],
            $cancelada_por_serie,
            !empty($b['motivo_cancelamento']) ? $b['motivo_cancelamento'] : null,
            $ses['contrato_id'],
            $id,
        ]);
        $serie_canceladas = $stmtSerie->rowCount();
        // Remove eventos do Google Calendar das sessões canceladas em série
        if ($serie_canceladas > 0) {
            require_once __DIR__ . '/../../includes/google_calendar.php';
            require_once __DIR__ . '/../../includes/google_calendar_psicologa.php';
            try {
                $stmtGc = $pdo->prepare(
                    "SELECT id, google_event_id, google_psi_event_id, psicologa_id
                     FROM sessoes
                     WHERE contrato_id = ? AND id != ? AND inicio > NOW()
                       AND status = ?"
                );
                $stmtGc->execute([$ses['contrato_id'], $id, $b['status']]);
                foreach ($stmtGc->fetchAll() as $sc) {
                    if (!empty($sc['google_event_id'])) {
                        google_deletar_evento($sc['google_event_id'], $clinica_id, $pdo);
                    }
                    if (!empty($sc['google_psi_event_id'])) {
                        psi_google_deletar_evento(
                            $sc['google_psi_event_id'],
                            (int)$sc['psicologa_id'],
                            $clinica_id,
                            $pdo
                        );
                    }
                }
            } catch (Throwable $e) {
                error_log('[Google Calendar serie cancel] ' . $e->getMessage());
            }
        }
    }
    if ($serie_canceladas > 0) {
        $depois['_serie_canceladas'] = $serie_canceladas;
    }

    json_ok($depois);
}

json_error('Método não permitido.', 405);
