<?php
$titulo       = 'CRM — WhatsApp';
$pagina_atual = 'crm';
include __DIR__ . '/../components/layout.php';
?>

<style>
/* ── CRM Page Styles ─────────────────────────────────────── */
.crm-toolbar {
  display: flex;
  align-items: center;
  gap: .75rem;
  flex-wrap: wrap;
  margin-bottom: 1.25rem;
}
.crm-toolbar .search-input {
  flex: 1;
  min-width: 180px;
}
.crm-view-toggle {
  display: flex;
  border: 1px solid var(--border);
  border-radius: 6px;
  overflow: hidden;
}
.crm-view-toggle button {
  padding: .4rem .75rem;
  background: none;
  border: none;
  cursor: pointer;
  color: var(--text-secondary);
  font-size: .82rem;
  transition: background .15s;
}
.crm-view-toggle button.active {
  background: var(--primary);
  color: #fff;
}

/* Kanban */
.kanban-board {
  display: flex;
  gap: 1rem;
  overflow-x: auto;
  padding-bottom: 1rem;
  align-items: flex-start;
}
.kanban-col {
  flex: 0 0 260px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 10px;
  overflow: hidden;
}
.kanban-col-header {
  display: flex;
  align-items: center;
  gap: .5rem;
  padding: .65rem .9rem;
  font-weight: 600;
  font-size: .82rem;
  border-bottom: 2px solid;
}
.kanban-col-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  flex-shrink: 0;
}
.kanban-col-count {
  margin-left: auto;
  background: rgba(0,0,0,.08);
  border-radius: 10px;
  padding: 1px 7px;
  font-size: .75rem;
}
.kanban-cards {
  padding: .5rem;
  min-height: 60px;
  display: flex;
  flex-direction: column;
  gap: .5rem;
}

