<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/../../includes/nomes.php';
require_once __DIR__ . '/../../includes/valores.php';
require_once __DIR__ . '/../../includes/disponibilidade.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

if ($method === 'GET') {
    // v2: sessoes.tipo_id foi removido — tipo vem via contratos→ofertas→servicos
    // Mantém compatibilidade de resposta JSON com v1 (tipo_nome, duracao_min via JOIN)
    $sql = "
        SELECT s.*,
               p.nome_registro, p.nome_social, p.apelido,
               ps.nome_exibicao AS psicologa_nome,
               sv.nome AS tipo_nome,
               fe.duracao_min
        FROM sessoes s
        JOIN pacientes p   ON p.id  = s.paciente_id AND p.clinica_id = ?
        JOIN psicologas ps ON ps.id = s.psicologa_id AND ps.clinica_id = ?
        JOIN contratos co  ON co.id = s.contrato_id
        JOIN ofertas of2   ON of2.id = co.oferta_id
        JOIN servicos sv   ON sv.id  = of2.servico_id
        JOIN formatos fm   ON fm.id  = of2.formato_id
        JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = s.etapa_ordem
        WHERE 1=1
    ";
    $params = [$clinica_id, $clinica_id];

    if (!empty($_GET['psicologa_id'])) {
        $sql   .= ' AND s.psicologa_id = ?';
        $params[] = (int)$_GET['psicologa_id'];
    }
    if (!empty($_GET['paciente_id'])) {
        $sql   .= ' AND s.paciente_id = ?';
        $params[] = (int)$_GET['paciente_id'];
    }
    if (!empty($_GET['status'])) {
        $sql   .= ' AND s.status = ?';
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['data_inicio'])) {
        $sql   .= ' AND DATE(s.inicio) >= ?';
        $params[] = $_GET['data_inicio'];
    }
    if (!empty($_GET['data_fim'])) {
        $sql   .= ' AND DATE(s.inicio) <= ?';
        $params[] = $_GET['data_fim'];
    }

    $sql .= ' ORDER BY s.inicio';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Add nome_exibicao to each row (uses nomes functions)
    foreach ($rows as &$r) {
        $r['paciente_nome_exibicao']    = nome_exibicao($r);
        $r['paciente_nome_tratamento']  = nome_tratamento($r);
        // Remove raw privacy fields
        unset($r['nome_registro'], $r['nome_social'], $r['apelido']);
    }

    json_ok($rows);
}

