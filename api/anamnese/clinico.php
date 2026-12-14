<?php
// api/anamnese/clinico.php — Blocos B-E (dados clínicos criptografados)
// Requer: JWT de auth (Authorization) + X-Clinical-Token válido
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Clinical-Token');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/../../includes/crypto.php';

// Apenas psicólogas e admin
$payload    = auth_role('psicologa', 'admin');
$method     = $_SERVER['REQUEST_METHOD'];
$paciente_id = (int)($_GET['paciente_id'] ?? 0);
$assinar    = isset($_GET['assinar']) && $_GET['assinar'] === '1';
$clinica_id = clinica_id($payload);
$psicologa_id = (int)($payload['psi_id'] ?? 0);
$pdo        = db();

if (!$paciente_id) json_error('paciente_id é obrigatório.', 400);

// Valida token clínico
function validar_token_clinico(int $clinica_id, ?int $psi_id): array {
    // Captura header X-Clinical-Token
    $header = $_SERVER['HTTP_X_CLINICAL_TOKEN'] ?? '';
    if (!$header && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $header  = $headers['X-Clinical-Token'] ?? ($headers['x-clinical-token'] ?? '');
    }
    if (!$header) json_error('Token clínico ausente. Confirme sua senha.', 403);

    require_once __DIR__ . '/../../includes/jwt.php';
    $clinical_payload = jwt_decode($header);
    if (!$clinical_payload || ($clinical_payload['type'] ?? '') !== 'clinical') {
        json_error('Token clínico inválido.', 403);
    }
    if ((int)($clinical_payload['clinica_id'] ?? 0) !== $clinica_id) {
        json_error('Token clínico inválido para esta clínica.', 403);
    }
    if ($psi_id && (int)($clinical_payload['psicologa_id'] ?? 0) !== $psi_id) {
        json_error('Token clínico inválido para este profissional.', 403);
    }
    return $clinical_payload;
}

$clinical_payload = validar_token_clinico($clinica_id, $payload['perfil'] !== 'admin' ? $psicologa_id : null);

// Verifica que paciente pertence à clínica
$stmt = $pdo->prepare('SELECT id FROM pacientes WHERE id = ? AND clinica_id = ?');
$stmt->execute([$paciente_id, $clinica_id]);
if (!$stmt->fetch()) json_error('Paciente não encontrado.', 404);

// Busca ou cria prontuário clínico
function obter_prontuario(object $pdo, int $clinica_id, int $paciente_id, int $psicologa_id): ?array {
    $stmt = $pdo->prepare(
        'SELECT * FROM prontuarios_clinicos
         WHERE clinica_id = ? AND paciente_id = ? AND psicologa_id = ?
         ORDER BY criado_em DESC LIMIT 1'
    );
    $stmt->execute([$clinica_id, $paciente_id, $psicologa_id]);
    return $stmt->fetch() ?: null;
}

function obter_anamnese(object $pdo, int $prontuario_id): ?array {
    $stmt = $pdo->prepare(
        'SELECT * FROM anamnese_entradas WHERE prontuario_id = ? ORDER BY criado_em DESC LIMIT 1'
    );
    $stmt->execute([$prontuario_id]);
    return $stmt->fetch() ?: null;
}

if ($method === 'GET') {
    $prontuario = obter_prontuario($pdo, $clinica_id, $paciente_id, $psicologa_id);

    if (!$prontuario) {
        // Nenhum registro ainda
        json_ok([
            'prontuario_id' => null,
            'bloco_b'       => null,
            'bloco_c'       => null,
            'bloco_d'       => null,
            'bloco_e'       => null,
            'assinado'      => false,
            'assinado_em'   => null,
            'crp_assinatura'=> null,
        ]);
    }

    $anamnese = obter_anamnese($pdo, (int)$prontuario['id']);

    $decode_bloco = function(?string $crypt) use ($clinica_id): ?array {
        if (!$crypt) return null;
        $json = clinical_decrypt($crypt, $clinica_id);
        if (!$json) return null;
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : null;
    };

    auditar(
        (string)$payload['sub'],
        'ler',
        'anamnese_clinico',
        $paciente_id,
        null,
        ['prontuario_id' => $prontuario['id'] ?? null, 'acesso' => 'GET'],
        $clinica_id
    );

    json_ok([
        'prontuario_id' => $prontuario['id'],
        'bloco_b'       => $anamnese ? $decode_bloco($anamnese['bloco_b_crypt']) : null,
        'bloco_c'       => $anamnese ? $decode_bloco($anamnese['bloco_c_crypt']) : null,
        'bloco_d'       => $anamnese ? $decode_bloco($anamnese['bloco_d_crypt']) : null,
        'bloco_e'       => $anamnese ? $decode_bloco($anamnese['bloco_e_crypt']) : null,
        'assinado'      => $anamnese ? (bool)$anamnese['assinado'] : false,
        'assinado_em'   => $anamnese['assinado_em'] ?? null,
        'crp_assinatura'=> $anamnese['crp_assinatura'] ?? null,
    ]);
}

