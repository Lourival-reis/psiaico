<?php
$titulo        = 'Minha Conta';
$pagina_atual  = 'minha-conta';
$usuario_perfil = 'psicologa';
$usuario_nome   = '';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Minha Conta</h1>
</div>

<div style="max-width:600px;">

  <!-- Google Calendar -->
  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-header" style="display:flex;align-items:center;gap:.6rem;">
      <svg width="20" height="20" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M43.6 20.1H42V20H24v8h11.3C33.9 32.2 29.4 35 24 35c-6.1 0-11-4.9-11-11s4.9-11 11-11c2.8 0 5.3 1 7.2 2.7l5.7-5.7C33.6 7.1 29.1 5 24 5 13 5 4 14 4 25s9 20 20 20 20-9 20-20c0-1.3-.1-2.6-.4-3.9z" fill="#FFC107"/>
        <path d="M6.3 15.5l6.6 4.8C14.6 16.6 19 14 24 14c2.8 0 5.3 1 7.2 2.7l5.7-5.7C33.6 7.1 29.1 5 24 5c-7.6 0-14.3 4.3-17.7 10.5z" fill="#FF3D00"/>
        <path d="M24 45c5 0 9.5-1.9 12.9-5l-6-5.1A11.9 11.9 0 0 1 24 37c-5.3 0-9.8-3.6-11.3-8.5l-6.6 5C9.5 40.5 16.2 45 24 45z" fill="#4CAF50"/>
        <path d="M43.6 20.1H42V20H24v8h11.3c-.7 2-2 3.7-3.7 5l6 5.1C37.3 35.9 44 31 44 25c0-1.3-.1-2.6-.4-3.9z" fill="#1976D2"/>
      </svg>
      <strong>Google Calendar</strong>
    </div>
    <div style="padding:1rem 1.25rem;">
      <p style="color:var(--text-muted);font-size:.875rem;margin-bottom:1rem;">
        Conecte sua conta Google para sincronizar automaticamente suas sessões e bloqueios
        com o Google Calendar. Seus compromissos externos também bloquearão horários no sistema,
        evitando conflitos.
      </p>
      <div id="google-sync-status">
        <p style="color:var(--text-muted);font-size:.85rem;">Carregando...</p>
      </div>
    </div>
  </div>

</div>

<?php
$inline_js = <<<'JS'

async function carregarStatus() {
  const r = await get('/psicologas/item.php?me=1');
  if (!r?.ok) {
    document.getElementById('google-sync-status').innerHTML =
      '<p style="color:var(--danger);">Não foi possível carregar seus dados.</p>';
    return;
  }
  renderStatus(r.data);
}

function renderStatus(psi) {
  const div    = document.getElementById('google-sync-status');
  const psiId  = psi.id;
  const conectado = !!(psi.google_account_email);

  if (!conectado) {
    div.innerHTML = `
      <button class="btn btn-outline" onclick="conectar(${psiId})">
        Conectar Google Calendar
      </button>
      <p style="color:var(--text-muted);font-size:.8rem;margin-top:.5rem;">
        Você será redirecionada para o Google para autorizar o acesso.
      </p>`;
    return;
  }

  div.innerHTML = `
    <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:.75rem;">
      <span class="badge badge-green">Conectado</span>
      <span style="font-size:.875rem;color:var(--text-muted);">${psi.google_account_email}</span>
    </div>
    <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.9rem;margin-bottom:.75rem;">
      <input type="checkbox" id="sync-toggle" ${psi.google_sync_enabled ? 'checked' : ''}
             onchange="toggleSync(${psiId}, this.checked)">
      Sincronização ativa
    </label>
    <p style="font-size:.8rem;color:var(--text-muted);margin-bottom:.75rem;">
      Quando ativa: sessões e bloqueios criados aqui aparecem no seu Google Calendar,
      e seus eventos do Google bloqueiam horários para novos agendamentos.
    </p>
    <button class="btn btn-ghost btn-sm" style="color:var(--danger);" onclick="desconectar(${psiId})">
      Desconectar Google Calendar
    </button>`;
}

function conectar(psiId) {
  const token = Auth.token;
  if (!token) { toast('Sessão expirada. Faça login novamente.', 'error'); return; }
  window.location.href = `${window.APP_BASE}/api/google/psicologa_connect.php?t=${encodeURIComponent(token)}`;
}

async function toggleSync(psiId, enabled) {
  const r = await fetch(`${window.APP_BASE}/api/google/psicologa_connect.php`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + Auth.token },
    body: JSON.stringify({ google_sync_enabled: enabled }),
  }).then(res => res.json()).catch(() => null);
  if (!r?.ok) toast('Erro ao alterar sincronização.', 'error');
  else toast(enabled ? 'Sincronização ativada.' : 'Sincronização pausada.', 'success');
}

async function desconectar(psiId) {
  if (!confirm('Desconectar o Google Calendar? Suas sessões e bloqueios não serão mais sincronizados.')) return;
  const r = await fetch(`${window.APP_BASE}/api/google/psicologa_connect.php`, {
    method: 'DELETE',
    headers: { 'Authorization': 'Bearer ' + Auth.token },
  }).then(res => res.json()).catch(() => null);
  if (r?.ok) { toast('Google Calendar desconectado.', 'success'); carregarStatus(); }
  else toast('Erro ao desconectar.', 'error');
}

// Exibe resultado do callback OAuth
(function() {
  const params = new URLSearchParams(window.location.search);
  if (params.get('google_psi_success')) {
    toast('Google Calendar conectado com sucesso!', 'success');
    history.replaceState({}, '', window.location.pathname);
  } else if (params.get('google_psi_error')) {
    toast('Erro ao conectar Google: ' + params.get('google_psi_error'), 'error');
    history.replaceState({}, '', window.location.pathname);
  }
})();

carregarStatus();
JS;
include __DIR__ . '/../components/layout_end.php';
