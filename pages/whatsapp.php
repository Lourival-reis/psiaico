<?php
$titulo         = 'WhatsApp';
$pagina_atual   = 'whatsapp';
$usuario_perfil = 'admin';
$usuario_nome   = '';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Agente WhatsApp</h1>
  <button class="btn btn-primary" id="btn-salvar" onclick="salvar()">Salvar alterações</button>
</div>

<div class="card" style="margin-bottom:1.5rem;">
  <div class="card-header">
    <span class="card-title">Integração Meta WhatsApp Cloud API</span>
  </div>

  <div id="alert-ok" class="alert alert-success hidden">Configurações salvas com sucesso.</div>

  <form id="form-wa" autocomplete="off">

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Phone Number ID <span style="color:var(--danger)">*</span></label>
        <input type="text" id="wa_phone_number_id" class="form-control"
               placeholder="Ex.: 123456789012345"
               autocomplete="off">
        <div class="form-hint">Encontrado em Meta for Developers → Seu App → WhatsApp → Configuração de API.</div>
      </div>
      <div class="form-group">
        <label class="form-label">Token de acesso permanente <span style="color:var(--danger)">*</span></label>
        <div style="display:flex;gap:.5rem;">
          <input type="password" id="wa_access_token" class="form-control"
                 placeholder="Token do usuário do sistema"
                 autocomplete="new-password">
          <button type="button" class="btn btn-secondary" onclick="toggleToken()"
                  id="btn-token-vis" title="Mostrar/ocultar">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                 fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
              <circle cx="12" cy="12" r="3"/>
            </svg>
          </button>
        </div>
        <div class="form-hint">Gere um token permanente em Meta for Developers (não expire nunca).</div>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Nome do agente</label>
        <input type="text" id="wa_nome_agente" class="form-control"
               placeholder="Ex.: Sofia" maxlength="50">
        <div class="form-hint">Nome com que a IA se apresenta nas mensagens.</div>
      </div>
      <div class="form-group">
        <div class="form-check mt-3">
          <input type="checkbox" id="wa_ativo">
          <label class="form-label" for="wa_ativo" style="margin:0">Agente ativo</label>
        </div>
        <div class="form-hint">Desative para pausar o atendimento automático sem apagar as configurações.</div>
      </div>
    </div>

  </form>
</div>

<div class="card" style="margin-bottom:1.5rem;">
  <div class="card-header">
    <span class="card-title">Prompt de atendimento da clínica</span>
  </div>
  <p style="margin:.75rem 0 .5rem;font-size:.85rem;color:var(--text-secondary);">
    Instruções genéricas que moldam o comportamento do agente: tom de voz, horários de funcionamento,
    regras de atendimento, informações sobre a clínica. Não repita aqui dados já cadastrados
    (profissionais, horários, valores) — o agente consulta esses dados automaticamente.
  </p>
  <div class="form-group">
    <textarea id="wa_prompt_clinica" class="form-control" rows="8"
              placeholder="Ex.:
Atendemos de segunda a sexta, das 8h às 18h. Não realizamos atendimentos em feriados.
Somos especializados em psicologia clínica para adultos e adolescentes.
Sempre se apresente pelo nome e pergunte como pode ajudar.
Em caso de crise ou emergência, oriente imediatamente o CVV (188) e encerre o atendimento automático.
Não forneça previsão de retorno para cancelamentos — informe que a equipe entrará em contato."
              style="resize:vertical;font-size:.88rem;"></textarea>
    <div class="form-hint">Sem limite fixo de tamanho. Seja objetivo — instruções claras e diretas funcionam melhor.</div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">URL do Webhook</span>
  </div>
  <p style="margin:.75rem 0 .25rem;font-size:.85rem;color:var(--text-secondary);">
    Registre esta URL no painel Meta for Developers → Produtos → WhatsApp → Configuração → Webhooks:
  </p>
  <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;">
    <code id="webhook-url" style="background:var(--bg);border:1px solid var(--border);border-radius:6px;padding:.5rem .75rem;font-size:.82rem;word-break:break-all;flex:1;"></code>
    <button class="btn btn-secondary" onclick="copiarUrl()" style="white-space:nowrap;">Copiar URL</button>
  </div>
  <p style="margin:.75rem 0 0;font-size:.85rem;color:var(--text-secondary);">
    Token de verificação do webhook:&nbsp;<code><?= htmlspecialchars(defined('WA_VERIFY_TOKEN') ? WA_VERIFY_TOKEN : 'psiaico_wh_2026') ?></code>
  </p>
  <p style="margin:.5rem 0 0;font-size:.82rem;color:var(--text-muted);">
    Campos assinados: <strong>messages</strong>
  </p>
