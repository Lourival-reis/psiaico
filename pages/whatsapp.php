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

<!-- ── Embedded Signup — clínicas conectadas ─────────────────────────────── -->
<div class="card" style="margin-top:1.5rem;">
  <div class="card-header" style="display:flex;align-items:center;gap:.75rem;">
    <span class="card-title" style="flex:1;">Clínicas Conectadas (Embedded Signup)</span>
    <button class="btn btn-sm btn-primary" onclick="gerarLink()">+ Gerar link de conexão</button>
  </div>
  <p style="margin:.5rem 0 .75rem;font-size:.85rem;color:var(--text-secondary);">
    Clínicas que conectaram o próprio número WhatsApp Business via onboarding.
    O <strong>link de conexão</strong> é enviado para a clínica — ela clica, autentica com a Meta e o número é vinculado automaticamente.
  </p>

  <div id="alert-es" class="alert hidden" style="margin:.5rem 0;"></div>

  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th>Número</th>
          <th>Nome</th>
          <th>Clínica</th>
          <th>Tipo</th>
          <th>Status</th>
          <th>Conectado em</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-contas">
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: gerar link de conexão -->
<div class="modal-overlay" id="modal-gerar-link">
  <div class="modal" style="max-width:420px;">
    <div class="modal-header">
      <h2 class="modal-title">Gerar Link de Conexão</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-gerar-link')">✕</button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Clínica</label>
        <select class="form-control" id="gl-clinica-id">
          <option value="">— Sem vínculo (admin associará depois) —</option>
        </select>
        <div class="form-hint">Se a clínica já estiver cadastrada, selecione para vincular automaticamente ao concluir.</div>
      </div>
      <div id="gl-resultado" style="display:none;margin-top:1rem;">
        <label class="form-label">Link gerado</label>
        <div style="display:flex;gap:.5rem;align-items:center;">
          <input type="text" id="gl-link" class="form-control" readonly style="font-size:.8rem;">
          <button class="btn btn-secondary" onclick="copiarLink()" style="white-space:nowrap;">Copiar</button>
        </div>
        <div class="form-hint">Envie este link para a clínica. Válido para uma única conexão.</div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('modal-gerar-link')">Fechar</button>
      <button class="btn btn-primary" id="btn-gl-gerar" onclick="confirmarGerarLink()">Gerar</button>
    </div>
  </div>
</div>

<!-- Modal: mensagem de teste -->
<div class="modal-overlay" id="modal-teste-wa">
  <div class="modal" style="max-width:380px;">
    <div class="modal-header">
      <h2 class="modal-title">Enviar Mensagem de Teste</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-teste-wa')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="teste-conta-id">
      <div class="form-group">
        <label class="form-label">Número de destino (com DDI)</label>
        <input type="text" class="form-control" id="teste-numero" placeholder="5511999999999">
        <div class="form-hint">Informe com código do país, sem + ou espaços.</div>
      </div>
      <div id="teste-result" style="display:none;margin-top:.75rem;font-size:.88rem;"></div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('modal-teste-wa')">Cancelar</button>
      <button class="btn btn-primary" onclick="enviarTeste()">Enviar</button>
    </div>
  </div>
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

document.addEventListener('DOMContentLoaded', () => { carregar(); carregarContas(); });

// ── Embedded Signup ───────────────────────────────────────────────────────────
const STATUS_LABEL = {
  connected    : '<span class="badge badge-green">Conectado</span>',
  pending      : '<span class="badge badge-yellow">Pendente</span>',
  error        : '<span class="badge badge-red">Erro</span>',
  disconnected : '<span class="badge badge-gray">Desconectado</span>',
};
const TIPO_LABEL = { api: 'API (exclusivo)', coexistence: 'Coexistência' };

