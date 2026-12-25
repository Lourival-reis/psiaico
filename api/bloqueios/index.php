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

if ($method === 'GET') {
    $sql    = 'SELECT b.* FROM bloqueios b JOIN psicologas p ON p.id = b.psicologa_id WHERE p.clinica_id = ?';
    $params = [$clinica_id];

    // Psicólogas só veem seus próprios bloqueios
    if ($payload['perfil'] === 'psicologa' && !empty($payload['psi_id'])) {
        $sql   .= ' AND b.psicologa_id = ?';
        $params[] = (int)$payload['psi_id'];
    } elseif (!empty($_GET['psicologa_id'])) {
        $sql   .= ' AND b.psicologa_id = ?';
        $params[] = (int)$_GET['psicologa_id'];
    }

    if (!empty($_GET['data_inicio'])) {
        $sql   .= ' AND DATE(b.fim) >= ?';
        $params[] = $_GET['data_inicio'];
    }
    if (!empty($_GET['data_fim'])) {
        $sql   .= ' AND DATE(b.inicio) <= ?';
        $params[] = $_GET['data_fim'];
    }

    $sql .= ' ORDER BY b.inicio';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    $b     = body();
    $erros = [];
    if (empty($b['inicio'])) $erros['inicio'] = 'Obrigatório';
    if (empty($b['fim']))    $erros['fim']    = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    // Psicóloga só pode criar bloqueios para si mesma
    $psi_id = null;
    if ($payload['perfil'] === 'psicologa') {
        $psi_id = $payload['psi_id'] ?? null;
    } else {
        $psi_id = $b['psicologa_id'] ?? null;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO bloqueios (clinica_id, psicologa_id, sala_id, inicio, fim, motivo)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $clinica_id,
        $psi_id,
        $b['sala_id'] ?? null,
        $b['inicio'],
        $b['fim'],
        $b['motivo'] ?? null,
    ]);
    $id   = $pdo->lastInsertId();
    $novo = $pdo->query("SELECT * FROM bloqueios WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'criar', 'bloqueios', $id, null, $novo, $clinica_id);

    // Sincroniza com Google Calendar da profissional
    if ($psi_id) {
        require_once __DIR__ . '/../../includes/google_calendar_psicologa.php';
        try {
            $psi_cfg = psi_google_config((int)$psi_id, $pdo);
            if ($psi_cfg['sync_enabled'] && !empty($psi_cfg['refresh_token'])) {
                $psi_event_id = psi_google_criar_evento([
                    'inicio'    => $b['inicio'],
                    'fim'       => $b['fim'],
                    'titulo'    => 'Bloqueio — ' . ($b['motivo'] ?? 'Indisponível'),
                    'descricao' => $b['motivo'] ?? '',
                ], (int)$psi_id, $psi_cfg['clinica_id'], $pdo);
                if ($psi_event_id) {
                    $pdo->prepare('UPDATE bloqueios SET google_event_id = ? WHERE id = ?')
                        ->execute([$psi_event_id, $id]);
                    $novo['google_event_id'] = $psi_event_id;
                }
            }
        } catch (Throwable $e) {
            error_log('[GCal PSI bloqueio] ' . $e->getMessage());
        }
    }

    json_ok($novo, 201);
}

json_error('Método não permitido.', 405);
