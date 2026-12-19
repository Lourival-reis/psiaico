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

    $stmtT = $pdo->prepare('SELECT id, nome, duracao_min FROM tipos_atendimento WHERE id = ?');
    $stmtT->execute([$ses['tipo_id']]);

    $result = $ses;
    $result['paciente']          = $pac ? paciente_para_painel($pac, $payload['perfil']) : null;
    $result['psicologa']         = $stmtPsi->fetch();
    $result['tipo']              = $stmtT->fetch();
    json_ok($result);
}

if ($method === 'PUT') {
    $b     = body();
    $antes = $ses;

    $campos = [];
    $params = [];

    // Allow status update
    $statuses_validos = ['agendada', 'confirmada', 'realizada', 'falta',
                         'cancelada_paciente', 'cancelada_clinica', 'pendente_aprovacao'];
    if (array_key_exists('status', $b)) {
        if (!in_array($b['status'], $statuses_validos, true)) {
            json_error('Status inválido.', 422);
        }
        $campos[] = 'status = ?';
        $params[] = $b['status'];

        // Handle cancellation
        if (in_array($b['status'], ['cancelada_paciente', 'cancelada_clinica'], true)) {
            $campos[] = 'cancelada_em = NOW()';
            if (!empty($b['motivo_cancelamento'])) {
                $campos[] = 'motivo_cancelamento = ?';
                $params[] = $b['motivo_cancelamento'];
            }
        }
    }

    // Allow remarcar (change inicio/fim)
    if (!empty($b['inicio'])) {
        // Need tipo for duration/interval
        $stmtT = $pdo->prepare('SELECT duracao_min, intervalo_apos_min FROM tipos_atendimento WHERE id = ?');
        $stmtT->execute([$ses['tipo_id']]);
        $tipo = $stmtT->fetch();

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

        $campos[] = 'inicio = ?';
        $params[] = $novo_inicio->format('Y-m-d H:i:s');
        $campos[] = 'fim = ?';
        $params[] = $novo_fim->format('Y-m-d H:i:s');
    }

    // numero_autorizacao
    if (array_key_exists('numero_autorizacao', $b)) {
        $campos[] = 'numero_autorizacao = ?';
        $params[] = $b['numero_autorizacao'] ?: null;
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

    // Cancelamento: remove eventos do Google Calendar
    $status_novo = $b['status'] ?? null;
    if (in_array($status_novo, ['cancelada_paciente', 'cancelada_clinica'], true)) {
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

    json_ok($depois);
}

json_error('Método não permitido.', 405);