if ($method === 'POST') {
    $b = body();

    // Upsert prontuário clínico
    $prontuario = obter_prontuario($pdo, $clinica_id, $paciente_id, $psicologa_id);
    if (!$prontuario) {
        $pdo->prepare(
            'INSERT INTO prontuarios_clinicos (clinica_id, paciente_id, psicologa_id, status, criado_em)
             VALUES (?, ?, ?, \'ativo\', NOW())'
        )->execute([$clinica_id, $paciente_id, $psicologa_id]);
        $prontuario_id = (int)$pdo->lastInsertId();
    } else {
        $prontuario_id = (int)$prontuario['id'];
    }

    // Criptografa cada bloco
    $encrypt_bloco = function(?array $bloco) use ($clinica_id): ?string {
        if (!$bloco) return null;
        return clinical_encrypt(json_encode($bloco, JSON_UNESCAPED_UNICODE), $clinica_id);
    };

    $bloco_b_crypt = isset($b['bloco_b']) ? $encrypt_bloco($b['bloco_b']) : null;
    $bloco_c_crypt = isset($b['bloco_c']) ? $encrypt_bloco($b['bloco_c']) : null;
    $bloco_d_crypt = isset($b['bloco_d']) ? $encrypt_bloco($b['bloco_d']) : null;
    $bloco_e_crypt = isset($b['bloco_e']) ? $encrypt_bloco($b['bloco_e']) : null;

    $anamnese = obter_anamnese($pdo, $prontuario_id);

    $crp_assinatura = null;
    if ($assinar) {
        // Busca CRP da psicóloga
        $stmt_crp = $pdo->prepare('SELECT crp FROM psicologas WHERE id = ? AND clinica_id = ?');
        $stmt_crp->execute([$psicologa_id, $clinica_id]);
        $psi_row = $stmt_crp->fetch();
        $crp_assinatura = $psi_row['crp'] ?? null;
    }

    if (!$anamnese) {
        // INSERT
        $pdo->prepare(
            'INSERT INTO anamnese_entradas
             (prontuario_id, psicologa_id, bloco_b_crypt, bloco_c_crypt, bloco_d_crypt, bloco_e_crypt,
              assinado, assinado_em, crp_assinatura, criado_em, atualizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        )->execute([
            $prontuario_id,
            $psicologa_id,
            $bloco_b_crypt,
            $bloco_c_crypt,
            $bloco_d_crypt,
            $bloco_e_crypt,
            $assinar ? 1 : 0,
            $assinar ? date('Y-m-d H:i:s') : null,
            $crp_assinatura,
        ]);
        $anamnese_id = (int)$pdo->lastInsertId();
    } else {
        // UPDATE — só atualiza blocos que vieram no body
        $sets   = ['atualizado_em = NOW()'];
        $params = [];

        if (isset($b['bloco_b'])) { $sets[] = 'bloco_b_crypt = ?'; $params[] = $bloco_b_crypt; }
        if (isset($b['bloco_c'])) { $sets[] = 'bloco_c_crypt = ?'; $params[] = $bloco_c_crypt; }
        if (isset($b['bloco_d'])) { $sets[] = 'bloco_d_crypt = ?'; $params[] = $bloco_d_crypt; }
        if (isset($b['bloco_e'])) { $sets[] = 'bloco_e_crypt = ?'; $params[] = $bloco_e_crypt; }

        if ($assinar) {
            $sets[]   = 'assinado = 1';
            $sets[]   = 'assinado_em = NOW()';
            $sets[]   = 'crp_assinatura = ?';
            $params[] = $crp_assinatura;
        }

        $params[] = $anamnese['id'];
        $pdo->prepare('UPDATE anamnese_entradas SET ' . implode(', ', $sets) . ' WHERE id = ?')
            ->execute($params);
        $anamnese_id = (int)$anamnese['id'];
    }

    auditar(
        (string)$payload['sub'],
        $assinar ? 'assinar' : 'salvar',
        'anamnese_clinico',
        $paciente_id,
        null,
        ['prontuario_id' => $prontuario_id, 'anamnese_id' => $anamnese_id, 'assinado' => $assinar],
        $clinica_id
    );

    json_ok([
        'prontuario_id' => $prontuario_id,
        'anamnese_id'   => $anamnese_id,
        'assinado'      => $assinar,
    ]);
}

json_error('Método não permitido.', 405);