if ($method === 'POST') {
    $b     = body();

    // Compat v1: tipo_id/servico_id → resolve oferta_id antes da validação
    if (!empty($b['tipo_id']) && empty($b['oferta_id']) && empty($b['contrato_id'])) {
        $psicologa_resolve = (int)($b['psicologa_id'] ?? 0);
        $condicao_resolve  = !empty($b['convenio_id']) ? (int)$b['convenio_id'] : 0;
        try {
            $stmtOfl = $pdo->prepare(
                'SELECT of2.id FROM ofertas of2
                 JOIN servicos sv ON sv.id = of2.servico_id AND sv.ativo = 1
                 WHERE of2.clinica_id = ? AND of2.servico_id = ? AND of2.ativo = 1
                 ORDER BY (of2.psicologa_id = ?) DESC, (of2.condicao_id = ?) DESC, of2.id ASC
                 LIMIT 1'
            );
            $stmtOfl->execute([$clinica_id, (int)$b['tipo_id'], $psicologa_resolve, $condicao_resolve]);
            $rowOfl = $stmtOfl->fetch();
            if ($rowOfl) {
                $b['oferta_id'] = $rowOfl['id'];
            }
        } catch (Throwable $e) {
            // servicos/ofertas não existem (schema v1) — deixa validação abaixo rejeitar
        }
    }

    $erros = [];
    if (empty($b['paciente_id']))  $erros['paciente_id']  = 'Obrigatório';
    if (empty($b['psicologa_id'])) $erros['psicologa_id'] = 'Obrigatório';
    if (empty($b['modalidade']))   $erros['modalidade']    = 'Obrigatório';
    if (empty($b['inicio']))       $erros['inicio']        = 'Obrigatório';
    // v2: contrato_id obrigatório OU oferta_id para criar contrato avulso
    if (empty($b['contrato_id']) && empty($b['oferta_id'])) {
        $erros['contrato_id'] = 'Obrigatório (ou oferta_id para sessão avulsa)';
    }
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $paciente_id  = (int)$b['paciente_id'];
    $psicologa_id = (int)$b['psicologa_id'];
    $modalidade   = $b['modalidade'];
    $inicio_str   = $b['inicio'];
    $condicao_id  = !empty($b['convenio_id']) ? (int)$b['convenio_id'] : null; // compat: convenio_id → condicao_id

    // 2. Resolve contrato_id (cria contrato avulso se necessário)
    if (!empty($b['contrato_id'])) {
        $contrato_id = (int)$b['contrato_id'];
        $stmtCo = $pdo->prepare('SELECT co.*, of2.formato_id, fe.duracao_min, fe.intervalo_apos_min
            FROM contratos co
            JOIN ofertas of2 ON of2.id = co.oferta_id
            JOIN formatos fm ON fm.id = of2.formato_id
            JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
            WHERE co.id = ? AND co.clinica_id = ?');
        $stmtCo->execute([$contrato_id, $clinica_id]);
        $contrato = $stmtCo->fetch();
        if (!$contrato) json_error('Contrato não encontrado.', 422);
        $duracao_min   = (int)$contrato['duracao_min'];
        $intervalo_min = (int)$contrato['intervalo_apos_min'];
        $valor_paciente = 0;
        $valor_terceiro = 0;
    } else {
        // Cria contrato avulso on-the-fly a partir de oferta_id
        $oferta_id = (int)$b['oferta_id'];
        $stmtOf = $pdo->prepare('SELECT of2.*, fe.duracao_min, fe.intervalo_apos_min
            FROM ofertas of2
            JOIN formatos fm ON fm.id = of2.formato_id
            JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
            WHERE of2.id = ? AND of2.clinica_id = ? AND of2.ativo = 1');
        $stmtOf->execute([$oferta_id, $clinica_id]);
        $oferta = $stmtOf->fetch();
        if (!$oferta) json_error('Oferta não encontrada ou inativa.', 422);

        $duracao_min    = (int)$oferta['duracao_min'];
        $intervalo_min  = (int)$oferta['intervalo_apos_min'];
        $valor_paciente = (float)$oferta['valor_paciente'];
        $valor_terceiro = (float)$oferta['valor_terceiro'];

        $pdo->prepare(
            'INSERT INTO contratos
                (clinica_id, paciente_id, psicologa_id, oferta_id, tipo, modalidade, sala_id, data_inicio, status, origem)
             VALUES (?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, ?)'
        )->execute([
            $clinica_id, $paciente_id, $psicologa_id, $oferta_id, 'avulso',
            $modalidade, !empty($b['sala_id']) ? (int)$b['sala_id'] : null,
            'ativo', $b['origem'] ?? 'painel',
        ]);
        $contrato_id = (int)$pdo->lastInsertId();
    }

    // Operador pode sobrescrever os valores definidos na oferta no agendamento manual
    if (isset($b['valor_paciente'])) $valor_paciente = max(0, (float)$b['valor_paciente']);
    if (isset($b['valor_terceiro'])) $valor_terceiro  = max(0, (float)$b['valor_terceiro']);

    // 3. Calculate fim
    $inicio_dt = new DateTime($inicio_str);
    $fim_dt    = clone $inicio_dt;
    $fim_dt->modify("+{$duracao_min} minutes");
    $ocupado_ate = clone $fim_dt;
    $ocupado_ate->modify("+{$intervalo_min} minutes");

    // 4. Check conflicts
    if (verificar_conflito_sessao($psicologa_id, $inicio_dt, $fim_dt, $intervalo_min)) {
        $perfis_humanos = ['admin', 'recepcao'];
        $forcar = !empty($b['forcar']) && in_array($payload['perfil'], $perfis_humanos, true);
        if (!$forcar) {
            json_error('Conflito de horário: profissional já possui sessão neste período.', 409);
        }
    }

    // 5. Determine status
    $origem = $b['origem'] ?? 'painel';
    // Agendamentos pelo painel já entram como confirmados; WhatsApp/agente aguarda confirmação
    $status = ($origem === 'painel') ? 'confirmada' : 'agendada';

    // 6. Insert v2
    $sala_id = !empty($b['sala_id']) ? (int)$b['sala_id'] : null;
    $stmtI   = $pdo->prepare(
        'INSERT INTO sessoes
            (clinica_id, contrato_id, paciente_id, psicologa_id, sala_id, modalidade,
             inicio, fim, ocupado_ate, status, valor_paciente, valor_terceiro,
             origem, criado_por_usuario_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtI->execute([
        $clinica_id,
        $contrato_id,
        $paciente_id,
        $psicologa_id,
        $sala_id,
        $modalidade,
        $inicio_dt->format('Y-m-d H:i:s'),
        $fim_dt->format('Y-m-d H:i:s'),
        $ocupado_ate->format('Y-m-d H:i:s'),
        $status,
        $valor_paciente,
        $valor_terceiro,
        $origem,
        (int)$payload['sub'],
    ]);
    $newId = $pdo->lastInsertId();
    $nova  = $pdo->query("SELECT * FROM sessoes WHERE id = $newId")->fetch();

    // 9. Audit
    auditar((string)$payload['sub'], 'criar', 'sessoes', $newId, null, $nova, $clinica_id);

    // 10. Google Calendar + Meet
    require_once __DIR__ . '/../../includes/google_calendar.php';
    require_once __DIR__ . '/../../includes/google_calendar_psicologa.php';
    try {
        $stmtNm = $pdo->prepare('SELECT nome_exibicao FROM psicologas WHERE id = ?');
        $stmtNm->execute([$psicologa_id]);
        $psicologa_nome = $stmtNm->fetchColumn() ?: '';

        $stmtPac = $pdo->prepare('SELECT nome_registro, nome_social, email FROM pacientes WHERE id = ?');
        $stmtPac->execute([$paciente_id]);
        $pac_row       = $stmtPac->fetch();
        $paciente_nome = ($pac_row['nome_social'] ?: $pac_row['nome_registro']) ?? '';

        // Busca nome do serviço via contrato (v2: sessoes não tem tipo_id diretamente)
        $stmtSrv = $pdo->prepare(
            'SELECT sv.nome FROM contratos co
             JOIN ofertas of2 ON of2.id = co.oferta_id
             JOIN servicos sv ON sv.id  = of2.servico_id
             WHERE co.id = ?'
        );
        $stmtSrv->execute([$contrato_id]);
        $servico_nome = $stmtSrv->fetchColumn() ?: 'Sessão';

        // Calendário da clínica (Meet)
        $dados_evento = [
            'inicio'         => $inicio_dt->format('Y-m-d H:i:s'),
            'fim'            => $fim_dt->format('Y-m-d H:i:s'),
            'tipo_nome'      => $servico_nome,
            'psicologa_nome' => $psicologa_nome,
            'paciente_nome'  => $paciente_nome,
            'modalidade'     => $modalidade,
            'paciente_email' => $pac_row['email'] ?? null,
        ];
        $evento = google_criar_evento($dados_evento, $clinica_id, $pdo);
        if ($evento) {
            $pdo->prepare('UPDATE sessoes SET meet_link = ?, google_event_id = ? WHERE id = ?')
                ->execute([$evento['meet_link'], $evento['event_id'], $newId]);
            $nova['meet_link']       = $evento['meet_link'];
            $nova['google_event_id'] = $evento['event_id'];
        } else {
            error_log('[Google Calendar] google_criar_evento retornou null — clinica_id=' . $clinica_id);
        }

        // Calendário pessoal da profissional
        $psi_cfg = psi_google_config($psicologa_id, $pdo);
        if ($psi_cfg['sync_enabled'] && !empty($psi_cfg['refresh_token'])) {
            $psi_event_id = psi_google_criar_evento([
                'inicio'    => $inicio_dt->format('Y-m-d H:i:s'),
                'fim'       => $fim_dt->format('Y-m-d H:i:s'),
                'titulo'    => ($tipo['nome'] ?? 'Sessão') . ' — ' . $paciente_nome,
                'descricao' => 'Paciente: ' . $paciente_nome . "\nModalidade: " . $modalidade,
            ], $psicologa_id, $clinica_id, $pdo);
            if ($psi_event_id) {
                $pdo->prepare('UPDATE sessoes SET google_psi_event_id = ? WHERE id = ?')
                    ->execute([$psi_event_id, $newId]);
                $nova['google_psi_event_id'] = $psi_event_id;
            }
        }
    } catch (Throwable $e) {
        error_log('[Google Calendar] ' . $e->getMessage());
    }

    // 11. Recorrência — gera sessões subsequentes
    if (!empty($b['recorrencia']) && is_array($b['recorrencia'])) {
        $rec      = $b['recorrencia'];
        $rec_tipo = $rec['tipo'] ?? 'semanal';

        $data_fim_rec = !empty($rec['data_fim'])
            ? new DateTime($rec['data_fim'] . ' 23:59:59')
            : null;
        $data_max = clone $inicio_dt;
        $data_max->modify('+1 year');
        if (!$data_fim_rec || $data_fim_rec > $data_max) $data_fim_rec = $data_max;

        $todas_datas = [];

        if ($rec_tipo === '2x_semana') {
            $dia_a    = (int)$inicio_dt->format('w'); // 0=Dom … 6=Sáb
            $dia_b    = isset($rec['segundo_dia']) ? ((int)$rec['segundo_dia'] % 7) : ($dia_a + 3) % 7;
            $offset_b = $dia_b - $dia_a;
            if ($offset_b <= 0) $offset_b += 7;

            // Stream A: inicio +7, +14 …
            $cur = clone $inicio_dt;
            $cur->modify('+7 days');
            while ($cur <= $data_fim_rec && count($todas_datas) < 208) {
                $todas_datas[] = clone $cur;
                $cur->modify('+7 days');
            }
            // Stream B: inicio + offset_b, +7 …
            $cur = clone $inicio_dt;
            $cur->modify("+{$offset_b} days");
            while ($cur <= $data_fim_rec && count($todas_datas) < 208) {
                $todas_datas[] = clone $cur;
                $cur->modify('+7 days');
            }
            usort($todas_datas, fn($a, $b) => $a <=> $b);

        } else {
            $cur = clone $inicio_dt;
            while (count($todas_datas) < 104) {
                switch ($rec_tipo) {
                    case 'quinzenal': $cur->modify('+14 days'); break;
                    case 'mensal':    $cur->modify('+1 month'); break;
                    default:          $cur->modify('+7 days');  break;
                }
                if ($cur > $data_fim_rec) break;
                $todas_datas[] = clone $cur;
            }
        }

        $rec_criadas   = 0;
        $rec_conflitos = 0;
        $rec_feriados  = 0;

        foreach ($todas_datas as $dt) {
            if (verificar_feriado($dt, $clinica_id, $pdo)) {
                $rec_feriados++;
                continue;
            }
            $dt_fim  = clone $dt;
            $dt_fim->modify("+{$duracao_min} minutes");
            if (verificar_conflito_sessao($psicologa_id, $dt, $dt_fim, $intervalo_min)) {
                $rec_conflitos++;
                continue;
            }
            $dt_ocup = clone $dt_fim;
            $dt_ocup->modify("+{$intervalo_min} minutes");
            $stmtI->execute([
                $clinica_id, $contrato_id, $paciente_id, $psicologa_id, $sala_id, $modalidade,
                $dt->format('Y-m-d H:i:s'), $dt_fim->format('Y-m-d H:i:s'),
                $dt_ocup->format('Y-m-d H:i:s'),
                $status, $valor_paciente, $valor_terceiro, $origem, (int)$payload['sub'],
            ]);
            $rec_criadas++;
        }

        $nova['_recorrencia'] = [
            'total'     => 1 + $rec_criadas,
            'conflitos' => $rec_conflitos,
            'feriados'  => $rec_feriados,
        ];
    }

    // 12. Return
    json_ok($nova, 201);
}

json_error('Método não permitido.', 405);
