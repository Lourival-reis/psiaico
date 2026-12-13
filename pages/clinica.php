<?php
$titulo       = 'Clínica';
$pagina_atual = 'clinica';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Configurações da Clínica</h1>
  <button class="btn btn-primary" id="btn-salvar" onclick="salvar()">Salvar alterações</button>
</div>

<div id="alert-ok" class="alert alert-success hidden">Configurações salvas com sucesso.</div>

<div class="card" style="margin-bottom:1.5rem;">
  <div class="card-header">
    <span class="card-title">Padrões de Telefone</span>
  </div>
  <p style="margin:.75rem 0 .75rem;font-size:.85rem;color:var(--text-secondary);">
    Usados como fallback quando um telefone é registrado sem código do país ou sem DDD.
    O agente WhatsApp também usa esses valores ao normalizar números recebidos.
  </p>
  <div class="form-row">
    <div class="form-group">
      <label class="form-label">Código do país padrão</label>
      <input type="text" class="form-control" id="fone_cod_pais_padrao"
             placeholder="55" maxlength="5" style="max-width:120px;">
      <div class="form-hint">Código internacional sem o +. Ex.: 55 para Brasil.</div>
    </div>
    <div class="form-group">
      <label class="form-label">DDD padrão</label>
      <input type="text" class="form-control" id="fone_ddd_padrao"
             placeholder="Ex.: 31" maxlength="4" style="max-width:120px;">
      <div class="form-hint">Aplicado quando o número tem apenas 8 dígitos (sem DDD).</div>
    </div>
  </div>
</div>

<!-- ── Google Calendar / Meet ─────────────────────────────────────────────── -->
<div class="card" style="margin-bottom:1.5rem;">
  <div class="card-header">
    <span class="card-title">Google Calendar / Meet</span>
    <span id="gc-status-badge" style="font-size:.78rem;padding:.2rem .6rem;border-radius:999px;background:#e9e9e9;color:#666;">
      Verificando…
    </span>
  </div>
  <p style="margin:.75rem 0 .75rem;font-size:.85rem;color:var(--text-secondary);">
    Ao criar uma sessão, um evento é adicionado automaticamente ao Google Calendar
    com um link do Google Meet. Configure as credenciais OAuth2 do seu projeto Google Cloud e clique em
    <strong>Conectar conta Google</strong>.
  </p>

  <?php if (!empty($_GET['google_success'])): ?>
  <div class="alert alert-success" style="margin-bottom:1rem;">Conta Google conectada com sucesso.</div>
  <?php elseif (!empty($_GET['google_error'])): ?>
  <div class="alert alert-danger" style="margin-bottom:1rem;">Erro ao conectar: <?= htmlspecialchars($_GET['google_error']) ?></div>
  <?php endif; ?>

  <div class="form-row">
    <div class="form-group" style="flex:1;min-width:220px;">
      <label class="form-label">Client ID</label>
      <input type="text" class="form-control" id="google_client_id" placeholder="…apps.googleusercontent.com">
    </div>
    <div class="form-group" style="flex:1;min-width:220px;">
      <label class="form-label">Client Secret</label>
      <div style="display:flex;gap:.4rem;">
        <input type="password" class="form-control" id="google_client_secret" placeholder="GOCSPX-…" style="flex:1;">
        <button type="button" class="btn btn-outline" style="padding:.4rem .7rem;"
                onclick="toggleSecret('google_client_secret', this)" title="Mostrar/ocultar">&#128065;</button>
      </div>
    </div>
  </div>
  <div class="form-row">
    <div class="form-group" style="flex:1;min-width:220px;">
      <label class="form-label">Calendar ID</label>
      <input type="text" class="form-control" id="google_calendar_id" placeholder="primary">
      <div class="form-hint">Deixe em branco para usar o calendário principal.</div>
    </div>
    <div class="form-group" style="flex:1;min-width:220px;justify-content:flex-end;display:flex;align-items:flex-end;">
      <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.9rem;">
        <input type="checkbox" id="google_meet_enabled" value="1" style="width:16px;height:16px;">
        Criar link Google Meet automaticamente
      </label>
    </div>
  </div>

  <div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-top:.5rem;align-items:center;">
    <button class="btn btn-outline" onclick="salvarGoogle()">Salvar credenciais</button>
    <button class="btn btn-primary" id="btn-gc-conectar" onclick="conectarGoogle()">Conectar conta Google</button>
    <button class="btn btn-danger" id="btn-gc-desconectar" style="display:none;" onclick="desconectarGoogle()">Desconectar</button>
    <span id="gc-account-email" style="display:none;font-size:.82rem;color:var(--text-secondary);"></span>
  </div>
