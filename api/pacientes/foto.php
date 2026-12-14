<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';

$payload    = auth_required();
auth_role('admin', 'recepcao', 'psicologa');
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);
$pac_id     = (int)($_GET['paciente_id'] ?? $_GET['id'] ?? 0);

if (!$pac_id) json_error('paciente_id obrigatório.', 400);

// Verifica que paciente pertence à clínica
$stmtPac = $pdo->prepare('SELECT id, foto_path FROM pacientes WHERE id = ? AND clinica_id = ?');
$stmtPac->execute([$pac_id, $clinica_id]);
$pac = $stmtPac->fetch();
if (!$pac) json_error('Paciente não encontrado.', 404);

$upload_dir = __DIR__ . '/../../uploads/pacientes/' . $clinica_id;

// ── POST: upload de foto ───────────────────────────────────────────────────────
if ($method === 'POST') {
    if (empty($_FILES['foto'])) json_error('Campo "foto" não enviado.', 400);

    $file  = $_FILES['foto'];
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

    // Validar tamanho (5 MB)
    if ($file['size'] > 5 * 1024 * 1024) {
        json_error('Arquivo muito grande. Máximo: 5 MB.', 400);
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

    // Remove foto anterior se existir
    if ($pac['foto_path']) {
        $old = __DIR__ . '/../../' . ltrim($pac['foto_path'], '/');
        if (is_file($old)) @unlink($old);
    }

    $filename  = $pac_id . '.' . $ext;
    $dest      = $upload_dir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        json_error('Falha ao salvar o arquivo.', 500);
    }

    $foto_path = 'uploads/pacientes/' . $clinica_id . '/' . $filename;
    $pdo->prepare('UPDATE pacientes SET foto_path = ? WHERE id = ? AND clinica_id = ?')
        ->execute([$foto_path, $pac_id, $clinica_id]);

    json_ok(['foto_path' => $foto_path, 'foto_url' => APP_BASE . '/' . $foto_path]);
}

// ── DELETE: remover foto ───────────────────────────────────────────────────────
if ($method === 'DELETE') {
    if ($pac['foto_path']) {
        $old = __DIR__ . '/../../' . ltrim($pac['foto_path'], '/');
        if (is_file($old)) @unlink($old);
    }
    $pdo->prepare('UPDATE pacientes SET foto_path = NULL WHERE id = ? AND clinica_id = ?')
        ->execute([$pac_id, $clinica_id]);

    json_ok(['removido' => true]);
}

json_error('Método não permitido.', 405);
