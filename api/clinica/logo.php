<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';

$payload    = auth_required();
auth_role('admin');
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

$upload_dir = __DIR__ . '/../../uploads/clinica/' . $clinica_id;

// Busca logo atual
$stmtCfg = $pdo->prepare("SELECT valor FROM configuracoes WHERE clinica_id = ? AND chave = 'logo_path'");
$stmtCfg->execute([$clinica_id]);
$logoAtual = $stmtCfg->fetchColumn();

// ── POST: upload de logo ───────────────────────────────────────────────────────
if ($method === 'POST') {
    if (empty($_FILES['logo'])) json_error('Campo "logo" não enviado.', 400);

    $file  = $_FILES['logo'];
    $error = $file['error'];

    if ($error !== UPLOAD_ERR_OK) {
        $msgs = [
            UPLOAD_ERR_INI_SIZE   => 'Arquivo excede upload_max_filesize.',
            UPLOAD_ERR_FORM_SIZE  => 'Arquivo excede MAX_FILE_SIZE do formulário.',
            UPLOAD_ERR_PARTIAL    => 'Upload incompleto.',
            UPLOAD_ERR_NO_FILE    => 'Nenhum arquivo enviado.',
            UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária ausente.',
            UPLOAD_ERR_CANT_WRITE => 'Falha ao escrever no disco.',
        ];
        json_error($msgs[$error] ?? 'Erro no upload.', 400);
    }

    // Validar tamanho (2 MB)
    if ($file['size'] > 2 * 1024 * 1024) {
        json_error('Arquivo muito grande. Máximo: 2 MB.', 400);
    }

    // Validar tipo MIME real
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $mimeReal = $finfo->file($file['tmp_name']);
    $mimeMap  = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeMap[$mimeReal])) {
        json_error('Formato inválido. Aceito: jpg, png, webp.', 400);
    }
    $ext = $mimeMap[$mimeReal];

    // Criar diretório se necessário
    if (!is_dir($upload_dir)) {
        if (!mkdir($upload_dir, 0755, true)) {
            json_error('Erro ao criar diretório de upload.', 500);
        }
    }

    // Remove logo anterior se existir (qualquer extensão)
    if ($logoAtual) {
        $old = __DIR__ . '/../../' . ltrim($logoAtual, '/');
        if (is_file($old)) @unlink($old);
    }

    $filename  = 'logo.' . $ext;
    $dest      = $upload_dir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        json_error('Falha ao salvar o arquivo.', 500);
    }

    $logo_path = 'uploads/clinica/' . $clinica_id . '/' . $filename;

    $pdo->prepare(
        "INSERT INTO configuracoes (clinica_id, chave, valor)
         VALUES (?, 'logo_path', ?)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)"
    )->execute([$clinica_id, $logo_path]);

    json_ok(['logo_path' => $logo_path, 'logo_url' => APP_BASE . '/' . $logo_path]);
}

// ── DELETE: remover logo ───────────────────────────────────────────────────────
if ($method === 'DELETE') {
    if ($logoAtual) {
        $old = __DIR__ . '/../../' . ltrim($logoAtual, '/');
        if (is_file($old)) @unlink($old);
    }

    $pdo->prepare(
        "INSERT INTO configuracoes (clinica_id, chave, valor)
         VALUES (?, 'logo_path', '')
         ON DUPLICATE KEY UPDATE valor = ''"
    )->execute([$clinica_id]);

    json_ok(['removido' => true]);
}

json_error('Método não permitido.', 405);
