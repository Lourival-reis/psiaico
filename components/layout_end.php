    </div><!-- /page-body -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<div id="toast-container"></div>

<script src="<?= APP_BASE ?>/assets/js/app.js"></script>
<?php if (isset($extra_js)): ?>
  <script src="<?= $extra_js ?>"></script>
<?php endif; ?>
<?php if (isset($inline_js)): ?>
  <script><?= $inline_js ?></script>
<?php endif; ?>

<script>
if (window.innerWidth <= 768) {
  document.getElementById('btn-menu-mobile').style.display = 'flex';
}
if (!Auth.isLoggedIn()) {
  location.href = window.APP_BASE + '/pages/login.php';
}
(function() {
  const nome = Auth.user?.nome || Auth.user?.email || '';
  if (nome) {
    const el = document.getElementById('sidebar-user-nome');
    if (el) el.textContent = nome;
  }
})();

// ── Alertas internos ──────────────────────────────────────────────────────────
let _alertasPainel = false;
let _alertasTimer  = null;

function _fmtAlertaTipo(tipo) {
  if (tipo === 'sos')        return '<span style="color:#dc2626;font-weight:700;">🚨 SOS</span>';
  if (tipo === 'comprovante') return '<span style="color:#2563eb;font-weight:700;">📎 Comprovante</span>';
  return tipo;
}
function _fmtAlertaHora(dt) {
  if (!dt) return '';
  const d = new Date(dt.replace(' ', 'T'));
  return d.toLocaleString('pt-BR', { day:'2-digit', month:'2-digit', hour:'2-digit', minute:'2-digit' });
}

async function carregarAlertas() {
  const r = await get('/alertas/index.php').catch(() => null);
  if (!r?.ok) return;
  const lista = document.getElementById('alertas-lista');
  const badge = document.getElementById('alertas-badge');
  const items = r.data || [];

  if (badge) {
    if (items.length) {
      badge.textContent = items.length > 99 ? '99+' : items.length;
      badge.style.display = '';
    } else {
      badge.style.display = 'none';
    }
  }

  if (!lista) return;
  if (!items.length) {
    lista.innerHTML = '<div style="padding:1rem;text-align:center;color:var(--text-muted);font-size:.85rem;">Nenhum alerta pendente.</div>';
    return;
  }
  lista.innerHTML = items.map(a => `
    <div style="padding:.65rem 1rem;border-bottom:1px solid var(--border);font-size:.83rem;line-height:1.5;">
      <div style="display:flex;justify-content:space-between;margin-bottom:.2rem;">
        ${_fmtAlertaTipo(a.tipo)}
        <span style="color:var(--text-muted)">${_fmtAlertaHora(a.created_at)}</span>
      </div>
      <div>${a.mensagem.replace(/</g,'&lt;')}</div>
    </div>
  `).join('');
}

async function marcarAlertasLidos() {
  await put('/alertas/index.php', {});
  carregarAlertas();
  if (document.getElementById('painel-alertas')) {
    document.getElementById('painel-alertas').style.display = 'none';
  }
  _alertasPainel = false;
}

function togglePainelAlertas() {
  const p = document.getElementById('painel-alertas');
  if (!p) return;
  _alertasPainel = !_alertasPainel;
  p.style.display = _alertasPainel ? '' : 'none';
  if (_alertasPainel) carregarAlertas();
}

// Fecha painel ao clicar fora
document.addEventListener('click', e => {
  const btn = document.getElementById('btn-alertas');
  const p   = document.getElementById('painel-alertas');
  if (p && _alertasPainel && !p.contains(e.target) && !btn?.contains(e.target)) {
    p.style.display = 'none';
    _alertasPainel  = false;
  }
});

// Polling a cada 60s
function _iniciarPollingAlertas() {
  carregarAlertas();
  _alertasTimer = setInterval(carregarAlertas, 60000);
}
_iniciarPollingAlertas();
</script>
</body>
</html>
