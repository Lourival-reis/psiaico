<?php
// pages/conectar-whatsapp.php — Página pública de onboarding Embedded Signup
// Sem autenticação — enviada como link para a clínica cliente.
// Aceita ?c=<link_token> para identificar qual clínica está conectando.
// Exibe erros PHP para diagnóstico temporário — remover após resolver o 500
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/config.php';

// Fallbacks para constantes novas ainda não presentes no config.php de produção
if (!defined('META_APP_ID'))    define('META_APP_ID',    '');
if (!defined('META_CONFIG_ID')) define('META_CONFIG_ID', '');

$link_token = preg_replace('/[^a-f0-9]/i', '', $_GET['c'] ?? '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Conectar WhatsApp — PsiAiCo</title>
  <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/app.css">
  <style>
    .connect-page {
      min-height: 100vh;
      background: var(--bg);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 2rem 1rem;
    }
    .connect-card {
      background: #fff;
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 2.5rem 2rem;
      max-width: 480px;
      width: 100%;
      box-shadow: 0 4px 32px rgba(0,0,0,.07);
      text-align: center;
    }
    .connect-card h1 { font-size: 1.4rem; margin: .75rem 0 .4rem; }
    .connect-card p  { color: var(--text-secondary); font-size: .93rem; margin: 0 0 1.75rem; line-height: 1.6; }
    .steps { text-align: left; margin: 0 0 1.75rem; }
    .steps li { font-size: .88rem; color: var(--text-secondary); margin-bottom: .5rem; padding-left: .25rem; }
    .steps li strong { color: var(--text); }
    .notice {
      background: #f0fdf4;
      border: 1px solid #bbf7d0;
      border-radius: 8px;
      padding: .75rem 1rem;
      font-size: .82rem;
      color: #166534;
      margin-bottom: 1.75rem;
      text-align: left;
    }
    #btn-conectar {
      background: #25D366;
      color: #fff;
      border: none;
      border-radius: 10px;
      padding: .9rem 2rem;
      font-size: 1rem;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: .6rem;
      transition: background .15s;
    }
    #btn-conectar:hover { background: #1ebe5a; }
    #btn-conectar:disabled { opacity: .6; cursor: not-allowed; }
    .estado { margin-top: 1.5rem; font-size: .9rem; }
    .estado.sucesso { color: #166534; }
    .estado.erro    { color: var(--danger); }
    .spinner {
      display: inline-block;
      width: 18px; height: 18px;
      border: 2px solid rgba(255,255,255,.4);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin .7s linear infinite;
      vertical-align: middle;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    footer {
      margin-top: 2rem;
      font-size: .78rem;
      color: var(--text-muted);
      text-align: center;
    }
  </style>
</head>
<body>
<div class="connect-page">
  <div class="connect-card">

    <img src="<?= APP_BASE ?>/assets/img/logo.png" alt="PsiAiCo"
         style="width:72px;height:72px;filter:drop-shadow(0 2px 8px rgba(0,0,0,.12));">
    <h1>Conectar WhatsApp Business</h1>
    <p>Integre o número WhatsApp da sua clínica ao PsiAiCo em poucos minutos.<br>
       O processo é feito diretamente na janela oficial da Meta — suas credenciais do Facebook nunca passam pelo PsiAiCo.</p>

    <ol class="steps">
      <li>Clique em <strong>Conectar meu WhatsApp</strong>.</li>
      <li>Uma janela <strong>oficial da Meta/Facebook</strong> abrirá — faça login com o perfil que administra seu portfólio empresarial.</li>
      <li>Escolha ou crie a conta WhatsApp Business, informe o número e confirme o código enviado pela Meta.</li>
      <li>Aceite os termos e cadastre a forma de pagamento da sua clínica com a Meta.</li>
      <li>Pronto! O PsiAiCo concluirá a conexão automaticamente.</li>
    </ol>

    <div class="notice">
      🔒 <strong>Segurança:</strong> sua senha do Facebook é digitada <em>somente</em> na janela da Meta,
      nunca neste site. O PsiAiCo recebe apenas uma autorização técnica para enviar mensagens em seu nome.
    </div>

    <button id="btn-conectar" onclick="iniciarConexao()">
      <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
           fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
      </svg>
      Conectar meu WhatsApp
    </button>

    <div id="estado" class="estado" style="display:none;"></div>

  </div>
  <footer>
    PsiAiCo · Contar Informática e Eventos ·
    <a href="<?= APP_PUBLIC_URL ?>/privacidade.html" target="_blank" style="color:inherit;">Privacidade</a> ·
    <a href="<?= APP_PUBLIC_URL ?>/termos.html" target="_blank" style="color:inherit;">Termos</a>
  </footer>
</div>

<!-- SDK do Facebook (carregado de forma assíncrona) -->
<div id="fb-root"></div>
<script>
window.fbAsyncInit = function() {
  FB.init({
    appId   : '<?= META_APP_ID ?>',
    version : '<?= WA_API_VERSION ?>',
    xfbml   : false,
    cookie  : false,
  });
};
(function(d, s, id) {
  var js, fjs = d.getElementsByTagName(s)[0];
  if (d.getElementById(id)) return;
  js = d.createElement(s); js.id = id;
  js.src = 'https://connect.facebook.net/pt_BR/sdk.js';
  fjs.parentNode.insertBefore(js, fjs);
}(document, 'script', 'facebook-jssdk'));

// Dados coletados do evento WA_EMBEDDED_SIGNUP antes do callback do FB.login
var _waIds = { waba_id: '', phone_number_id: '', business_id: '', connection_type: 'api' };

// Escuta mensagens da janela da Meta
window.addEventListener('message', function(evt) {
  if (!evt.origin.includes('facebook.com')) return;
  var data;
  try { data = JSON.parse(evt.data); } catch(e) { return; }
  if (data.type !== 'WA_EMBEDDED_SIGNUP') return;

  if (data.event === 'FINISH' || data.event === 'FINISH_ONLY_WABA'
      || data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
    _waIds.waba_id        = (data.data && data.data.waba_id)
                            || (data.data && data.data.messaging_account_ids && data.data.messaging_account_ids[0])
                            || '';
    _waIds.phone_number_id = (data.data && data.data.phone_number_id) || '';
    _waIds.business_id     = (data.data && data.data.business_id)     || '';
    // Coexistência: evento próprio OU número já estava no app WA Business
    _waIds.connection_type = (data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'
                              || (data.data && data.data.phone_number_id)) ? 'coexistence' : 'api';
  } else if (data.event === 'CANCEL') {
    var step = (data.data && data.data.current_step) ? ' (etapa: ' + data.data.current_step + ')' : '';
    mostrarEstado('O processo foi cancelado' + step + '. Clique em "Conectar meu WhatsApp" para tentar novamente.', 'neutro');
    habilitarBotao(true);
  } else if (data.event === 'ERROR') {
    var msg = (data.data && data.data.error_message) ? data.data.error_message : 'Erro desconhecido.';
    mostrarEstado('Ocorreu um erro: ' + msg + '. Tente novamente ou fale com a Contar.', 'erro');
    habilitarBotao(true);
  }
});

function iniciarConexao() {
  if (typeof FB === 'undefined') {
    mostrarEstado('O SDK do Facebook ainda está carregando. Aguarde um instante e tente novamente.', 'erro');
    return;
  }
  habilitarBotao(false);
  mostrarEstado('<span class="spinner"></span> Aguardando a janela da Meta...', 'neutro');
  _waIds = { waba_id: '', phone_number_id: '', business_id: '', connection_type: 'api' };

  FB.login(function(response) {
    if (response.authResponse && response.authResponse.code) {
      mostrarEstado('<span class="spinner"></span> Conectando...', 'neutro');
      enviarParaBackend(response.authResponse.code);
    } else {
      // Usuário fechou a janela sem concluir
      if (!document.getElementById('estado').textContent.includes('cancelado')) {
        mostrarEstado('Conexão não concluída. Clique em "Conectar meu WhatsApp" para tentar novamente.', 'neutro');
      }
      habilitarBotao(true);
    }
  }, {
    config_id                      : '<?= META_CONFIG_ID ?>',
    response_type                  : 'code',
    override_default_response_type : true,
    extras: {
      version          : 'v4',
      featureType      : 'whatsapp_business_app_onboarding',
      sessionInfoVersion: '3',
    },
  });
}

function enviarParaBackend(code) {
  fetch('<?= APP_BASE ?>/api/whatsapp/embedded-signup.php', {
    method  : 'POST',
    headers : { 'Content-Type': 'application/json' },
    body    : JSON.stringify({
      code            : code,
      waba_id         : _waIds.waba_id,
      phone_number_id : _waIds.phone_number_id,
      business_id     : _waIds.business_id,
      connection_type : _waIds.connection_type,
      link_token      : '<?= htmlspecialchars($link_token) ?>',
    }),
  })
  .then(function(r) { return r.json(); })
  .then(function(data) {
    if (data.ok) {
      mostrarEstado(
        '✅ <strong>WhatsApp conectado com sucesso!</strong><br>' +
        'A Contar entrará em contato para confirmar o funcionamento.',
        'sucesso'
      );
      document.getElementById('btn-conectar').style.display = 'none';
    } else {
      mostrarEstado('❌ ' + (data.message || 'Erro desconhecido.') + '<br>Tente novamente ou fale com a Contar.', 'erro');
      habilitarBotao(true);
    }
  })
  .catch(function() {
    mostrarEstado('❌ Erro de rede. Verifique sua conexão e tente novamente.', 'erro');
    habilitarBotao(true);
  });
}

function mostrarEstado(html, tipo) {
  var el = document.getElementById('estado');
  el.innerHTML = html;
  el.className = 'estado ' + (tipo === 'sucesso' ? 'sucesso' : tipo === 'erro' ? 'erro' : '');
  el.style.display = '';
}

function habilitarBotao(sim) {
  document.getElementById('btn-conectar').disabled = !sim;
}
</script>
</body>
</html>