</div>

<script>
const CAMPOS = ['fone_cod_pais_padrao', 'fone_ddd_padrao'];
const CAMPOS_GOOGLE = ['google_client_id', 'google_client_secret', 'google_calendar_id', 'google_meet_enabled'];

function toggleSecret(id, btn) {
  const el = document.getElementById(id);
  if (el.type === 'password') { el.type = 'text'; btn.textContent = '🙈'; }
  else { el.type = 'password'; btn.innerHTML = '&#128065;'; }
}

async function carregar() {
  const res = await get('/configuracoes/index.php');
  if (!res?.ok) return;

  let hasRefresh = false;
  let accountEmail = '';
  res.data.forEach(({ chave, valor }) => {
    if (chave === 'google_refresh_token' && valor) hasRefresh = true;
    if (chave === 'google_account_email' && valor) accountEmail = valor;
    const el = document.getElementById(chave);
    if (!el) return;
    if (el.type === 'checkbox') {
      el.checked = (valor === '1' || valor === 1 || valor === true);
    } else {
      el.value = valor;
    }
  });

  // Garante que google_meet_enabled fique marcado por padrão se não existir ainda
  const meetEl = document.getElementById('google_meet_enabled');
  if (meetEl && !res.data.find(r => r.chave === 'google_meet_enabled')) {
    meetEl.checked = true;
  }

  _atualizarStatusGc(hasRefresh, accountEmail);
}

function _atualizarStatusGc(connected, email = '') {
  const badge    = document.getElementById('gc-status-badge');
  const btnConn  = document.getElementById('btn-gc-conectar');
  const btnDisc  = document.getElementById('btn-gc-desconectar');
  const emailEl  = document.getElementById('gc-account-email');
  if (connected) {
    badge.textContent = 'Conectado';
    badge.style.background = '#d1fae5';
    badge.style.color = '#065f46';
    btnConn.style.display  = 'none';
    btnDisc.style.display  = '';
    if (emailEl) {
      emailEl.textContent = email || '';
      emailEl.style.display = email ? '' : 'none';
    }
  } else {
    badge.textContent = 'Não conectado';
    badge.style.background = '#e9e9e9';
    badge.style.color = '#666';
    btnConn.style.display  = '';
    btnDisc.style.display  = 'none';
    if (emailEl) emailEl.style.display = 'none';
  }
}

async function salvar() {
  const btn = document.getElementById('btn-salvar');
  btn.disabled = true;
  const dados = {};
  CAMPOS.forEach(c => {
    const el = document.getElementById(c);
    if (el) dados[c] = el.value.trim();
  });
  const res = await post('/configuracoes/index.php', dados);
  btn.disabled = false;
  if (res?.ok) {
    document.getElementById('alert-ok').classList.remove('hidden');
    setTimeout(() => document.getElementById('alert-ok').classList.add('hidden'), 3000);
    toast('Configurações salvas.', 'success');
  } else {
    toast(res?.message || 'Erro ao salvar.', 'error');
  }
}

async function salvarGoogle() {
  const dados = {};
  CAMPOS_GOOGLE.forEach(c => {
    const el = document.getElementById(c);
    if (!el) return;
    if (el.type === 'checkbox') dados[c] = el.checked ? '1' : '0';
    else if (el.value.trim()) dados[c] = el.value.trim();
  });
  // Garante google_calendar_id mesmo vazio (padrão "primary")
  if (!dados['google_calendar_id']) dados['google_calendar_id'] = 'primary';

  const res = await post('/configuracoes/index.php', dados);
  if (res?.ok) toast('Credenciais Google salvas.', 'success');
  else toast(res?.message || 'Erro ao salvar.', 'error');
}

function conectarGoogle() {
  const token = Auth.token || '';
  window.location.href = (window.APP_BASE || '') + '/api/google/connect.php?t=' + encodeURIComponent(token);
}

async function desconectarGoogle() {
  if (!confirm('Deseja desconectar a conta Google? O link Meet não será mais gerado automaticamente.')) return;
  const res = await del('/google/connect.php');
  if (res?.ok) {
    _atualizarStatusGc(false);
    toast('Conta Google desconectada.', 'success');
  } else {
    toast(res?.message || 'Erro ao desconectar.', 'error');
  }
}

document.addEventListener('DOMContentLoaded', carregar);
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