</div>

<div class="card" style="margin-top:1.5rem;">
  <div class="card-header">
    <span class="card-title">Manutenção</span>
  </div>
  <p style="margin:.75rem 0 .75rem;font-size:.85rem;color:var(--text-secondary);">
    Zera o histórico e contexto de todas as conversas WhatsApp da clínica.
    Use quando precisar reiniciar o agente (ex: após alterar configurações, corrigir pacientes ou resolver inconsistências).
    Os pacientes e sessões <strong>não</strong> são afetados.
  </p>
  <button class="btn btn-danger" onclick="zerarConversas()">Zerar conversas WhatsApp</button>
</div>

<script>
// Exibe a URL do webhook dinamicamente
(function () {
  const base   = window.APP_BASE || '';
  const origin = window.location.origin;
  document.getElementById('webhook-url').textContent = origin + base + '/api/whatsapp/webhook.php';
})();

function copiarUrl() {
  const url = document.getElementById('webhook-url').textContent;
  navigator.clipboard.writeText(url).then(() => toast('URL copiada!', 'success'));
}

function toggleToken() {
  const inp = document.getElementById('wa_access_token');
  inp.type  = inp.type === 'password' ? 'text' : 'password';
}

const CAMPOS_TEXT = ['wa_phone_number_id', 'wa_access_token', 'wa_nome_agente', 'wa_prompt_clinica'];
const CAMPOS_BOOL = ['wa_ativo'];

async function carregar() {
  const res = await get('/configuracoes/index.php');
  if (!res?.ok) return;
  res.data.forEach(({ chave, valor }) => {
    const el = document.getElementById(chave);
    if (!el) return;
    if (CAMPOS_BOOL.includes(chave)) {
      el.checked = valor === '1' || valor === 'true';
    } else {
      el.value = valor;
    }
  });
}

async function salvar() {
  const btn = document.getElementById('btn-salvar');
  btn.disabled = true;

  const dados = {};
  CAMPOS_TEXT.forEach(c => {
    const el = document.getElementById(c);
    if (el) dados[c] = el.value.trim();
  });
  CAMPOS_BOOL.forEach(c => {
    const el = document.getElementById(c);
    if (el) dados[c] = el.checked ? '1' : '0';
  });

  // Não enviar token em branco (mantém o atual se não alterado)
  if (!dados.wa_access_token) delete dados.wa_access_token;

  const res = await post('/configuracoes/index.php', dados);
  btn.disabled = false;

  if (res?.ok) {
    const alerta = document.getElementById('alert-ok');
    alerta.classList.remove('hidden');
    setTimeout(() => alerta.classList.add('hidden'), 3000);
    toast('Configurações salvas.', 'success');
  } else {
    toast(res?.message || 'Erro ao salvar.', 'error');
  }
}

async function zerarConversas() {
  const ok = await confirmarExclusao(
    'Zerar conversas WhatsApp',
    '<p>Isso apagará o histórico e contexto de <strong>todas</strong> as conversas WhatsApp desta clínica.</p>' +
    '<p style="color:var(--text-muted);font-size:.875rem;">Pacientes e sessões não serão afetados.</p>'
  );
  if (!ok) return;
  const res = await del('/whatsapp/conversas.php');
  if (res?.ok) {
    toast(`${res.data?.total ?? 0} conversa(s) zerada(s).`, 'success');
  } else {
    toast(res?.message || 'Erro ao zerar conversas.', 'error');
  }
}

document.addEventListener('DOMContentLoaded', carregar);
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
