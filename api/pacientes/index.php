<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';
require_once __DIR__ . '/../../includes/nomes.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$perfil     = $payload['perfil'];
$clinica_id = clinica_id($payload);

if ($method === 'GET') {
    $sql    = 'SELECT p.*,
                      pc.condicao_id  AS convenio_id,
                      ca.nome         AS convenio_nome
               FROM pacientes p
               LEFT JOIN paciente_condicoes pc ON pc.paciente_id = p.id AND pc.principal = 1 AND pc.ativo = 1
               LEFT JOIN condicoes_acesso ca    ON ca.id = pc.condicao_id
               WHERE p.clinica_id = ?';
    $params = [$clinica_id];

    if (isset($_GET['ativo'])) {
        $sql   .= ' AND p.ativo = ?';
        $params[] = (int)$_GET['ativo'];
    }
    if (!empty($_GET['psicologa_id'])) {
        $sql   .= ' AND p.psicologa_referencia_id = ?';
        $params[] = (int)$_GET['psicologa_id'];
    }
    if (!empty($_GET['q'])) {
        $like    = '%' . $_GET['q'] . '%';
        $sql    .= ' AND (p.nome_registro LIKE ? OR p.nome_social LIKE ? OR p.telefone_e164 LIKE ?)';
        $params  = array_merge($params, [$like, $like, $like]);
    }

    $sql .= ' ORDER BY p.nome_registro';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $result = array_map(fn($p) => paciente_para_painel($p, $perfil), $rows);
    json_ok($result);
}

if ($method === 'POST') {
    $b     = body();
    $erros = [];
    if (empty($b['nome_registro']))                              $erros['nome_registro']     = 'Obrigatório';
    if (empty($b['telefone_whatsapp']) && empty($b['telefone_e164'])) $erros['telefone_whatsapp'] = 'Obrigatório';
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    // Normaliza telefone para E.164
    $fone_raw   = $b['telefone_e164'] ?? ($b['telefone_whatsapp'] ?? '');
    $cod_pais   = preg_replace('/\D/', '', $b['cod_pais'] ?? '55') ?: '55';
    $fone_digit = preg_replace('/\D/', '', $fone_raw);
    if (strpos($fone_digit, $cod_pais) !== 0) {
        $fone_digit = $cod_pais . $fone_digit;
    }
    $telefone_e164 = $fone_digit;

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO pacientes
                (clinica_id, nome_registro, nome_social, apelido,
                 telefone_e164, email, data_nascimento, genero, pronomes,
                 cpf_crypt, psicologa_referencia_id,
                 responsavel_nome, responsavel_telefone_e164,
                 cidade, uf, pais, consentimento_lgpd_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $clinica_id,
            trim($b['nome_registro']),
            $b['nome_social']          ?? null,
            $b['apelido']              ?? null,
            $telefone_e164,
            $b['email']                ?? null,
            $b['data_nascimento']      ?? null,
            $b['genero']               ?? null,
            $b['genero_pronomes']      ?? $b['pronomes'] ?? null,
            $b['cpf']                  ?? null,  // TODO [T2]: cifrar com GCM
            !empty($b['psicologa_id']) ? (int)$b['psicologa_id'] : null,
            $b['responsavel_nome']     ?? null,
            !empty($b['responsavel_telefone'])
                ? '55' . preg_replace('/\D/', '', $b['responsavel_telefone'])
                : null,
            $b['cidade']               ?? null,
            $b['uf']                   ?? null,
            $b['pais']                 ?? 'Brasil',
        ]);
        $id = (int)$pdo->lastInsertId();

        // Condição de acesso principal (convenio_id → paciente_condicoes)
        if (!empty($b['convenio_id'])) {
            $pdo->prepare(
                'INSERT IGNORE INTO paciente_condicoes (paciente_id, condicao_id, principal, ativo)
                 VALUES (?, ?, 1, 1)'
            )->execute([$id, (int)$b['convenio_id']]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        // Telefone duplicado — UNIQUE(clinica_id, telefone_e164)
        if ($e->getCode() === '23000' && strpos($e->getMessage(), 'telefone_e164') !== false) {
            json_error('Já existe um paciente cadastrado com este número de telefone.', 409, ['telefone_whatsapp' => 'Número já cadastrado']);
        }
        json_error('Erro ao salvar paciente: ' . $e->getMessage(), 500);
    }

    $novo = $pdo->query(
        "SELECT p.*, pc.condicao_id AS convenio_id, ca.nome AS convenio_nome
         FROM pacientes p
         LEFT JOIN paciente_condicoes pc ON pc.paciente_id = p.id AND pc.principal = 1 AND pc.ativo = 1
         LEFT JOIN condicoes_acesso ca ON ca.id = pc.condicao_id
         WHERE p.id = $id"
    )->fetch();
    auditar((string)$payload['sub'], 'criar', 'pacientes', $id, null, paciente_para_painel($novo, 'admin'), $clinica_id);
    json_ok(paciente_para_painel($novo, $perfil), 201);
}

json_error('Método não permitido.', 405);