async function carregarContas() {
  const r = await get('/whatsapp/contas.php');
  const tbody = document.getElementById('tbody-contas');
  if (!r?.ok || !r.data?.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Nenhuma clínica conectada ainda.</td></tr>';
    return;
  }
  tbody.innerHTML = r.data.map(c => `
    <tr>
      <td>${c.display_phone_number || c.phone_number_id}</td>
      <td>${c.display_name || '—'}</td>
      <td>${c.clinica_nome || '<em style="color:var(--text-muted)">sem vínculo</em>'}</td>
      <td style="font-size:.82rem;">${TIPO_LABEL[c.connection_type] || c.connection_type}</td>
      <td>${STATUS_LABEL[c.status] || c.status}${c.error_step ? `<br><small style="color:var(--danger)">${c.error_step}</small>` : ''}</td>
      <td style="font-size:.82rem;">${c.connected_at ? c.connected_at.slice(0,16).replace('T',' ') : '—'}</td>
      <td>
        <div class="td-actions">
          ${c.link_conexao ? `<button class="btn-action" data-hint="Copiar link" onclick="navigator.clipboard.writeText('${c.link_conexao}').then(()=>toast('Link copiado!','success'))">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
          </button>` : ''}
          <button class="btn-action" data-hint="Testar envio" onclick="abrirTeste(${c.id})">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          </button>
          ${c.status !== 'disconnected' ? `<button class="btn-action" data-hint="Desconectar" onclick="desconectar(${c.id})" style="color:var(--danger)">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
          </button>` : ''}
        </div>
      </td>
    </tr>
  `).join('');
}

async function gerarLink() {
  // Carrega clínicas no select
  const sel = document.getElementById('gl-clinica-id');
  if (sel.options.length === 1) {
    const rc = await get('/clinicas/index.php');
    if (rc?.ok) rc.data.forEach(c => {
      sel.innerHTML += `<option value="${c.id}">${c.razao_social}</option>`;
    });
  }
  document.getElementById('gl-resultado').style.display = 'none';
  openModal('modal-gerar-link');
}

async function confirmarGerarLink() {
  const clinica_id = document.getElementById('gl-clinica-id').value;
  const btn = document.getElementById('btn-gl-gerar');
  btn.disabled = true;
  const r = await post('/whatsapp/contas.php', { action: 'gerar_link', clinica_id: clinica_id ? parseInt(clinica_id) : null });
  btn.disabled = false;
  if (r?.ok) {
    document.getElementById('gl-link').value = r.data.link;
    document.getElementById('gl-resultado').style.display = '';
    toast('Link gerado!', 'success');
  } else {
    toast(r?.message || 'Erro ao gerar link', 'error');
  }
}

function copiarLink() {
  const val = document.getElementById('gl-link').value;
  navigator.clipboard.writeText(val).then(() => toast('Link copiado!', 'success'));
}

function abrirTeste(contaId) {
  document.getElementById('teste-conta-id').value = contaId;
  document.getElementById('teste-numero').value   = '';
  document.getElementById('teste-result').style.display = 'none';
  openModal('modal-teste-wa');
}

async function enviarTeste() {
  const conta_id = document.getElementById('teste-conta-id').value;
  const numero   = document.getElementById('teste-numero').value.replace(/\D/g,'');
  const res_el   = document.getElementById('teste-result');
  if (!numero) { toast('Informe o número de destino', 'error'); return; }
  const r = await post('/whatsapp/contas.php', { action: 'testar', conta_id: parseInt(conta_id), numero });
  res_el.textContent = r?.message || 'Sem resposta';
  res_el.style.color = r?.ok ? 'var(--success)' : 'var(--danger)';
  res_el.style.display = '';
}

async function desconectar(id) {
  const ok = await confirmarExclusao(
    'Desconectar WhatsApp',
    '<p>Isso marcará a conta como <strong>desconectada</strong> no PsiAiCo e encerrará o atendimento automático por este número.</p>' +
    '<p style="color:var(--text-muted);font-size:.875rem;">Para revogar de verdade o acesso, acesse as configurações da Meta na conta da clínica.</p>'
  );
  if (!ok) return;
  const r = await del('/whatsapp/contas.php?id=' + id);
  if (r?.ok) { toast('Conta desconectada.', 'success'); carregarContas(); }
  else toast(r?.message || 'Erro', 'error');
}
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
