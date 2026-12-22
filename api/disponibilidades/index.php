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
    if (empty($_GET['psicologa_id'])) json_error('psicologa_id obrigatório.', 422);
    $psi_id = (int)$_GET['psicologa_id'];

    // Garante que a psicóloga pertence à clínica
    $chk = $pdo->prepare('SELECT id FROM psicologas WHERE id = ? AND clinica_id = ?');
    $chk->execute([$psi_id, $clinica_id]);
    if (!$chk->fetch()) json_error('Profissional não encontrado.', 404);

    $stmt = $pdo->prepare('SELECT * FROM disponibilidades WHERE psicologa_id = ? ORDER BY dia_semana, hora_inicio');
    $stmt->execute([$psi_id]);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    auth_role('admin', 'psicologa');
    $b = body();

    $erros = [];
    if (!isset($b['psicologa_id']))   $erros['psicologa_id'] = 'Obrigatório';
    if (!isset($b['dia_semana']))     $erros['dia_semana']   = 'Obrigatório';
    if (empty($b['hora_inicio']))     $erros['hora_inicio']  = 'Obrigatório';
    if (empty($b['hora_fim']))        $erros['hora_fim']     = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    $psi_id = (int)$b['psicologa_id'];
    $chk = $pdo->prepare('SELECT id FROM psicologas WHERE id = ? AND clinica_id = ?');
    $chk->execute([$psi_id, $clinica_id]);
    if (!$chk->fetch()) json_error('Profissional não encontrado.', 404);

    $modalidades_validas = ['presencial', 'online', 'ambas'];
    $modalidade = in_array($b['modalidade'] ?? '', $modalidades_validas) ? $b['modalidade'] : 'presencial';

    // Verificar sobreposição de turnos no mesmo dia
    $chkSob = $pdo->prepare(
        'SELECT id, hora_inicio, hora_fim FROM disponibilidades
         WHERE psicologa_id = ? AND dia_semana = ?
           AND hora_inicio < ? AND hora_fim > ?'
    );
    $chkSob->execute([$psi_id, (int)$b['dia_semana'], $b['hora_fim'], $b['hora_inicio']]);
    $conflito = $chkSob->fetch();
    if ($conflito) {
        json_error(sprintf(
            'Sobreposição com turno existente: %s–%s.',
            substr($conflito['hora_inicio'], 0, 5),
            substr($conflito['hora_fim'], 0, 5)
        ), 409);
    }

    // v2: disponibilidades tem clinica_id
    $stmt = $pdo->prepare(
        'INSERT INTO disponibilidades (clinica_id, psicologa_id, dia_semana, hora_inicio, hora_fim, modalidade, sala_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $clinica_id,
        $psi_id,
        (int)$b['dia_semana'],
        $b['hora_inicio'],
        $b['hora_fim'],
        $modalidade,
        !empty($b['sala_id']) ? (int)$b['sala_id'] : null,
    ]);
    $id   = $pdo->lastInsertId();
    $novo = $pdo->query("SELECT * FROM disponibilidades WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'criar', 'disponibilidades', $id, null, $novo, $clinica_id);
    json_ok($novo, 201);
}

json_error('Método não permitido.', 405);
