<?php
// api/prontuarios/transcrever.php — Transcreve áudio via OpenAI Whisper
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';

auth_required();
auth_role('admin', 'psicologa');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Método não permitido.', 405);
if (empty($_FILES['audio'])) json_error('Nenhum arquivo enviado.', 400);

$arquivo = $_FILES['audio'];
if ($arquivo['error'] !== UPLOAD_ERR_OK) json_error('Erro no upload do arquivo.', 400);

// Valida tipo — Whisper aceita mp3, mp4, mpeg, mpga, m4a, wav, webm, ogg
$ext_permitidas = ['mp3','mp4','mpeg','mpga','m4a','wav','webm','ogg','opus'];
$ext = strtolower(pathinfo($arquivo['name'], PATHINFO_EXTENSION));
if (!in_array($ext, $ext_permitidas, true)) {
    json_error('Formato não suportado. Use MP3, MP4, WAV, OGG ou WebM.', 400);
}

// Limite: 25 MB (limite do Whisper)
if ($arquivo['size'] > 25 * 1024 * 1024) {
    json_error('Arquivo muito grande. Limite: 25 MB.', 400);
}

$mime_map = [
    'mp3'  => 'audio/mpeg',  'mp4'  => 'audio/mp4',
    'mpeg' => 'audio/mpeg',  'mpga' => 'audio/mpeg',
    'm4a'  => 'audio/mp4',   'wav'  => 'audio/wav',
    'webm' => 'audio/webm',  'ogg'  => 'audio/ogg',
    'opus' => 'audio/ogg',
];
$mime = $mime_map[$ext] ?? 'audio/mpeg';

$ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 120,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . OPENAI_API_KEY],
    CURLOPT_POSTFIELDS     => [
        'file'     => new CURLFile($arquivo['tmp_name'], $mime, 'audio.' . $ext),
        'model'    => 'whisper-1',
        'language' => 'pt',
    ],
]);

$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($err) json_error('Erro de conexão com o serviço de transcrição.', 502);

$data = json_decode($resp, true);

if ($code !== 200 || empty($data['text'])) {
    $msg = $data['error']['message'] ?? 'Falha na transcrição.';
    error_log('[Whisper] HTTP ' . $code . ': ' . $resp);
    json_error($msg, 502);
}

json_ok(['texto' => trim($data['text'])]);
