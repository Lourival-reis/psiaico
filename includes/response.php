<?php
// includes/response.php — Helpers para respostas JSON da API

function json_ok(mixed $data = null, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $message, int $status = 400, array $errors = []): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $body = ['ok' => false, 'status' => $status, 'message' => $message];
    if ($errors) $body['errors'] = $errors;
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_paginated(array $items, int $total, int $page, int $per_page): never {
    json_ok([
        'items'    => $items,
        'total'    => $total,
        'page'     => $page,
        'per_page' => $per_page,
        'pages'    => (int) ceil($total / $per_page),
    ]);
}

function require_method(string ...$methods): void {
    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        json_error('Método não permitido', 405);
    }
}

function body(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
