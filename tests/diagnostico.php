<?php
// Diagnóstico — acesse: http://localhost/psiaico/tests/diagnostico.php
// REMOVA este arquivo após resolver os problemas.

echo "<pre style='font-family:monospace;font-size:14px;padding:20px'>";
echo "=== PsiAiCo — Diagnóstico ===\n\n";

// 1. Versão do PHP
echo "PHP: " . PHP_VERSION . "\n";
if (version_compare(PHP_VERSION, '8.1', '<')) {
    echo "⚠️  PHP 8.1+ recomendado (você tem " . PHP_VERSION . ")\n";
} else {
    echo "✓ Versão OK\n";
}

// 2. Extensões necessárias
$exts = ['pdo', 'pdo_mysql', 'json', 'mbstring'];
foreach ($exts as $ext) {
    echo ($ext_ok = extension_loaded($ext))
        ? "✓ ext/$ext carregada\n"
        : "✗ ext/$ext NÃO encontrada\n";
}

// 3. Conexão com banco
echo "\n--- Banco de dados ---\n";
try {
    require_once __DIR__ . '/../includes/db.php';
    $pdo = db();
    echo "✓ Conexão MySQL OK\n";

    // 4. Tabelas existem?
    $tabelas = ['usuarios','psicologas','salas','tipos_atendimento','convenios',
                'pacientes','sessoes','abordagens','configuracoes','auditoria'];
    foreach ($tabelas as $t) {
        $r = $pdo->query("SHOW TABLES LIKE '$t'")->fetch();
        echo ($r ? "✓" : "✗") . " tabela: $t\n";
    }

    // 5. Usuário admin existe?
    echo "\n--- Usuários ---\n";
    $users = $pdo->query("SELECT id, email, perfil, ativo FROM usuarios")->fetchAll();
    if (!$users) {
        echo "✗ Nenhum usuário encontrado. Execute sql/seed.sql!\n";
    } else {
        foreach ($users as $u) {
            echo "✓ #{$u['id']} {$u['email']} ({$u['perfil']}) ativo={$u['ativo']}\n";
        }
    }

    // 6. Testar password_verify com o hash do seed
    echo "\n--- Teste de senha ---\n";
    $admin = $pdo->query("SELECT senha_hash FROM usuarios WHERE email = 'admin@psiaico.com.br'")->fetch();
    if ($admin) {
        $ok = password_verify('password', $admin['senha_hash']);
        echo ($ok ? "✓" : "✗") . " password_verify('password') = " . ($ok ? 'TRUE' : 'FALSE') . "\n";
        if (!$ok) {
            echo "→ Gerar novo hash:\n";
            echo "   " . password_hash('Admin@123', PASSWORD_BCRYPT) . "\n";
        }
    }

    // 7. Seed de tipos
    echo "\n--- Tipos de atendimento ---\n";
    $tipos = $pdo->query("SELECT id, nome, duracao_min FROM tipos_atendimento")->fetchAll();
    if (!$tipos) {
        echo "✗ Nenhum tipo encontrado. Execute sql/seed.sql!\n";
    } else {
        foreach ($tipos as $t) {
            echo "✓ #{$t['id']} {$t['nome']} ({$t['duracao_min']}min)\n";
        }
    }

} catch (Exception $e) {
    echo "✗ Erro de conexão: " . $e->getMessage() . "\n";
    echo "\nVerifique includes/db.php:\n";
    echo "  DB_HOST = localhost\n";
    echo "  DB_NAME = psiaico\n";
    echo "  DB_USER = root\n";
    echo "  DB_PASS = (vazio no XAMPP padrão)\n";
}

// 8. Teste do JWT
echo "\n--- JWT ---\n";
try {
    require_once __DIR__ . '/../includes/jwt.php';
    $token = jwt_encode(['sub' => 1, 'email' => 'test@test.com', 'perfil' => 'admin']);
    $payload = jwt_decode($token);
    echo ($payload ? "✓" : "✗") . " JWT encode/decode OK\n";
} catch (Exception $e) {
    echo "✗ JWT erro: " . $e->getMessage() . "\n";
}

echo "\n=== Fim do diagnóstico ===\n";
echo "</pre>";
