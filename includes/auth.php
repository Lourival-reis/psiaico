<?php
// includes/auth.php — Middleware de autenticação JWT (v2 — SaaS)

require_once __DIR__ . '/jwt.php';
require_once __DIR__ . '/response.php';

/**
 * Verifica o token JWT e retorna o payload.
 * Payload contém: sub, email, nome, perfil, psi_id, clinica_id
 */
function auth_required(): array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!$header && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $header  = $headers['Authorization'] ?? '';
    }

    if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
        json_error('Token não fornecido', 401);
    }

    $payload = jwt_decode($m[1]);
    if (!$payload) {
        json_error('Token inválido ou expirado', 401);
    }

    return $payload;
}

/**
 * Exige perfil(s) específico(s).
 * superadmin passa em qualquer verificação de perfil.
 */
function auth_role(string ...$roles): array {
    $payload = auth_required();
    if ($payload['perfil'] === 'superadmin') return $payload;
    if (!in_array($payload['perfil'], $roles, true)) {
        json_error('Acesso negado', 403);
    }
    return $payload;
}

/**
 * Retorna o clinica_id do usuário autenticado.
 * superadmin pode passar ?clinica_id= na query para operar em qualquer clínica.
 */
function clinica_id(array $payload): ?int {
    if ($payload['perfil'] === 'superadmin' && isset($_GET['clinica_id'])) {
        return (int)$_GET['clinica_id'];
    }
    return isset($payload['clinica_id']) ? (int)$payload['clinica_id'] : null;
}
