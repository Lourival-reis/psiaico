<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

$id = (int)($_GET['id'] ?? 0);
if (!$id) json_error('ID inválido.', 400);

// Verifica que o contato pertence à clínica
$stmt = $pdo->prepare("SELECT id FROM whatsapp_conversas WHERE id = ? AND clinica_id = ?");
$stmt->execute([$id, $clinica_id]);
if (!$stmt->fetch()) json_error('Contato não encontrado.', 404);

if ($method === 'GET') {
    // Retorna tags do contato
    $stmt = $pdo->prepare(
        "SELECT t.id, t.nome, t.cor, t.categoria
         FROM crm_contato_tags ct
         JOIN crm_tags t ON t.id = ct.tag_id
         WHERE ct.contato_id = ?"
    );
    $stmt->execute([$id]);
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    $b      = body();
    $tag_id = (int)($b['tag_id'] ?? 0);
    $acao   = $b['acao'] ?? 'toggle'; // 'add', 'remove', 'toggle'

    if (!$tag_id) json_error('tag_id inválido.', 400);

    // Verifica existência da tag
    $stmt = $pdo->prepare("SELECT id FROM crm_tags WHERE id = ?");
    $stmt->execute([$tag_id]);
    if (!$stmt->fetch()) json_error('Tag não encontrada.', 404);

    // Verifica vínculo atual
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM crm_contato_tags WHERE contato_id = ? AND tag_id = ?"
    );
    $stmt->execute([$id, $tag_id]);
    $existe = (int)$stmt->fetchColumn() > 0;

    if ($acao === 'add' || ($acao === 'toggle' && !$existe)) {
        $pdo->prepare(
            "INSERT IGNORE INTO crm_contato_tags (contato_id, tag_id) VALUES (?, ?)"
        )->execute([$id, $tag_id]);
        $vinculado = true;
    } else {
        $pdo->prepare(
            "DELETE FROM crm_contato_tags WHERE contato_id = ? AND tag_id = ?"
        )->execute([$id, $tag_id]);
        $vinculado = false;
    }

    // Retorna tags atualizadas
    $stmt = $pdo->prepare(
        "SELECT t.id, t.nome, t.cor, t.categoria
         FROM crm_contato_tags ct
         JOIN crm_tags t ON t.id = ct.tag_id
         WHERE ct.contato_id = ?"
    );
    $stmt->execute([$id]);
    json_ok(['vinculado' => $vinculado, 'tags' => $stmt->fetchAll()]);
}

if ($method === 'PUT') {
    // Substituição completa do conjunto de tags
    $b       = body();
    $tag_ids = array_map('intval', (array)($b['tag_ids'] ?? []));

    $pdo->prepare("DELETE FROM crm_contato_tags WHERE contato_id = ?")->execute([$id]);

    if ($tag_ids) {
        $ins = $pdo->prepare(
            "INSERT IGNORE INTO crm_contato_tags (contato_id, tag_id) VALUES (?, ?)"
        );
        foreach ($tag_ids as $tid) {
            if ($tid > 0) $ins->execute([$id, $tid]);
        }
    }

    $stmt = $pdo->prepare(
        "SELECT t.id, t.nome, t.cor, t.categoria
         FROM crm_contato_tags ct
         JOIN crm_tags t ON t.id = ct.tag_id
         WHERE ct.contato_id = ?"
    );
    $stmt->execute([$id]);
    json_ok($stmt->fetchAll());
}

json_error('Método não permitido.', 405);