/* Lead Card */
.lead-card {
  background: #fff;
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: .7rem .85rem;
  cursor: pointer;
  transition: box-shadow .15s, transform .1s;
}
.lead-card:hover {
  box-shadow: 0 2px 10px rgba(0,0,0,.1);
  transform: translateY(-1px);
}
.lead-card-name {
  font-weight: 600;
  font-size: .88rem;
  color: var(--text-primary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.lead-card-phone {
  font-size: .75rem;
  color: var(--text-muted);
  margin-top: 1px;
}
.lead-card-preview {
  font-size: .78rem;
  color: var(--text-secondary);
  margin-top: .35rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.lead-card-footer {
  display: flex;
  align-items: center;
  gap: .4rem;
  margin-top: .4rem;
  flex-wrap: wrap;
}
.janela-badge {
  font-size: .68rem;
  font-weight: 600;
  border-radius: 4px;
  padding: 1px 5px;
  margin-left: auto;
  white-space: nowrap;
}
.janela-verde  { background: #d1fae5; color: #065f46; }
.janela-amarelo{ background: #fef3c7; color: #92400e; }
.janela-vermelho{ background: #fee2e2; color: #991b1b; }
.ia-badge {
  font-size: .68rem;
  background: #f3e8ff;
  color: #6d28d9;
  border-radius: 4px;
  padding: 1px 5px;
}
.conv-badge {
  font-size: .68rem;
  font-weight: 600;
  background: #fef3c7;
  color: #92400e;
  border: 1px solid #fcd34d;
  border-radius: 4px;
  padding: 1px 6px;
  white-space: nowrap;
}
.lead-card-conv {
  border-left: 3px solid #f59e0b;
  background: #fffbeb;
}
.lead-row-conv {
  border-left: 3px solid #f59e0b;
  background: #fffbeb;
}

/* Lista */
.crm-list { display: flex; flex-direction: column; gap: .4rem; }
.lead-row {
  display: grid;
  grid-template-columns: 2fr 1.2fr 1.5fr 1fr auto;
  align-items: center;
  gap: .75rem;
  background: #fff;
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: .6rem 1rem;
  cursor: pointer;
  transition: box-shadow .15s;
  font-size: .85rem;
}
.lead-row:hover { box-shadow: 0 1px 6px rgba(0,0,0,.08); }
.lead-row-header {
  display: grid;
  grid-template-columns: 2fr 1.2fr 1.5fr 1fr auto;
  gap: .75rem;
  padding: .3rem 1rem;
  font-size: .75rem;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: .05em;
}

/* Tags inline */
.tags-inline { display: flex; gap: .3rem; flex-wrap: wrap; }
.tag-pill {
  font-size: .68rem;
  font-weight: 500;
  border-radius: 10px;
  padding: 2px 7px;
  color: #fff;
  white-space: nowrap;
}

/* ── Drawer ───────────────────────────────────────────────── */
.crm-drawer-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,.35);
  z-index: 400;
  display: none;
}
.crm-drawer-overlay.open { display: block; }
.crm-drawer {
  position: fixed;
  top: 0;
  right: -540px;
  width: 520px;
  max-width: 100vw;
  height: 100vh;
  background: #fff;
  z-index: 401;
  display: flex;
  flex-direction: column;
  box-shadow: -4px 0 24px rgba(0,0,0,.12);
  transition: right .25s cubic-bezier(.4,0,.2,1);
}
.crm-drawer.open { right: 0; }

.drawer-header {
  padding: 1rem 1.25rem .75rem;
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}
.drawer-header-top {
  display: flex;
  align-items: flex-start;
  gap: .75rem;
  margin-bottom: .75rem;
}
.drawer-title {
  flex: 1;
}
.drawer-title h3 {
  margin: 0;
  font-size: 1rem;
  font-weight: 700;
}
.drawer-title small {
  font-size: .78rem;
  color: var(--text-muted);
}
.drawer-controls {
  display: flex;
  gap: .5rem;
  align-items: center;
  flex-wrap: wrap;
}
.drawer-controls select {
  font-size: .82rem;
  padding: .3rem .5rem;
  border: 1px solid var(--border);
  border-radius: 6px;
  background: var(--bg);
  color: var(--text-primary);
  cursor: pointer;
}
.btn-ia-toggle {
  font-size: .78rem;
  padding: .3rem .65rem;
  border-radius: 6px;
  border: 1px solid;
  cursor: pointer;
  font-weight: 600;
  transition: background .15s;
}
.btn-ia-ativa {
  background: #d1fae5;
  border-color: #10b981;
  color: #065f46;
}
.btn-ia-pausada {
  background: #f3e8ff;
  border-color: #8b5cf6;
  color: #6d28d9;
}

/* Tags no drawer */
.drawer-tags {
  display: flex;
  gap: .3rem;
  flex-wrap: wrap;
  align-items: center;
  margin-top: .4rem;
}
.tag-pill-add {
  font-size: .72rem;
  border: 1px dashed var(--border);
  border-radius: 10px;
  padding: 2px 8px;
  cursor: pointer;
  color: var(--text-muted);
  background: none;
  transition: border-color .15s;
}
.tag-pill-add:hover { border-color: var(--primary); color: var(--primary); }

/* Timeline */
.timeline-body {
  flex: 1;
  overflow-y: auto;
  padding: .75rem 1.25rem;
  display: flex;
  flex-direction: column;
  gap: .6rem;
}
.tl-item { display: flex; flex-direction: column; }
.tl-item.wa-paciente { align-items: flex-start; }
.tl-item.wa-ia       { align-items: flex-end; }
.tl-item.wa-humano   { align-items: flex-end; }
.tl-item.evento      { align-items: center; }
.tl-item.nota_interna{ align-items: stretch; }

.tl-bubble {
  max-width: 80%;
  padding: .5rem .75rem;
  border-radius: 10px;
  font-size: .84rem;
  line-height: 1.45;
  white-space: pre-wrap;
  word-break: break-word;
}
.tl-item.wa-paciente .tl-bubble {
  background: #f1f5f9;
  border-bottom-left-radius: 2px;
}
.tl-item.wa-ia .tl-bubble {
  background: var(--primary);
  color: #fff;
  border-bottom-right-radius: 2px;
}
.tl-item.wa-humano .tl-bubble {
  background: #0ea5e9;
  color: #fff;
  border-bottom-right-radius: 2px;
}

.tl-evento-line {
  display: flex;
  align-items: center;
  gap: .5rem;
  font-size: .75rem;
  color: var(--text-muted);
  width: 100%;
}
.tl-evento-line::before,
.tl-evento-line::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--border);
}
.tl-evento-pill {
  background: #f1f5f9;
  border: 1px solid var(--border);
  border-radius: 20px;
  padding: 2px 10px;
  white-space: nowrap;
}

.tl-nota {
  background: #fffbeb;
  border: 1px dashed #f59e0b;
  border-radius: 8px;
  padding: .5rem .75rem;
  font-size: .82rem;
  color: #78350f;
  white-space: pre-wrap;
}
.tl-nota-label {
  font-size: .7rem;
  font-weight: 700;
  color: #d97706;
  text-transform: uppercase;
  margin-bottom: .2rem;
}

.tl-meta {
  font-size: .68rem;
  color: var(--text-muted);
  margin-top: 2px;
  padding: 0 .2rem;
}

/* Drawer footer tabs */
.drawer-footer {
  border-top: 1px solid var(--border);
  flex-shrink: 0;
}
.drawer-tabs {
  display: flex;
  border-bottom: 1px solid var(--border);
}
.drawer-tab {
  flex: 1;
  padding: .55rem;
  font-size: .82rem;
  font-weight: 600;
  border: none;
  background: none;
  cursor: pointer;
  color: var(--text-secondary);
  transition: color .15s, border-bottom .15s;
  border-bottom: 2px solid transparent;
}
.drawer-tab.active {
  color: var(--primary);
  border-bottom-color: var(--primary);
}
.drawer-tab-content {
  padding: .75rem 1rem;
  display: none;
}
.drawer-tab-content.active { display: block; }
.drawer-footer textarea {
  width: 100%;
  min-height: 72px;
  resize: vertical;
  font-size: .84rem;
  padding: .5rem .6rem;
  border: 1px solid var(--border);
  border-radius: 6px;
  font-family: inherit;
  color: var(--text-primary);
  background: var(--bg);
}
.drawer-footer-actions {
  display: flex;
  justify-content: flex-end;
  margin-top: .5rem;
}

/* Tags dropdown */
.tags-dropdown {
  position: relative;
  display: inline-block;
}
.tags-dropdown-menu {
  position: absolute;
  top: calc(100% + 4px);
  left: 0;
  background: #fff;
  border: 1px solid var(--border);
  border-radius: 8px;
  box-shadow: 0 4px 16px rgba(0,0,0,.12);
  z-index: 500;
  min-width: 200px;
  max-height: 260px;
  overflow-y: auto;
  display: none;
}
.tags-dropdown-menu.open { display: block; }
.tags-dropdown-group {
  padding: .3rem .5rem .1rem;
  font-size: .68rem;
  font-weight: 700;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: .05em;
}
.tags-dropdown-item {
  display: flex;
  align-items: center;
  gap: .5rem;
  padding: .35rem .75rem;
  cursor: pointer;
  font-size: .82rem;
  transition: background .1s;
}
.tags-dropdown-item:hover { background: var(--bg); }
.tags-dropdown-item.selected { background: #eff6ff; font-weight: 600; }
.tags-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex-shrink: 0;
}
</style>

<div class="page-header">
  <div>
    <h1 class="page-title">CRM — Contatos WhatsApp</h1>
    <p class="page-sub" id="crm-subtitle">Carregando…</p>
  </div>
  <div style="display:flex;gap:.5rem;align-items:center;">
    <div class="crm-view-toggle">
      <button id="btn-view-kanban" class="active" onclick="setView('kanban')">Kanban</button>
      <button id="btn-view-lista"  onclick="setView('lista')">Lista</button>
    </div>
  </div>
</div>

<!-- Toolbar de filtros -->
<div class="crm-toolbar">
  <input type="search" class="form-control search-input" id="crm-busca"
         placeholder="Buscar por nome ou telefone…" oninput="debounceCarregar()">

  <select class="form-control" id="crm-filtro-etapa" onchange="carregarLeads()" style="max-width:180px;">
    <option value="">Todas as etapas</option>
  </select>

  <select class="form-control" id="crm-filtro-tag" onchange="carregarLeads()" style="max-width:160px;">
    <option value="">Todas as tags</option>
  </select>

  <label style="display:flex;align-items:center;gap:.35rem;font-size:.83rem;cursor:pointer;white-space:nowrap;">
    <input type="checkbox" id="crm-filtro-aguardando" onchange="carregarLeads()">
    Aguardando resposta
  </label>

  <label style="display:flex;align-items:center;gap:.35rem;font-size:.83rem;cursor:pointer;white-space:nowrap;">
    <input type="checkbox" id="crm-filtro-ia-pausada" onchange="carregarLeads()">
    IA pausada
  </label>

  <label style="display:flex;align-items:center;gap:.35rem;font-size:.83rem;cursor:pointer;white-space:nowrap;">
    <input type="checkbox" id="crm-filtro-ocultos" onchange="carregarLeads()">
    Mostrar todos
  </label>
</div>

<!-- Kanban -->
<div id="crm-kanban" class="kanban-board"></div>

<!-- Lista -->
<div id="crm-lista" style="display:none;">
  <div class="lead-row-header">
    <span>Contato</span>
    <span>Etapa</span>
    <span>Última mensagem</span>
    <span>Tags</span>
    <span>Janela</span>
  </div>
  <div class="crm-list" id="crm-list-body"></div>
</div>

<!-- Drawer Overlay -->
<div class="crm-drawer-overlay" id="drawer-overlay" onclick="fecharDrawer()"></div>

<!-- Drawer -->
<div class="crm-drawer" id="crm-drawer">
  <div class="drawer-header">
    <div class="drawer-header-top">
      <div class="drawer-title">
        <h3 id="drawer-nome">—</h3>
        <small id="drawer-telefone">—</small>
      </div>
      <button class="btn btn-icon btn-ghost" onclick="fecharDrawer()" style="flex-shrink:0;">✕</button>
    </div>
    <div class="drawer-controls">
      <select id="drawer-etapa-sel" onchange="mudarEtapa(this.value)">
        <option value="">Sem etapa</option>
      </select>
      <button class="btn-ia-toggle btn-ia-ativa" id="btn-ia-toggle" onclick="toggleIA()">
        IA ativa
      </button>
    </div>
    <div class="drawer-tags" id="drawer-tags-container">
      <div class="tags-dropdown" id="tags-dropdown-wrap">
        <button class="tag-pill-add" onclick="toggleTagsDropdown()">+ Tag</button>
        <div class="tags-dropdown-menu" id="tags-dropdown-menu"></div>
      </div>
    </div>
  </div>

  <div class="timeline-body" id="timeline-body">
    <div style="text-align:center;color:var(--text-muted);padding:2rem;">Carregando timeline…</div>
  </div>

  <div class="drawer-footer">
    <div class="drawer-tabs">
      <button class="drawer-tab active" onclick="setDrawerTab('nota')"  id="tab-btn-nota">Nota Interna</button>
      <button class="drawer-tab"        onclick="setDrawerTab('wa')"    id="tab-btn-wa">Enviar WhatsApp</button>
    </div>
    <div class="drawer-tab-content active" id="tab-nota">
      <textarea id="nota-texto" placeholder="Nota interna (não enviada ao paciente)…"></textarea>
      <div class="drawer-footer-actions">
        <button class="btn btn-primary btn-sm" onclick="salvarNota()">Salvar nota</button>
      </div>
    </div>
    <div class="drawer-tab-content" id="tab-wa">
      <div id="wa-janela-aviso" style="display:none;" class="alert alert-warning" style="margin-bottom:.5rem;font-size:.82rem;"></div>
      <textarea id="wa-texto" placeholder="Mensagem WhatsApp…"></textarea>
      <div class="drawer-footer-actions">
        <button class="btn btn-primary btn-sm" onclick="enviarWA()">Enviar</button>
      </div>
    </div>
  </div>
</div>

<?php
$inline_js = <<<'JS'
// ── Helpers locais ─────────────────────────────────────────
function _esc(s) {
  if (s == null) return '';
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}

// ── Estado global ─────────────────────────────────────────
let _view        = 'kanban';
let _etapas      = [];
let _all_tags    = [];
let _leads       = [];
let _drawer_id   = null;
let _drawer_lead = null;
let _debounce_t  = null;

// ── Helpers ───────────────────────────────────────────────
function fmtTelefone(t) {
  if (!t) return '—';
  if (t.length === 13) return `+${t.slice(0,2)} (${t.slice(2,4)}) ${t.slice(4,9)}-${t.slice(9)}`;
  if (t.length === 12) return `+${t.slice(0,2)} (${t.slice(2,4)}) ${t.slice(4,8)}-${t.slice(8)}`;
  return t;
}

function fmtRelativo(dt) {
  if (!dt) return '—';
  const diff = Math.floor((Date.now() - new Date(dt)) / 1000);
  if (diff < 60)   return 'agora';
  if (diff < 3600) return `há ${Math.floor(diff/60)} min`;
  if (diff < 86400)return `há ${Math.floor(diff/3600)} h`;
  return `há ${Math.floor(diff/86400)} d`;
}

function janelaBadge(lead) {
  if (!lead.atualizado_em) return '';
  const h = lead.janela_horas;
  if (h === null || h === undefined) return '';
  if (h <= 0) return '<span class="janela-badge janela-vermelho">Janela fechada</span>';
  if (h < 4)  return `<span class="janela-badge janela-amarelo">${h.toFixed(0)}h restantes</span>`;
  return '<span class="janela-badge janela-verde">Janela aberta</span>';
}

function tagsHtml(tags, max) {
  if (!tags || !tags.length) return '';
  const show = max ? tags.slice(0, max) : tags;
  const extra = max && tags.length > max ? `<span class="tag-pill" style="background:#94a3b8">+${tags.length-max}</span>` : '';
  return show.map(t =>
    `<span class="tag-pill" style="background:${t.cor}">${t.nome}</span>`
  ).join('') + extra;
}

// ── Carregar dados ─────────────────────────────────────────
function debounceCarregar() {
  clearTimeout(_debounce_t);
  _debounce_t = setTimeout(carregarLeads, 350);
}

async function carregarLeads() {
  const params = new URLSearchParams();
  const busca     = document.getElementById('crm-busca').value.trim();
  const etapa_id  = document.getElementById('crm-filtro-etapa').value;
  const tag_id    = document.getElementById('crm-filtro-tag').value;
  const aguardando= document.getElementById('crm-filtro-aguardando').checked;
  const ia_pausada= document.getElementById('crm-filtro-ia-pausada').checked;
  const ocultos   = document.getElementById('crm-filtro-ocultos').checked;

  if (busca)      params.set('q', busca);
  if (etapa_id)   params.set('etapa_id', etapa_id);
  if (tag_id)     params.set('tag_id', tag_id);
  if (aguardando) params.set('aguardando', '1');
  if (ia_pausada) params.set('ia_pausada', '1');
  if (ocultos)    params.set('ocultos', '1');

  const r = await get('/crm/leads.php?' + params.toString());
  if (!r?.ok) { toast('Erro ao carregar contatos', 'error'); return; }

  _leads    = r.data.leads;
  _etapas   = r.data.etapas;
  _all_tags = r.data.all_tags;

  // Preencher filtros na primeira carga
  _populateFilters();

  document.getElementById('crm-subtitle').textContent =
    `${_leads.length} contato${_leads.length !== 1 ? 's' : ''}`;

  if (_view === 'kanban') renderKanban();
  else                    renderLista();
}

function _populateFilters() {
  const selEtapa = document.getElementById('crm-filtro-etapa');
  const selTag   = document.getElementById('crm-filtro-tag');
  if (selEtapa.options.length <= 1) {
    _etapas.forEach(e => {
      const o = new Option(e.nome, e.id);
      selEtapa.add(o);
    });
  }
  if (selTag.options.length <= 1) {
    _all_tags.forEach(t => {
      const o = new Option(t.nome, t.id);
      selTag.add(o);
    });
  }
}

// ── Render Kanban ──────────────────────────────────────────
function renderKanban() {
  const board = document.getElementById('crm-kanban');
  board.innerHTML = '';

  const ocultos = document.getElementById('crm-filtro-ocultos').checked;
  const cols    = _etapas.filter(e => ocultos || !e.ocultar_no_kanban_padrao);

  // Coluna "Sem etapa"
  const semEtapa = _leads.filter(l => !l.crm_etapa_id);

  // Monta map etapa_id → leads
  const map = {};
  cols.forEach(e => { map[e.id] = []; });
  _leads.forEach(l => {
    if (l.crm_etapa_id && map[l.crm_etapa_id]) {
      map[l.crm_etapa_id].push(l);
    }
  });

  // Coluna "Sem etapa" no início
  if (semEtapa.length) {
    board.appendChild(_makeKanbanCol({
      id: 0, slug: 'sem_etapa', nome: 'Sem Etapa', cor: '#94a3b8'
    }, semEtapa));
  }

  cols.forEach(e => {
    board.appendChild(_makeKanbanCol(e, map[e.id] || []));
  });
}

function _makeKanbanCol(etapa, leads) {
  const col = document.createElement('div');
  col.className = 'kanban-col';
  col.innerHTML = `
    <div class="kanban-col-header" style="border-color:${etapa.cor};">
      <span class="kanban-col-dot" style="background:${etapa.cor};"></span>
      ${etapa.nome}
      <span class="kanban-col-count">${leads.length}</span>
    </div>
    <div class="kanban-cards" id="col-cards-${etapa.id}">
      ${leads.length === 0
        ? '<div style="text-align:center;color:var(--text-muted);font-size:.78rem;padding:.5rem;">Vazio</div>'
        : leads.map(l => _makeCardHtml(l)).join('')}
    </div>
  `;
  return col;
}

function _makeCardHtml(lead) {
  const iaPaused  = lead.ia_pausada ? '<span class="ia-badge">IA pausada</span>' : '';
  const isConv    = lead.tipo_contato === 'convenio';
  const convBadge = isConv ? `<span class="conv-badge">🏥 Convênio</span>` : '';
  return `
    <div class="lead-card${isConv ? ' lead-card-conv' : ''}" onclick="abrirDrawer(${lead.id})">
      <div class="lead-card-name">${_esc(lead.nome)}</div>
      <div class="lead-card-phone">${fmtTelefone(lead.telefone)}</div>
      ${lead.ultima_msg_resumo
        ? `<div class="lead-card-preview">${_esc(lead.ultima_msg_resumo)}</div>`
        : ''}
      <div class="lead-card-footer">
        <div class="tags-inline">${convBadge}${tagsHtml(lead.tags, 2)}</div>
        ${iaPaused}
        ${janelaBadge(lead)}
      </div>
      <div style="font-size:.7rem;color:var(--text-muted);margin-top:.2rem;">${fmtRelativo(lead.atualizado_em)}</div>
    </div>
  `;
}

// ── Render Lista ───────────────────────────────────────────
function renderLista() {
  const body = document.getElementById('crm-list-body');
  if (!_leads.length) {
    body.innerHTML = '<div style="text-align:center;color:var(--text-muted);padding:2rem;">Nenhum contato encontrado.</div>';
    return;
  }
  body.innerHTML = _leads.map(l => `
    <div class="lead-row${l.tipo_contato === 'convenio' ? ' lead-row-conv' : ''}" onclick="abrirDrawer(${l.id})">
      <div>
        <strong>${_esc(l.nome)}</strong>
        ${l.tipo_contato === 'convenio' ? ' <span class="conv-badge">🏥 Convênio</span>' : ''}
        <br>
        <small style="color:var(--text-muted)">${fmtTelefone(l.telefone)}</small>
      </div>
      <div>
        ${l.etapa_nome
          ? `<span class="badge" style="background:${l.etapa_cor}22;color:${l.etapa_cor};border:1px solid ${l.etapa_cor}44;">${l.etapa_nome}</span>`
          : '<span style="color:var(--text-muted);font-size:.8rem;">—</span>'}
      </div>
      <div>
        <div style="font-size:.82rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
          ${l.ultima_msg_resumo ? _esc(l.ultima_msg_resumo) : '<em style="color:var(--text-muted)">Sem mensagens</em>'}
        </div>
        <small style="color:var(--text-muted)">${fmtRelativo(l.atualizado_em)}</small>
      </div>
      <div class="tags-inline">${tagsHtml(l.tags, 3)}</div>
      <div>${janelaBadge(l)}</div>
    </div>
  `).join('');
}

// ── View toggle ────────────────────────────────────────────
function setView(v) {
  _view = v;
  document.getElementById('crm-kanban').style.display = v === 'kanban' ? 'flex' : 'none';
  document.getElementById('crm-lista').style.display  = v === 'lista'  ? 'block' : 'none';
  document.getElementById('btn-view-kanban').classList.toggle('active', v === 'kanban');
  document.getElementById('btn-view-lista').classList.toggle('active', v === 'lista');
  if (v === 'kanban') renderKanban();
  else                renderLista();
}

// ── Drawer ─────────────────────────────────────────────────
async function abrirDrawer(id) {
  _drawer_id = id;
  document.getElementById('drawer-overlay').classList.add('open');
  document.getElementById('crm-drawer').classList.add('open');
  document.getElementById('timeline-body').innerHTML =
    '<div style="text-align:center;color:var(--text-muted);padding:2rem;">Carregando…</div>';

  const r = await get(`/crm/timeline.php?id=${id}`);
  if (!r?.ok) {
    document.getElementById('timeline-body').innerHTML =
      '<div style="text-align:center;color:var(--danger);padding:2rem;">Erro ao carregar timeline.</div>';
    return;
  }

  _drawer_lead = r.data.lead;
  _renderDrawerHeader(r.data.lead, r.data.all_etapas, r.data.all_tags);
  _renderTimeline(r.data.timeline);
  _updateWaJanelaAviso(r.data.lead);
}

function _renderDrawerHeader(lead, etapas, all_tags) {
  document.getElementById('drawer-nome').textContent = lead.nome;
  const telEl = document.getElementById('drawer-telefone');
  if (lead.tipo_contato === 'convenio') {
    telEl.innerHTML = `<span class="conv-badge">🏥 Convênio</span> ${fmtTelefone(lead.telefone)}`;
  } else {
    telEl.textContent = fmtTelefone(lead.telefone);
  }

  // Etapas select
  const sel = document.getElementById('drawer-etapa-sel');
  sel.innerHTML = '<option value="">Sem etapa</option>';
  etapas.forEach(e => {
    const o = new Option(e.nome, e.id);
    if (e.id == lead.crm_etapa_id) o.selected = true;
    sel.add(o);
  });

  // IA toggle
  const btn = document.getElementById('btn-ia-toggle');
  _updateIABtn(btn, lead.ia_pausada);

  // Tags
  _renderDrawerTags(lead.tags, all_tags, lead.id);
}

function _updateIABtn(btn, pausada) {
  if (pausada) {
    btn.textContent = 'IA pausada';
    btn.className   = 'btn-ia-toggle btn-ia-pausada';
  } else {
    btn.textContent = 'IA ativa';
    btn.className   = 'btn-ia-toggle btn-ia-ativa';
  }
}

function _renderDrawerTags(tags, all_tags, contato_id) {
  const container = document.getElementById('drawer-tags-container');
  const selectedIds = new Set((tags || []).map(t => t.id));

  // Renderiza pills das tags ativas
  let html = (tags || []).map(t =>
    `<span class="tag-pill" style="background:${t.cor};cursor:pointer;"
           onclick="toggleTagClick(${t.id})"
           title="Clique para remover">${t.nome}</span>`
  ).join('');

  // Dropdown de add
  html += `<div class="tags-dropdown" id="tags-dropdown-wrap">
    <button class="tag-pill-add" onclick="toggleTagsDropdown()">+ Tag</button>
    <div class="tags-dropdown-menu" id="tags-dropdown-menu"></div>
  </div>`;

  container.innerHTML = html;

  // Preencher dropdown
  const menu = document.getElementById('tags-dropdown-menu');
  const grupos = {};
  all_tags.forEach(t => {
    const g = t.categoria || 'Geral';
    if (!grupos[g]) grupos[g] = [];
    grupos[g].push(t);
  });

  menu.innerHTML = Object.entries(grupos).map(([grupo, ts]) => `
    <div class="tags-dropdown-group">${grupo}</div>
    ${ts.map(t => `
      <div class="tags-dropdown-item ${selectedIds.has(t.id) ? 'selected' : ''}"
           onclick="toggleTagClick(${t.id})">
        <span class="tags-dot" style="background:${t.cor};"></span>
        ${t.nome}
        ${selectedIds.has(t.id) ? '<span style="margin-left:auto;font-size:.7rem;">✓</span>' : ''}
      </div>
    `).join('')}
  `).join('');
}

function toggleTagsDropdown() {
  const menu = document.getElementById('tags-dropdown-menu');
  if (menu) menu.classList.toggle('open');
}

// Fecha dropdown ao clicar fora
document.addEventListener('click', (e) => {
  const wrap = document.getElementById('tags-dropdown-wrap');
  if (wrap && !wrap.contains(e.target)) {
    const menu = document.getElementById('tags-dropdown-menu');
    if (menu) menu.classList.remove('open');
  }
});

async function toggleTagClick(tag_id) {
  if (!_drawer_id) return;
  const r = await post(`/crm/tags.php?id=${_drawer_id}`, { tag_id, acao: 'toggle' });
  if (!r?.ok) { toast('Erro ao alterar tag', 'error'); return; }
  _drawer_lead.tags = r.data.tags;
  _renderDrawerTags(r.data.tags, _all_tags, _drawer_id);
  // Atualiza card na lista/kanban
  const lead = _leads.find(l => l.id === _drawer_id);
  if (lead) lead.tags = r.data.tags;
  if (_view === 'kanban') renderKanban(); else renderLista();
}

function _renderTimeline(items) {
  const body = document.getElementById('timeline-body');
  if (!items.length) {
    body.innerHTML = '<div style="text-align:center;color:var(--text-muted);padding:2rem;font-size:.85rem;">Nenhuma interação ainda.</div>';
    return;
  }

  const html = items.map(item => {
    const hora = item.criado_em ? item.criado_em.slice(11, 16) : '';
    const data = item.criado_em ? item.criado_em.slice(0, 10).replace(/-/g, '/') : '';
    const ts   = `${data} ${hora}`;

    if (item.tipo === 'wa_paciente') {
      return `
        <div class="tl-item wa-paciente">
          <div class="tl-bubble">${_esc(item.texto)}</div>
          <div class="tl-meta">${_esc(item.autor)} · ${ts}</div>
        </div>`;
    }
    if (item.tipo === 'wa_ia') {
      return `
        <div class="tl-item wa-ia">
          <div class="tl-bubble">${_esc(item.texto)}</div>
          <div class="tl-meta">🤖 ${_esc(item.autor)} · ${ts}</div>
        </div>`;
    }
    if (item.tipo === 'wa_humano') {
      return `
        <div class="tl-item wa-humano">
          <div class="tl-bubble">${_esc(item.texto)}</div>
          <div class="tl-meta">👤 ${_esc(item.autor)} · ${ts}</div>
        </div>`;
    }
    if (item.tipo === 'nota_interna') {
      return `
        <div class="tl-item nota_interna">
          <div class="tl-nota">
            <div class="tl-nota-label">📝 Nota interna</div>
            ${_esc(item.texto)}
            <div style="font-size:.7rem;color:#a16207;margin-top:.25rem;">${_esc(item.autor)} · ${ts}</div>
          </div>
        </div>`;
    }
    // Eventos de sistema
    const icones = {
      mudanca_etapa : '🔄',
      ia_pausada    : '⏸',
      ia_retomada   : '▶️',
      agendamento   : '📅',
      sistema       : 'ℹ️',
    };
    const icone = icones[item.tipo] || 'ℹ️';
    return `
      <div class="tl-item evento">
        <div class="tl-evento-line">
          <span class="tl-evento-pill">${icone} ${_esc(item.texto)}</span>
        </div>
        <div class="tl-meta" style="text-align:center;">${ts}</div>
      </div>`;
  }).join('');

  body.innerHTML = html;
  body.scrollTop = body.scrollHeight;
}

function _updateWaJanelaAviso(lead) {
  const aviso = document.getElementById('wa-janela-aviso');
  if (!aviso) return;
  if (lead.janela_horas === null) return;
  if (lead.janela_horas <= 0) {
    aviso.style.display = '';
    aviso.textContent = '⚠ A janela de 24h da Meta está fechada. Para enviar mensagens, é necessário usar um template aprovado.';
  } else if (lead.janela_horas < 4) {
    aviso.style.display = '';
    aviso.textContent = `⏰ A janela de 24h expira em aproximadamente ${lead.janela_horas.toFixed(0)} hora(s).`;
  } else {
    aviso.style.display = 'none';
  }
}

function fecharDrawer() {
  document.getElementById('drawer-overlay').classList.remove('open');
  document.getElementById('crm-drawer').classList.remove('open');
  _drawer_id   = null;
  _drawer_lead = null;
}

// ── Ações do Drawer ────────────────────────────────────────
async function mudarEtapa(etapa_id) {
  if (!_drawer_id) return;
  const r = await post(`/crm/etapa.php?id=${_drawer_id}`, { etapa_id: etapa_id ? parseInt(etapa_id) : null });
  if (!r?.ok) { toast('Erro ao alterar etapa', 'error'); return; }
  toast('Etapa atualizada', 'success');
  // Atualiza local
  const lead = _leads.find(l => l.id === _drawer_id);
  if (lead) {
    lead.crm_etapa_id = etapa_id ? parseInt(etapa_id) : null;
    const etapa = _etapas.find(e => e.id == etapa_id);
    lead.etapa_slug = etapa?.slug || null;
    lead.etapa_nome = etapa?.nome || null;
    lead.etapa_cor  = etapa?.cor  || null;
  }
  if (_view === 'kanban') renderKanban(); else renderLista();
}

async function toggleIA() {
  if (!_drawer_id) return;
  const r = await post(`/crm/ia.php?id=${_drawer_id}`, {});
  if (!r?.ok) { toast('Erro ao alterar IA', 'error'); return; }
  _drawer_lead.ia_pausada = r.data.ia_pausada;
  _updateIABtn(document.getElementById('btn-ia-toggle'), r.data.ia_pausada);
  toast(r.data.ia_pausada ? 'IA pausada' : 'IA reativada', 'success');
  // Atualiza card local
  const lead = _leads.find(l => l.id === _drawer_id);
  if (lead) lead.ia_pausada = r.data.ia_pausada;
  if (_view === 'kanban') renderKanban(); else renderLista();
  // Recarrega timeline para mostrar evento
  const tl = await get(`/crm/timeline.php?id=${_drawer_id}`);
  if (tl?.ok) _renderTimeline(tl.data.timeline);
}

async function salvarNota() {
  if (!_drawer_id) return;
  const texto = document.getElementById('nota-texto').value.trim();
  if (!texto) { toast('Digite o texto da nota', 'error'); return; }
  const r = await post(`/crm/nota.php?id=${_drawer_id}`, { texto });
  if (!r?.ok) { toast('Erro ao salvar nota', 'error'); return; }
  document.getElementById('nota-texto').value = '';
  toast('Nota salva', 'success');
  // Recarrega timeline
  const tl = await get(`/crm/timeline.php?id=${_drawer_id}`);
  if (tl?.ok) _renderTimeline(tl.data.timeline);
}

async function enviarWA() {
  if (!_drawer_id) return;
  const texto = document.getElementById('wa-texto').value.trim();
  if (!texto) { toast('Digite a mensagem antes de enviar.', 'error'); return; }

  const btn = document.querySelector('#tab-wa .btn-primary');
  if (btn) { btn.disabled = true; btn.textContent = 'Enviando…'; }

  const r = await post(`/crm/enviar.php?id=${_drawer_id}`, { texto });

  if (btn) { btn.disabled = false; btn.textContent = 'Enviar'; }

  if (!r?.ok) {
    toast(r?.message || 'Erro ao enviar mensagem.', 'error');
    return;
  }

  document.getElementById('wa-texto').value = '';
  toast('Mensagem enviada com sucesso.', 'success');

  // Recarrega timeline para mostrar a mensagem enviada
  const tl = await get(`/crm/timeline.php?id=${_drawer_id}`);
  if (tl?.ok) _renderTimeline(tl.data.timeline);
}

// ── Drawer tabs ────────────────────────────────────────────
function setDrawerTab(tab) {
  ['nota','wa'].forEach(t => {
    document.getElementById(`tab-${t}`).classList.toggle('active', t === tab);
    document.getElementById(`tab-btn-${t}`).classList.toggle('active', t === tab);
  });
}

// ── Init ───────────────────────────────────────────────────
carregarLeads();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
