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

// ── GET ──────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    try {
        $stmt = $pdo->prepare(
            'SELECT sv.id, sv.nome, sv.ativo,
                    MIN(fe.duracao_min)        AS duracao_min,
                    MIN(fe.intervalo_apos_min) AS intervalo_apos_min
             FROM servicos sv
             LEFT JOIN ofertas of2    ON of2.servico_id = sv.id AND of2.clinica_id = ? AND of2.ativo = 1
             LEFT JOIN formatos fm    ON fm.id = of2.formato_id
             LEFT JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
             GROUP BY sv.id
             ORDER BY sv.nome'
        );
        $stmt->execute([$clinica_id]);
        json_ok($stmt->fetchAll());
    } catch (Throwable $e) {
        // formato_etapas não existe — retorna só servicos
        try {
            $stmt = $pdo->prepare('SELECT id, nome, ativo FROM servicos ORDER BY nome');
            $stmt->execute();
            json_ok($stmt->fetchAll());
        } catch (Throwable $e2) {
            json_error('Erro ao carregar serviços: ' . $e2->getMessage(), 500);
        }
    }
}

// ── POST ─────────────────────────────────────────────────────────────────────
if ($method === 'POST') {
    auth_role('admin');
    $b     = body();
    $erros = [];
    if (empty($b['nome'])) $erros['nome'] = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    try {
        $pdo->beginTransaction();

        $pdo->prepare('INSERT INTO servicos (nome, ativo) VALUES (?, 1)')
            ->execute([trim($b['nome'])]);
        $id = (int)$pdo->lastInsertId();

        if (!empty($b['duracao_min'])) {
            try {
                $pdo->prepare('INSERT INTO formatos (clinica_id, servico_id) VALUES (?, ?)')
                    ->execute([$clinica_id, $id]);
                $fmt_id = (int)$pdo->lastInsertId();
                $pdo->prepare(
                    'INSERT INTO formato_etapas (formato_id, ordem, duracao_min, intervalo_apos_min)
                     VALUES (?, 1, ?, ?)'
                )->execute([$fmt_id, (int)$b['duracao_min'], (int)($b['intervalo_apos_min'] ?? 10)]);
            } catch (Throwable $e) {}
        }

        $pdo->commit();

        $novo = $pdo->query("SELECT id, nome, ativo FROM servicos WHERE id = {$id}")->fetch();
        auditar((string)$payload['sub'], 'criar', 'servicos', $id, null, $novo, $clinica_id);
        json_ok($novo, 201);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_error('Erro ao criar serviço: ' . $e->getMessage(), 500);
    }
}

json_error('Método não permitido.', 405);
