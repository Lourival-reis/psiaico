<?php
// PsiAiCo — Configuração de Ambiente
//
// !! Este arquivo é só um modelo — NÃO contém credenciais reais.
// !! Copie-o para includes/config.php e preencha os valores antes de usar.
//
//   cp includes/config.example.php includes/config.php
//
// includes/config.php está no .gitignore e nunca será commitado.

// ── Detectar ambiente ─────────────────────────────────────────────────────────
$_host   = explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0];
$_is_dev = in_array($_host, ['localhost', '127.0.0.1', '::1']);

define('APP_ENV',   $_is_dev ? 'development' : 'production');
define('APP_DEBUG', APP_ENV === 'development');

// ── Base da aplicação (pasta no servidor) ─────────────────────────────────────
// '/psiaico' → dominio.com/psiaico  (dev e prod em subpasta)
// ''         → dominio.com          (prod na raiz do domínio)
define('APP_BASE', '/psiaico');

// ── Banco de dados ────────────────────────────────────────────────────────────
if (APP_ENV === 'development') {

    define('DB_HOST', 'localhost');
    define('DB_PORT', '3306');
    define('DB_NAME', 'psiaico');          // nome do banco local
    define('DB_USER', 'root');             // usuário local
    define('DB_PASS', '');                 // senha local

} else {

    define('DB_HOST', 'localhost');
    define('DB_PORT', '3306');
    define('DB_NAME', 'NOME_DO_BANCO');    // ← Hostinger: Banco de Dados → nome
    define('DB_USER', 'USUARIO_DO_BANCO'); // ← Hostinger: Banco de Dados → usuário
    define('DB_PASS', 'SENHA_DO_BANCO');   // ← Hostinger: Banco de Dados → senha

}
define('DB_CHARSET', 'utf8mb4');

// ── JWT ───────────────────────────────────────────────────────────────────────
define('JWT_SECRET', APP_ENV === 'development'
    ? 'dev_secret_psiaico_2026_nao_usar_em_prod'
    : 'GERE_UMA_STRING_ALEATORIA_DE_32_BYTES' // ex: openssl rand -base64 32
);
define('JWT_TTL', 3600 * 8); // 8 horas

// ── WhatsApp Business API (Meta Cloud) ───────────────────────────────────────
// WA_PHONE_NUMBER_ID e WA_ACCESS_TOKEN são configurados por clínica na tabela
// `configuracoes` — não precisam ficar aqui.
define('WA_VERIFY_TOKEN', 'psiaico_wh_2026'); // token de verificação do webhook
define('WA_API_VERSION',  'v20.0');

// ── Claude API ────────────────────────────────────────────────────────────────
define('CLAUDE_API_KEY',  'sk-ant-...');          // ← console.anthropic.com → API Keys
define('CLAUDE_MODEL_WA', 'claude-haiku-4-5-20251001');

// ── PHP error reporting ───────────────────────────────────────────────────────
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
    ini_set('log_errors',     '1');
}
