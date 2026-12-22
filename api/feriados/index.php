<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/auditoria.php';

$payload    = auth_required();
$method     = $_SERVER['REQUEST_METHOD'];
$pdo        = db();
$clinica_id = clinica_id($payload);

// ---- Seed padrão -------------------------------------------------------
function feriados_padrao(int $clinica_id): array {
    // Datas de Páscoa (domingo) 2025–2034
    $pascoa = [
        2025 => [2025, 4, 20], 2026 => [2026, 4,  5], 2027 => [2027, 3, 28],
        2028 => [2028, 4, 16], 2029 => [2029, 4,  1], 2030 => [2030, 4, 21],
        2031 => [2031, 4, 13], 2032 => [2032, 3, 28], 2033 => [2033, 4, 17],
        2034 => [2034, 4,  9],
    ];

    $rows = [];
    for ($year = 2025; $year <= 2034; $year++) {
        // Feriados fixos nacionais
        $fixos = [
            ["$year-01-01", 'Confraternização Universal',  'feriado'],
            ["$year-04-21", 'Tiradentes',                  'feriado'],
            ["$year-05-01", 'Dia do Trabalho',             'feriado'],
            ["$year-09-07", 'Independência do Brasil',     'feriado'],
            ["$year-10-12", 'Nossa Senhora Aparecida',     'feriado'],
            ["$year-11-02", 'Finados',                     'feriado'],
            ["$year-11-15", 'Proclamação da República',    'feriado'],
            ["$year-11-20", 'Consciência Negra',           'feriado'],
            ["$year-12-25", 'Natal',                       'feriado'],
        ];
        foreach ($fixos as $f) {
            $rows[] = [$clinica_id, $f[0], $f[1], $f[2], null];
        }

        // Feriados móveis (calculados a partir da Páscoa)
        [$y, $mo, $d] = $pascoa[$year];
        $easter = new DateTime("$y-$mo-$d");

        // Paixão de Cristo (Sexta-Feira Santa) = Páscoa − 2 dias
        $sexta = clone $easter;
        $sexta->modify('-2 days');
        $rows[] = [$clinica_id, $sexta->format('Y-m-d'), 'Paixão de Cristo', 'feriado', null];

        // Corpus Christi = Páscoa + 60 dias
        $corpus = clone $easter;
        $corpus->modify('+60 days');
        $rows[] = [$clinica_id, $corpus->format('Y-m-d'), 'Corpus Christi', 'feriado', null];

        // Carnaval: Segunda = Páscoa − 48 dias; Terça = Páscoa − 47 dias
        // (não é feriado nacional por lei, mas recesso tradicional)
        $carnaMon = clone $easter;
        $carnaMon->modify('-48 days');
        $carnaTue = clone $easter;
        $carnaTue->modify('-47 days');
        $rows[] = [$clinica_id, $carnaMon->format('Y-m-d'), 'Carnaval — Segunda-feira', 'recesso', 'Ponto facultativo'];
        $rows[] = [$clinica_id, $carnaTue->format('Y-m-d'), 'Carnaval — Terça-feira',   'recesso', 'Ponto facultativo'];
    }
    return $rows;
}

function criar_tabela_se_necessario(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS feriados (
        id          INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        clinica_id  INT NOT NULL,
        data        DATE NOT NULL,
        nome        VARCHAR(120) NOT NULL,
        categoria   ENUM('feriado','recesso','ferias') NOT NULL DEFAULT 'feriado',
        descricao   VARCHAR(255) NULL,
        ativo       TINYINT(1) NOT NULL DEFAULT 1,
        criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_feriado_clinica_data (clinica_id, data),
        KEY idx_feriados_data (clinica_id, data)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// ---- GET ---------------------------------------------------------------
if ($method === 'GET') {
    criar_tabela_se_necessario($pdo);

    // Auto-seed na primeira visita da clínica
    $count = $pdo->prepare('SELECT COUNT(*) FROM feriados WHERE clinica_id = ?');
    $count->execute([$clinica_id]);
    if ((int)$count->fetchColumn() === 0) {
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO feriados (clinica_id, data, nome, categoria, descricao) VALUES (?,?,?,?,?)'
        );
        foreach (feriados_padrao($clinica_id) as $row) {
            $stmt->execute($row);
        }
    }

    $ano    = isset($_GET['ano']) ? (int)$_GET['ano'] : null;
    $params = [$clinica_id];
    $where  = '';
    if ($ano) {
        $where    = ' AND YEAR(data) = ?';
        $params[] = $ano;
    }

    $stmt = $pdo->prepare(
        "SELECT id, data, nome, categoria, descricao, ativo
         FROM feriados
         WHERE clinica_id = ?{$where}
         ORDER BY data ASC"
    );
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

// ---- POST — importar padrão -------------------------------------------
if ($method === 'POST' && ($_GET['acao'] ?? '') === 'seed') {
    auth_role('admin');
    criar_tabela_se_necessario($pdo);

    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO feriados (clinica_id, data, nome, categoria, descricao) VALUES (?,?,?,?,?)'
    );
    $inseridos = 0;
    foreach (feriados_padrao($clinica_id) as $row) {
        $stmt->execute($row);
        $inseridos += $stmt->rowCount();
    }
    auditar((string)$payload['sub'], 'seed', 'feriados', 0, null, ['inseridos' => $inseridos], $clinica_id);
    json_ok(['inseridos' => $inseridos]);
}

// ---- POST — criar ------------------------------------------------------
if ($method === 'POST') {
    auth_role('admin');
    criar_tabela_se_necessario($pdo);

    $b     = body();
    $erros = [];
    if (empty($b['data']))      $erros['data']      = 'Obrigatório';
    if (empty($b['nome']))      $erros['nome']       = 'Obrigatório';
    if (empty($b['categoria'])) $erros['categoria']  = 'Obrigatório';
    $cats_validas = ['feriado', 'recesso', 'ferias'];
    if (!empty($b['categoria']) && !in_array($b['categoria'], $cats_validas, true)) {
        $erros['categoria'] = 'Inválido';
    }
    if (!empty($b['data']) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $b['data'])) {
        $erros['data'] = 'Formato inválido (AAAA-MM-DD)';
    }
    if ($erros) json_error('Dados inválidos.', 422, $erros);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO feriados (clinica_id, data, nome, categoria, descricao, ativo)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $clinica_id,
            $b['data'],
            trim($b['nome']),
            $b['categoria'],
            !empty($b['descricao']) ? trim($b['descricao']) : null,
            isset($b['ativo']) ? (int)(bool)$b['ativo'] : 1,
        ]);
        $id   = $pdo->lastInsertId();
        $novo = $pdo->prepare('SELECT * FROM feriados WHERE id = ?');
        $novo->execute([$id]);
        $novo = $novo->fetch();
        auditar((string)$payload['sub'], 'criar', 'feriados', $id, null, $novo, $clinica_id);
        json_ok($novo, 201);
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'uq_feriado')) {
            json_error('Já existe um registro para esta data.', 409);
        }
        throw $e;
    }
}

json_error('Método não permitido.', 405);
