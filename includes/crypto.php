<?php
// includes/crypto.php — Criptografia para dados clínicos (AES-256-CBC)

require_once __DIR__ . '/config.php';

if (!defined('CLINICAL_KEY')) {
    throw new RuntimeException('CLINICAL_KEY não está configurada. Defina-a em config.php ou config.server.php antes de usar dados clínicos.');
}

function clinical_encrypt(string $plaintext, int $clinica_id): string {
    $key = hash('sha256', CLINICAL_KEY . $clinica_id, true);
    $iv  = random_bytes(16);
    $ct  = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv) . ':' . base64_encode($ct);
}

function clinical_decrypt(string $ciphertext, int $clinica_id): string {
    $key   = hash('sha256', CLINICAL_KEY . $clinica_id, true);
    $parts = explode(':', $ciphertext, 2);
    if (count($parts) !== 2) return '';
    [$iv_b64, $ct_b64] = $parts;
    $iv    = base64_decode($iv_b64);
    $ct    = base64_decode($ct_b64);
    $plain = openssl_decrypt($ct, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return $plain === false ? '' : $plain;
}
