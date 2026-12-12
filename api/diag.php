<?php
// api/diag.php — Diagnóstico do sistema (remova do servidor após uso)
// Acesse: https://seudominio.com/psiaico/api/diag.php?key=diag2026

if (($_GET['key'] ?? '') !== 'diag2026') {
    http_response_code(403);
    die('Acesso negado.');
}

header('Content-Type: text/plain; charset=utf-8');

echo "=== DIAGNÓSTICO PSIAICO ===\n";
echo "Data/hora PHP : " . date('Y-m-d H:i:s') . "\n";
echo "Timezone PHP  : " . date_default_timezone_get() . "\n\n";

// Config
$config_ok = false;
try {
    require_once __DIR__ . '/../includes/config.php';
    $config_ok = true;
    echo "[OK] config.php carregado\n";
    echo "     CLAUDE_MODEL_WA = " . (defined('CLAUDE_MODEL_WA') ? CLAUDE_MODEL_WA : 'NÃO DEFINIDO') . "\n";
    echo "     CLAUDE_API_KEY  = " . (defined('CLAUDE_API_KEY')  ? substr(CLAUDE_API_KEY, 0, 10) . '...' : 'NÃO DEFINIDA') . "\n";
    echo "     WA_VERIFY_TOKEN = " . (defined('WA_VERIFY_TOKEN') ? WA_VERIFY_TOKEN : 'NÃO DEFINIDO') . "\n";
} catch (Throwable $e) {
    echo "[ERRO] config.php: " . $e->getMessage() . "\n";
}

// Log dir
$logdir  = __DIR__ . '/../logs';
$logfile = $logdir . '/webhook_wa.log';
echo "\n--- LOG ---\n";
echo "Diretório logs: " . (is_dir($logdir)        ? "[OK] existe"    : "[ERRO] NÃO existe") . "\n";
echo "Gravável      : " . (is_writable($logdir)   ? "[OK] gravável"  : "[ERRO] sem permissão de escrita") . "\n";
echo "Arquivo log   : " . (file_exists($logfile)  ? "[OK] existe (" . round(filesize($logfile)/1024, 1) . " KB)" : "[INFO] ainda não criado") . "\n";

if (file_exists($logfile)) {
    echo "\n--- ÚLTIMAS 20 LINHAS DO LOG ---\n";
    $lines = file($logfile);
    $ultimas = array_slice($lines, -20);
    echo implode('', $ultimas);
}

if (!$config_ok) { die("\nConfig falhou — não é possível verificar DB.\n"); }

// DB
echo "\n--- BANCO DE DADOS ---\n";
try {
    require_once __DIR__ . '/../includes/db.php';
    $pdo = db();
    echo "[OK] Conexão com banco estabelecida\n";

    // Clínicas
    $r = $pdo->query('SELECT id, nome FROM clinicas LIMIT 5');
    $clinicas = $r->fetchAll();
    echo "\nClínicas:\n";
    foreach ($clinicas as $c) echo "  [{$c['id']}] {$c['nome']}\n";

    // Profissionais
    $r = $pdo->query('SELECT id, nome_exibicao, ativo FROM psicologas LIMIT 10');
    echo "\nProfissionais:\n";
    foreach ($r->fetchAll() as $p) {
        echo "  [{$p['id']}] {$p['nome_exibicao']} (ativo={$p['ativo']})\n";
    }

    // Disponibilidades
    $r = $pdo->query(
        'SELECT d.psicologa_id, ps.nome_exibicao, COUNT(*) as qtd,
                GROUP_CONCAT(DISTINCT d.modalidade) as modalidades
         FROM disponibilidades d
         JOIN psicologas ps ON ps.id = d.psicologa_id
         GROUP BY d.psicologa_id'
    );
    $disps = $r->fetchAll();
    echo "\nDisponibilidades cadastradas:\n";
    if (empty($disps)) {
        echo "  [PROBLEMA] Nenhuma disponibilidade cadastrada!\n";
        echo "  Sem isso, o agente nunca encontra horários livres.\n";
    } else {
        foreach ($disps as $d) {
            echo "  Psi [{$d['psicologa_id']}] {$d['nome_exibicao']}: {$d['qtd']} registros | modalidades: {$d['modalidades']}\n";
        }
    }

    // Tipos de atendimento
    $r = $pdo->query('SELECT id, nome, duracao_min, ativo FROM tipos_atendimento LIMIT 10');
    echo "\nTipos de atendimento:\n";
    foreach ($r->fetchAll() as $t) {
        echo "  [{$t['id']}] {$t['nome']} ({$t['duracao_min']}min) ativo={$t['ativo']}\n";
    }

    // Próximas sessões
    $r = $pdo->query(
        "SELECT s.id, s.inicio, s.status, ps.nome_exibicao as psi, p.nome_registro as pac
         FROM sessoes s
         JOIN psicologas ps ON ps.id = s.psicologa_id
         JOIN pacientes  p  ON p.id  = s.paciente_id
         WHERE s.inicio >= NOW() AND s.status NOT IN ('cancelada_paciente','cancelada_clinica')
         ORDER BY s.inicio LIMIT 5"
    );
    echo "\nPróximas sessões no banco:\n";
    $sess = $r->fetchAll();
    if (empty($sess)) {
        echo "  Nenhuma sessão futura encontrada.\n";
    } else {
        foreach ($sess as $s) {
            echo "  [{$s['id']}] {$s['inicio']} | {$s['pac']} c/ {$s['psi']} | {$s['status']}\n";
        }
    }

    // Configurações WA
    $r = $pdo->query("SELECT clinica_id, chave, LEFT(valor,60) as valor FROM configuracoes WHERE chave LIKE 'wa_%'");
    echo "\nConfigurações WhatsApp:\n";
    foreach ($r->fetchAll() as $cfg) {
        $val = ($cfg['chave'] === 'wa_access_token') ? '***' : $cfg['valor'];
        echo "  [clinica {$cfg['clinica_id']}] {$cfg['chave']} = {$val}\n";
    }

} catch (Throwable $e) {
    echo "[ERRO] DB: " . $e->getMessage() . "\n";
}

echo "\n=== FIM DO DIAGNÓSTICO ===\n";
