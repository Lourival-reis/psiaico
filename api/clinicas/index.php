<?php
// api/clinicas/index.php — Lista clínicas (admin)
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

auth_requer(['admin']);

$rows = db()->query("SELECT id, nome FROM clinicas ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(['ok' => true, 'data' => $rows]);
