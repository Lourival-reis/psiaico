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
    $sql = "
        SELECT s.*,
               p.nome_registro, p.nome_social, p.apelido,
               ps.nome_exibicao AS psicologa_nome,
               t.nome AS tipo_nome, t.duracao_min
        FROM sessoes s
        JOIN pacientes p  ON p.id  = s.paciente_id AND p.clinica_id = ?
        JOIN psicologas ps ON ps.id = s.psicologa_id AND ps.clinica_id = ?
        JOIN tipos_atendimento t ON t.id = s.tipo_id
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
    $erros = [];
    if (empty($b['paciente_id']))  $erros['paciente_id']  = 'Obrigatório';
    if (empty($b['psicologa_id'])) $erros['psicologa_id'] = 'Obrigatório';
    if (empty($b['tipo_id']))      $erros['tipo_id']       = 'Obrigatório';
    if (empty($b['modalidade']))   $erros['modalidade']    = 'Obrigatório';
    if (empty($b['inicio']))       $erros['inicio']        = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $paciente_id  = (int)$b['paciente_id'];
    $psicologa_id = (int)$b['psicologa_id'];
    $tipo_id      = (int)$b['tipo_id'];
    $convenio_id  = !empty($b['convenio_id']) ? (int)$b['convenio_id'] : null;
    $modalidade   = $b['modalidade'];
    $inicio_str   = $b['inicio'];

    // 2. Check tipo
    $stmtT = $pdo->prepare('SELECT * FROM tipos_atendimento WHERE id = ? AND ativo = 1');
    $stmtT->execute([$tipo_id]);
    $tipo = $stmtT->fetch();
    if (!$tipo) json_error('Tipo de atendimento não encontrado ou inativo.', 422);

    // 3. Check elegibilidade
    if ($tipo['exige_elegibilidade']) {
        $stmtP = $pdo->prepare('SELECT elegivel_social FROM pacientes WHERE id = ?');
        $stmtP->execute([$paciente_id]);
        $pac = $stmtP->fetch();
        if (!$pac || !$pac['elegivel_social']) {
            json_error('Paciente não elegível para este tipo de atendimento.', 422);
        }
    }

    // 4. Resolve valores
    try {
        $vs = resolver_valor($tipo_id, $psicologa_id, $convenio_id);
    } catch (RuntimeException $e) {
        json_error($e->getMessage(), 422);
    }

    // 5. Calculate fim
    $inicio_dt = new DateTime($inicio_str);
    $fim_dt    = clone $inicio_dt;
    $fim_dt->modify('+' . (int)$tipo['duracao_min'] . ' minutes');

    // 6. Check conflicts
    $intervalo = (int)$tipo['intervalo_apos_min'];
    if (verificar_conflito_sessao($psicologa_id, $inicio_dt, $fim_dt, $intervalo)) {
        // Humanos (admin/recepcao) podem forçar com confirmação explícita
        $perfis_humanos = ['admin', 'recepcao'];
        $forcar = !empty($b['forcar']) && in_array($payload['perfil'], $perfis_humanos, true);
        if (!$forcar) {
            json_error('Conflito de horário: profissional já possui sessão neste período.', 409);
        }
        // Prossegue com sobreposição — será auditado
    }

    // 7. Determine status
    $origem = $b['origem'] ?? 'painel';
    $status = ($tipo['exige_confirmacao_humana'] && $origem === 'whatsapp')
        ? 'pendente_aprovacao'
        : 'agendada';

    // 8. Insert
    $sala_id = !empty($b['sala_id']) ? (int)$b['sala_id'] : null;
    $stmtI   = $pdo->prepare(
        'INSERT INTO sessoes
            (paciente_id, psicologa_id, tipo_id, sala_id, modalidade,
             inicio, fim, status, convenio_id, valor_paciente, valor_convenio,
             origem, criado_por)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtI->execute([
        $paciente_id,
        $psicologa_id,
        $tipo_id,
        $sala_id,
        $modalidade,
        $inicio_dt->format('Y-m-d H:i:s'),
        $fim_dt->format('Y-m-d H:i:s'),
        $status,
        $convenio_id,
        $vs->valor_paciente,
        $vs->valor_convenio,
        $origem,
        (string)$payload['sub'],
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

        // Calendário da clínica (Meet)
        $dados_evento = [
            'inicio'         => $inicio_dt->format('Y-m-d H:i:s'),
            'fim'            => $fim_dt->format('Y-m-d H:i:s'),
            'tipo_nome'      => $tipo['nome'] ?? '',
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

    // 11. Return
    json_ok($nova, 201);
}

json_error('Método não permitido.', 405);
