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
    $stmt = $pdo->prepare(
        'SELECT le.*,
                COALESCE(p.nome_social, p.nome_registro) AS paciente_nome,
                t.nome AS tipo_nome,
                ps.nome_exibicao AS psicologa_nome
         FROM lista_espera le
         JOIN pacientes p  ON p.id  = le.paciente_id AND p.clinica_id = ?
         JOIN tipos_atendimento t ON t.id = le.tipo_id
         LEFT JOIN psicologas ps ON ps.id = le.psicologa_id
         WHERE le.atendido_em IS NULL
         ORDER BY le.criado_em ASC'
    );
    $stmt->execute([$clinica_id]);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    $b = body();
    if (empty($b['paciente_id']) || empty($b['tipo_id'])) {
        json_error('paciente_id e tipo_id são obrigatórios.', 422);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO lista_espera (paciente_id, psicologa_id, tipo_id, preferencias)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([
        (int)$b['paciente_id'],
        !empty($b['psicologa_id']) ? (int)$b['psicologa_id'] : null,
        (int)$b['tipo_id'],
        isset($b['preferencias']) ? json_encode($b['preferencias']) : null,
    ]);
    $id   = $pdo->lastInsertId();
    $nova = $pdo->query("SELECT * FROM lista_espera WHERE id = $id")->fetch();
    auditar((string)$payload['sub'], 'criar', 'lista_espera', $id, null, $nova, $clinica_id);
    json_ok($nova, 201);
}

json_error('Método não permitido.', 405);
