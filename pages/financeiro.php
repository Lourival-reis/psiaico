<?php
$titulo       = 'Financeiro';
$pagina_atual = 'financeiro';
include __DIR__ . '/../components/layout.php';
?>

<style>
.fin-tabs { display:flex; gap:.25rem; border-bottom:2px solid var(--border); margin-bottom:1.25rem; }
.fin-tab  { background:none; border:none; padding:.6rem 1.1rem; font-size:.875rem; color:var(--text-muted);
             cursor:pointer; border-bottom:2px solid transparent; margin-bottom:-2px;
             font-weight:500; transition:color .15s; }
.fin-tab:hover  { color:var(--text); }
.fin-tab.active { color:var(--primary); border-bottom-color:var(--primary); }
.fin-panel      { display:none; }
.fin-panel.active { display:block; }

/* Cards de resumo */
.fin-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:1rem; margin-bottom:1.25rem; }
.fin-card  { background:#fff; border:1px solid var(--border); border-radius:10px; padding:1rem 1.25rem; }
.fin-card-label { font-size:.75rem; color:var(--text-muted); font-weight:600; text-transform:uppercase; letter-spacing:.05em; }
.fin-card-value { font-size:1.5rem; font-weight:700; margin-top:.25rem; }
.fin-card.verde  .fin-card-value { color:#059669; }
.fin-card.vermelho .fin-card-value { color:#dc2626; }
.fin-card.azul   .fin-card-value { color:#2563eb; }
.fin-card.laranja .fin-card-value { color:#d97706; }

/* Badges */
.badge-paga     { background:#d1fae5; color:#065f46; }
.badge-pendente { background:#fef3c7; color:#92400e; }
.badge-vencida  { background:#fee2e2; color:#991b1b; }
.badge-aberta   { background:#e0e7ff; color:#3730a3; }
.badge-cancelada{ background:#f1f5f9; color:#64748b; }

/* Receber layout */
.rec-layout { display:grid; grid-template-columns:1fr 360px; gap:1rem; align-items:start; }
@media (max-width:900px) { .rec-layout { grid-template-columns:1fr; } }
.rec-row { cursor:pointer; transition:background .12s; }
.rec-row:hover { background:var(--surface-hover); }
.rec-row.selected { background:#eff6ff !important; }
.rec-panel { background:#fff; border:1px solid var(--border); border-radius:10px; position:sticky; top:1rem; }
.rec-panel-header { padding:1rem 1.25rem .75rem; border-bottom:1px solid var(--border); font-weight:700; font-size:.9rem; }
.rec-panel-body { padding:1rem 1.25rem; }
.rec-panel-empty { display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2.5rem 1.5rem; color:var(--text-muted); font-size:.875rem; gap:.5rem; min-height:200px; }
.badge-sessao-agendada   { background:#dbeafe; color:#1e40af; }
.badge-sessao-confirmada { background:#ede9fe; color:#5b21b6; }
.badge-sessao-realizada  { background:#d1fae5; color:#065f46; }
</style>

<div class="page-header">
  <div>
    <h1 class="page-title">Financeiro</h1>
    <p class="page-sub">Recebimentos, despesas, repasses e relatórios</p>
  </div>
</div>

<div class="fin-tabs">
  <button class="fin-tab active" onclick="finTab('receber')">Recebimentos</button>
  <button class="fin-tab"       onclick="finTab('pagar')">A Pagar</button>
  <button class="fin-tab"       onclick="finTab('repasses')">Repasses</button>
  <button class="fin-tab"       onclick="finTab('relatorios')">Relatórios</button>
</div>

<!-- ══════════════════════════════════════════════════════
     TAB: A RECEBER
═══════════════════════════════════════════════════════ -->
<div class="fin-panel active" id="panel-receber">
  <div class="card" style="margin-bottom:1rem;">
    <div class="card-body" style="padding:.75rem 1rem;display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
      <span style="font-size:.8rem;color:var(--text-muted);white-space:nowrap">Recebimento:</span>
      <input type="date" id="rec-di" class="form-control" style="width:155px;">
      <input type="date" id="rec-df" class="form-control" style="width:155px;">
      <button class="btn btn-outline btn-sm" onclick="carregarReceber()">Aplicar</button>
      <select id="rec-psi" class="form-control" style="max-width:200px;" onchange="carregarReceber()">
        <option value="">Todos os profissionais</option>
      </select>
      <select id="rec-pac" class="form-control" style="max-width:220px;" onchange="carregarReceber()">
        <option value="">Todos os pacientes</option>
      </select>
      <select id="rec-status" class="form-control" style="width:170px;" onchange="carregarReceber()">
        <option value="">Todos</option>
        <option value="pendente">Pendentes</option>
        <option value="paga">Recebidos</option>
      </select>
    </div>
  </div>

  <div id="rec-cards" class="fin-cards"></div>

  <div class="rec-layout">
    <div class="card">
      <div class="table-wrapper">
        <table class="table">
          <thead><tr>
            <th>Data Recebimento</th>
            <th>Sessão</th>
            <th style="text-align:right">Valor</th>
            <th>Pago</th>
            <th>Paciente</th>
            <th>Profissional</th>
            <th>Serviço</th>
            <th>Data e Hora Sessão</th>
          </tr></thead>
          <tbody id="tbody-receber">
            <tr><td colspan="8" style="text-align:center;color:var(--text-muted)">Carregando…</td></tr>
          </tbody>
        </table>
      </div>
      <div id="rec-totais" style="padding:.75rem 1rem;font-size:.83rem;color:var(--text-muted);border-top:1px solid var(--border);"></div>
    </div>

    <!-- Painel de pagamento -->
    <div class="rec-panel" id="rec-painel">
      <div class="rec-panel-header">Registrar Recebimento</div>
      <div id="rec-painel-vazio" class="rec-panel-empty">
        <span style="font-size:2rem">←</span>
        <span>Selecione uma sessão<br>para registrar o pagamento</span>
      </div>
      <div id="rec-painel-form" style="display:none;">
        <div class="rec-panel-body">
          <div id="rec-info-sessao" style="background:var(--surface-hover);border-radius:8px;padding:.75rem;margin-bottom:1rem;font-size:.85rem;line-height:1.6;"></div>
          <div id="rec-pago-info" style="display:none;background:#d1fae5;border-radius:8px;padding:.75rem;margin-bottom:1rem;font-size:.85rem;"></div>
          <div id="rec-form-campos">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;">
              <div class="form-group">
                <label class="form-label">Valor a Receber (R$)</label>
                <input type="number" class="form-control" id="rp-devido" step="0.01" min="0" placeholder="0,00">
              </div>
              <div class="form-group">
                <label class="form-label">Valor Recebido (R$)</label>
                <input type="number" class="form-control" id="rp-valor" step="0.01" min="0" placeholder="0,00">
              </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;">
              <div class="form-group">
                <label class="form-label">Data do Pagamento *</label>
                <input type="date" class="form-control" id="rp-data">
              </div>
              <div class="form-group">
                <label class="form-label">Forma *</label>
                <select class="form-control" id="rp-forma">
                  <option value="pix">Pix</option>
                  <option value="dinheiro">Dinheiro</option>
                  <option value="cartao">Cartão</option>
                  <option value="transferencia">Transferência</option>
                  <option value="link">Link de Pagamento</option>
                  <option value="outro">Outro</option>
                </select>
              </div>
            </div>
            <button class="btn btn-primary" style="width:100%" onclick="registrarPagamento()">Confirmar Recebimento</button>
          </div>
          <div id="rec-pago-acoes" style="display:none;margin-top:.75rem;">
            <button class="btn btn-outline btn-sm" style="width:100%" onclick="estornarPagamento()">Estornar Pagamento</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════
     TAB: A PAGAR
═══════════════════════════════════════════════════════ -->
<div class="fin-panel" id="panel-pagar">
  <div class="card" style="margin-bottom:1rem;">
    <div class="card-body" style="padding:.75rem 1rem;display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
      <input type="date" id="pag-di" class="form-control" style="width:155px;">
      <input type="date" id="pag-df" class="form-control" style="width:155px;">
      <button class="btn btn-outline btn-sm" onclick="carregarPagar()">Aplicar</button>
      <select id="pag-status" class="form-control" style="width:160px;" onchange="carregarPagar()">
        <option value="">Todos</option>
        <option value="aberta">Em aberto</option>
        <option value="vencida">Vencidas</option>
        <option value="paga">Pagas</option>
        <option value="cancelada">Canceladas</option>
      </select>
      <div style="margin-left:auto;">
        <button class="btn btn-primary" onclick="abrirModalPagar()">+ Nova Despesa</button>
      </div>
    </div>
  </div>

  <div id="pag-cards" class="fin-cards"></div>

  <div class="card">
    <div class="table-wrapper">
      <table class="table">
        <thead><tr>
          <th>Descrição</th><th>Categoria</th><th>Fornecedor</th>
          <th style="text-align:right">Valor</th><th>Vencimento</th>
          <th>Pagamento</th><th>Status</th><th></th>
        </tr></thead>
        <tbody id="tbody-pagar">
          <tr><td colspan="8" style="text-align:center;color:var(--text-muted)">Carregando…</td></tr>
        </tbody>
      </table>
    </div>
    <div id="pag-totais" style="padding:.75rem 1rem;font-size:.83rem;color:var(--text-muted);border-top:1px solid var(--border);"></div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════
     TAB: REPASSES
═══════════════════════════════════════════════════════ -->
<div class="fin-panel" id="panel-repasses">
  <div class="card" style="margin-bottom:1rem;">
    <div class="card-body" style="padding:.75rem 1rem;display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
      <input type="month" id="rep-mes" class="form-control" style="width:170px;" onchange="carregarRepasses()">
      <select id="rep-psi" class="form-control" style="max-width:220px;" onchange="carregarRepasses()">
        <option value="">Todas as profissionais</option>
      </select>
    </div>
  </div>
  <div class="card">
    <div class="table-wrapper">
      <table class="table">
        <thead><tr>
          <th>Profissional</th><th>% Repasse</th>
          <th style="text-align:right">Sessões</th>
          <th style="text-align:right">Total Bruto</th>
          <th style="text-align:right">Valor Clínica</th>
          <th style="text-align:right">Valor Profissional</th>
          <th></th>
        </tr></thead>
        <tbody id="tbody-repasses">
          <tr><td colspan="7" style="text-align:center;color:var(--text-muted)">Selecione o mês</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════════════════
     TAB: RELATÓRIOS
═══════════════════════════════════════════════════════ -->
<div class="fin-panel" id="panel-relatorios">
  <div class="card" style="margin-bottom:1rem;">
    <div class="card-body" style="padding:.75rem 1rem;display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;">
      <input type="date" id="rel-di" class="form-control" style="width:155px;" onchange="carregarRelatorio()">
      <input type="date" id="rel-df" class="form-control" style="width:155px;" onchange="carregarRelatorio()">
      <button class="btn btn-outline btn-sm" onclick="carregarRelatorio()">Atualizar</button>
    </div>
  </div>
  <div id="rel-cards" class="fin-cards"></div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
    <div class="card">
      <div class="card-body" style="padding:1rem 1.25rem .5rem;">
        <h3 style="font-size:.9rem;font-weight:700;margin:0 0 .75rem;">Fluxo de Caixa</h3>
      </div>
      <div class="table-wrapper">
        <table class="table">
          <thead><tr>
            <th>Mês</th>
            <th style="text-align:right;color:#059669">Entradas</th>
            <th style="text-align:right;color:#dc2626">Saídas</th>
            <th style="text-align:right">Saldo</th>
          </tr></thead>
          <tbody id="tbody-fluxo"></tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-body" style="padding:1rem 1.25rem .5rem;">
        <h3 style="font-size:.9rem;font-weight:700;margin:0 0 .75rem;">Recebimentos por Profissional</h3>
      </div>
      <div class="table-wrapper">
        <table class="table">
          <thead><tr>
            <th>Mês / Profissional</th><th style="text-align:right">Sessões</th>
            <th style="text-align:right">Paciente</th><th style="text-align:right">Convênio</th>
          </tr></thead>
          <tbody id="tbody-rec-detalhe"></tbody>
        </table>
      </div>
    </div>
  </div>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem;">
    <div class="card">
      <div class="card-body" style="padding:1rem 1.25rem .5rem;">
        <h3 style="font-size:.9rem;font-weight:700;margin:0 0 .75rem;">Recebimentos por Forma de Pagamento</h3>
      </div>
      <div class="table-wrapper">
        <table class="table">
          <thead><tr>
            <th>Forma</th>
            <th style="text-align:right">Total Recebido</th>
          </tr></thead>
          <tbody id="tbody-metodo"></tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-body" style="padding:1rem 1.25rem .5rem;">
        <h3 style="font-size:.9rem;font-weight:700;margin:0 0 .75rem;">Despesas por Categoria</h3>
      </div>
      <div class="table-wrapper">
        <table class="table">
          <thead><tr>
            <th>Categoria</th>
            <th style="text-align:right">Total</th>
          </tr></thead>
          <tbody id="tbody-categ"></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Modal: Nova / Editar Despesa -->
<div class="modal-overlay" id="modal-despesa">
  <div class="modal" style="max-width:500px;">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-despesa-title">Nova Despesa</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-despesa')">✕</button>
    </div>
    <form id="form-despesa">
      <div class="modal-body">
        <input type="hidden" id="dp-id">
        <div class="form-group">
          <label class="form-label">Descrição *</label>
          <input type="text" class="form-control" id="dp-descricao" required>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Categoria</label>
            <input type="text" class="form-control" id="dp-categoria"
                   list="dp-categ-list" placeholder="Ex.: Aluguel, Material…">
            <datalist id="dp-categ-list">
              <option value="Aluguel"><option value="Utilities (luz/água/internet)">
              <option value="Material de Escritório"><option value="Salários">
              <option value="Honorários"><option value="Marketing">
              <option value="Software / Assinatura"><option value="Impostos">
              <option value="Manutenção"><option value="Outros">
            </datalist>
          </div>
          <div class="form-group">
            <label class="form-label">Fornecedor</label>
            <input type="text" class="form-control" id="dp-fornecedor">
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Valor (R$) *</label>
            <input type="number" class="form-control" id="dp-valor" step="0.01" min="0" required>
          </div>
          <div class="form-group">
            <label class="form-label">Vencimento *</label>
            <input type="date" class="form-control" id="dp-vencimento" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Forma de Pagamento Prevista</label>
          <select class="form-control" id="dp-forma">
            <option value="">— não definido —</option>
            <option value="pix">Pix</option>
            <option value="boleto">Boleto</option>
            <option value="dinheiro">Dinheiro</option>
            <option value="cartao">Cartão</option>
            <option value="transferencia">Transferência</option>
            <option value="debito_automatico">Débito Automático</option>
            <option value="outro">Outro</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Observações</label>
          <textarea class="form-control" id="dp-obs" rows="2"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-despesa')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Registrar Baixa (pagamento de despesa) -->
<div class="modal-overlay" id="modal-baixa-pag">
  <div class="modal" style="max-width:380px;">
    <div class="modal-header">
      <h2 class="modal-title">Registrar Pagamento</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-baixa-pag')">✕</button>
    </div>
    <form id="form-baixa-pag">
      <div class="modal-body">
        <input type="hidden" id="bp-id">
        <div id="bp-info" style="background:var(--surface-hover);border-radius:8px;padding:.75rem;margin-bottom:1rem;font-size:.85rem;"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Data do Pagamento *</label>
            <input type="date" class="form-control" id="bp-data" required>
          </div>
          <div class="form-group">
            <label class="form-label">Forma de Pagamento *</label>
            <select class="form-control" id="bp-forma" required>
              <option value="pix">Pix</option>
              <option value="boleto">Boleto</option>
              <option value="dinheiro">Dinheiro</option>
              <option value="cartao">Cartão</option>
              <option value="transferencia">Transferência</option>
              <option value="debito_automatico">Débito Automático</option>
              <option value="outro">Outro</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-baixa-pag')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Confirmar Pagamento</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
// ── Helpers ──────────────────────────────────────────────────────────────────
function _esc(s) {
  if (s == null) return '';
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}
function fmtM(v) {
  return 'R$ ' + parseFloat(v || 0).toLocaleString('pt-BR', { minimumFractionDigits:2, maximumFractionDigits:2 });
}
function fmtD(d) {
  if (!d) return '—';
  const [y,m,day] = d.slice(0,10).split('-');
  return `${day}/${m}/${y}`;
}
function fmtDT(dt) {
  if (!dt) return '—';
  return fmtD(dt.slice(0,10)) + ' ' + dt.slice(11,16);
}
function badgePag(s) {
  const map = {
    paga:      ['badge-paga',     'Pago'],
    pendente:  ['badge-pendente', 'Pendente'],
    aberta:    ['badge-aberta',   'Em Aberto'],
    vencida:   ['badge-vencida',  'Vencida'],
    cancelada: ['badge-cancelada','Cancelada'],
  };
  const [cls, txt] = map[s] || ['badge-pendente', s];
  return `<span class="badge ${cls}">${txt}</span>`;
}
function mesLabel(mes) {
  if (!mes) return '—';
  const [y,m] = mes.split('-');
  const nomes = ['Jan','Fev','Mar','Abr','Mai','Jun','Jul','Ago','Set','Out','Nov','Dez'];
  return `${nomes[parseInt(m)-1]}/${y}`;
}

// ── Tab ───────────────────────────────────────────────────────────────────────
let _finTab = 'receber';
function finTab(tab) {
  _finTab = tab;
  document.querySelectorAll('.fin-tab').forEach((b,i) => {
    const tabs = ['receber','pagar','repasses','relatorios'];
    b.classList.toggle('active', tabs[i] === tab);
  });
  document.querySelectorAll('.fin-panel').forEach(p => {
    p.classList.toggle('active', p.id === 'panel-' + tab);
  });
  if (tab === 'receber'   && !_recLoaded)   carregarReceber();
  if (tab === 'pagar'     && !_pagLoaded)   carregarPagar();
  if (tab === 'repasses'  && !_repLoaded)   carregarRepasses();
  if (tab === 'relatorios'&& !_relLoaded)   carregarRelatorio();
}

let _recLoaded = false, _pagLoaded = false, _repLoaded = false, _relLoaded = false;
let _psiList   = [];
let _contas    = [];

// ── A RECEBER ─────────────────────────────────────────────────────────────────
let _recRows = [];
let _recSessaoSelecionada = null;

function badgeSessao(st) {
  const map = {
    agendada:                ['badge-sessao-agendada',    'Agendada'],
    confirmada:              ['badge-sessao-confirmada',  'Confirmada'],
    realizada:               ['badge-sessao-realizada',   'Realizada'],
    cancelada_paciente:      ['badge-cancelada',          'Canc. Paciente'],
    cancelada_paciente_tardio:['badge-cancelada',         'Canc. Tardio'],
    cancelada_clinica:       ['badge-cancelada',          'Canc. Clínica'],
    falta:                   ['badge-vencida',            'Falta'],
    expirada:                ['badge-cancelada',          'Expirada'],
  };
  const [cls, txt] = map[st] || ['badge-pendente', st || '—'];
  return `<span class="badge ${cls}">${txt}</span>`;
}

async function carregarReceber() {
  _recLoaded = true;
  _recSessaoSelecionada = null;
  _fecharPainelPagamento();
  const di  = document.getElementById('rec-di').value;
  const df  = document.getElementById('rec-df').value;
  const psi = document.getElementById('rec-psi').value;
  const pac = document.getElementById('rec-pac').value;
  const st  = document.getElementById('rec-status').value;
  const params = new URLSearchParams({ data_inicio:di, data_fim:df });
  if (psi) params.set('psicologa_id', psi);
  if (pac) params.set('paciente_id', pac);
  if (st)  params.set('status_pag', st);
  const r = await get('/financeiro/receber.php?' + params);
  if (!r?.ok) { toast('Erro ao carregar recebimentos', 'error'); return; }
  _recRows = r.data;
  _renderTabelaReceber();
}

function _renderTabelaReceber() {
  const tbody = document.getElementById('tbody-receber');
  let totPago = 0, totPend = 0;

  if (!_recRows.length) {
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:2rem">Nenhuma sessão no período.</td></tr>';
  } else {
    tbody.innerHTML = _recRows.map(s => {
      const vt     = parseFloat(s.valor_paciente || 0) + parseFloat(s.valor_terceiro || 0);
      const devido = s.valor_devido ?? vt;
      const pago   = s.valor_pago   ?? (s.status_pag === 'paga' ? devido : 0);
      if (s.status_pag === 'paga') totPago += pago; else totPend += devido;
      const isSel = _recSessaoSelecionada?.id === s.id;
      return `<tr class="rec-row${isSel ? ' selected' : ''}" onclick="selecionarSessao(${s.id})">
        <td style="font-size:.82rem;font-weight:600">${s.pago_em ? fmtD(s.pago_em) : '<span style="color:var(--text-muted)">—</span>'}</td>
        <td>${badgeSessao(s.status_sessao)}</td>
        <td style="text-align:right;font-weight:600">${fmtM(devido)}${pago !== devido ? `<br><small style="color:var(--text-muted)">recebido: ${fmtM(pago)}</small>` : ''}</td>
        <td>${badgePag(s.status_pag)}</td>
        <td><strong>${_esc(s.paciente_nome || '—')}</strong></td>
        <td style="font-size:.82rem">${_esc(s.psicologa_nome || '—')}</td>
        <td style="font-size:.82rem">${_esc(s.servico_nome || '—')}</td>
        <td style="font-size:.82rem">${fmtDT(s.inicio)}</td>
      </tr>`;
    }).join('');
  }

  document.getElementById('rec-totais').innerHTML =
    `Recebido: <strong style="color:#059669">${fmtM(totPago)}</strong> &nbsp;|&nbsp; Pendente: <strong style="color:#d97706">${fmtM(totPend)}</strong> &nbsp;|&nbsp; <strong>${_recRows.length}</strong> sessões`;

  document.getElementById('rec-cards').innerHTML = `
    <div class="fin-card verde"><div class="fin-card-label">Recebido</div><div class="fin-card-value">${fmtM(totPago)}</div></div>
    <div class="fin-card laranja"><div class="fin-card-label">A Receber</div><div class="fin-card-value">${fmtM(totPend)}</div></div>
    <div class="fin-card azul"><div class="fin-card-label">Sessões</div><div class="fin-card-value">${_recRows.length}</div></div>
  `;
}

function selecionarSessao(id) {
  _recSessaoSelecionada = _recRows.find(s => s.id === id) || null;
  if (!_recSessaoSelecionada) return;
  _renderTabelaReceber();
  _abrirPainelPagamento(_recSessaoSelecionada);
}

function _fecharPainelPagamento() {
  document.getElementById('rec-painel-vazio').style.display = '';
  document.getElementById('rec-painel-form').style.display  = 'none';
}

function _abrirPainelPagamento(s) {
  const vt = parseFloat(s.valor_paciente || 0) + parseFloat(s.valor_terceiro || 0);
  document.getElementById('rec-painel-vazio').style.display = 'none';
  document.getElementById('rec-painel-form').style.display  = '';

  document.getElementById('rec-info-sessao').innerHTML =
    `<strong>${_esc(s.paciente_nome || '—')}</strong><br>
     ${fmtDT(s.inicio)} · ${_esc(s.psicologa_nome || '—')}<br>
     ${_esc(s.servico_nome || '—')} · <strong>${fmtM(vt)}</strong>`;

  const jaPago = s.status_pag === 'paga';
  const pagoInfo = document.getElementById('rec-pago-info');
  const formCampos = document.getElementById('rec-form-campos');
  const pagoAcoes  = document.getElementById('rec-pago-acoes');

  if (jaPago) {
    const forma    = s.forma_pag_cobranca || s.metodo || '—';
    const devido   = s.valor_devido  ?? vt;
    const recebido = s.valor_pago    ?? devido;
    const diff     = recebido - devido;
    const diffStr  = diff === 0 ? '' :
      diff > 0 ? ` <span style="color:#059669">(+${fmtM(diff)})</span>` :
                 ` <span style="color:#dc2626">(${fmtM(diff)})</span>`;
    pagoInfo.style.display = '';
    pagoInfo.innerHTML =
      `✅ <strong>Pago em ${fmtD(s.pago_em)}</strong> · ${_esc(forma)}<br>` +
      `A receber: <strong>${fmtM(devido)}</strong> &nbsp;·&nbsp; ` +
      `Recebido: <strong>${fmtM(recebido)}</strong>${diffStr}`;
    formCampos.style.display = 'none';
    pagoAcoes.style.display  = '';
  } else {
    const devido = s.valor_devido ?? vt;
    pagoInfo.style.display   = 'none';
    formCampos.style.display = '';
    pagoAcoes.style.display  = 'none';
    document.getElementById('rp-devido').value = devido.toFixed(2);
    document.getElementById('rp-valor').value  = devido.toFixed(2);
    document.getElementById('rp-data').value   = new Date().toISOString().slice(0,10);
    document.getElementById('rp-forma').value  = 'pix';
  }
}

async function registrarPagamento() {
  if (!_recSessaoSelecionada) return;
  const pagoEm = document.getElementById('rp-data').value;
  const forma  = document.getElementById('rp-forma').value;
  const devido = parseFloat(document.getElementById('rp-devido').value);
  const valor  = parseFloat(document.getElementById('rp-valor').value);
  if (!pagoEm) { toast('Informe a data do pagamento.', 'error'); return; }

  const r = await post('/financeiro/receber.php', {
    sessao_id:       _recSessaoSelecionada.id,
    pago_em:         pagoEm,
    forma_pagamento: forma,
    valor_devido:    isNaN(devido) ? valor : devido,
    valor_pago:      valor,
  });
  if (r?.ok) {
    toast('Pagamento registrado!', 'success');
    _recSessaoSelecionada = null;
    _fecharPainelPagamento();
    _recLoaded = false; carregarReceber();
  } else {
    toast(r?.message || 'Erro ao registrar.', 'error');
  }
}

async function estornarPagamento() {
  if (!_recSessaoSelecionada?.cobranca_id) {
    toast('Cobrança não encontrada.', 'error'); return;
  }
  if (!confirm('Estornar pagamento desta sessão?')) return;
  const r = await put(`/financeiro/receber.php?id=${_recSessaoSelecionada.cobranca_id}`, {});
  if (r?.ok) {
    toast('Pagamento estornado.', 'success');
  } else {
    toast(r?.message || 'Erro ao estornar.', 'error');
  }
  _recSessaoSelecionada = null;
  _fecharPainelPagamento();
  _recLoaded = false; carregarReceber();
}

// ── A PAGAR ───────────────────────────────────────────────────────────────────
async function carregarPagar() {
  _pagLoaded = true;
  const di  = document.getElementById('pag-di').value;
  const df  = document.getElementById('pag-df').value;
  const st  = document.getElementById('pag-status').value;
  const params = new URLSearchParams({ data_inicio:di, data_fim:df });
  if (st) params.set('status', st);
  const r = await get('/financeiro/pagar.php?' + params);
  if (!r?.ok) { toast('Erro ao carregar despesas', 'error'); return; }
  _contas = r.data;
  const tbody = document.getElementById('tbody-pagar');
  let totAberto = 0, totPago = 0, totVencido = 0;

  if (!_contas.length) {
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:2rem">Nenhuma despesa no período.</td></tr>';
  } else {
    tbody.innerHTML = _contas.map(c => {
      const v = parseFloat(c.valor);
      if (c.status === 'paga')   totPago   += v;
      else if (c.status === 'vencida') totVencido += v;
      else if (c.status === 'aberta')  totAberto  += v;

      const acoes = c.status === 'paga' || c.status === 'cancelada' ? ''
        : `<button class="btn btn-sm btn-outline" onclick="abrirBaixaPag(${c.id})">Pagar</button>
           <button class="btn btn-sm btn-ghost"   onclick="editarDespesa(${c.id})">Editar</button>
           <button class="btn btn-sm btn-ghost" style="color:#dc2626" onclick="cancelarDespesa(${c.id})">✕</button>`;
      return `<tr>
        <td><strong>${_esc(c.descricao)}</strong></td>
        <td style="font-size:.82rem">${_esc(c.categoria||'—')}</td>
        <td style="font-size:.82rem">${_esc(c.fornecedor||'—')}</td>
        <td style="text-align:right;font-weight:600">${fmtM(c.valor)}</td>
        <td style="font-size:.82rem">${fmtD(c.vencimento)}</td>
        <td style="font-size:.82rem">${c.pago_em ? fmtD(c.pago_em) + (c.forma_pagamento ? ' · ' + c.forma_pagamento : '') : '—'}</td>
        <td>${badgePag(c.status)}</td>
        <td style="white-space:nowrap">${acoes}</td>
      </tr>`;
    }).join('');
  }

  document.getElementById('pag-totais').innerHTML =
    `Pago: <strong style="color:#059669">${fmtM(totPago)}</strong> &nbsp;|&nbsp; Vencido: <strong style="color:#dc2626">${fmtM(totVencido)}</strong> &nbsp;|&nbsp; Em aberto: <strong style="color:#d97706">${fmtM(totAberto)}</strong>`;

  document.getElementById('pag-cards').innerHTML = `
    <div class="fin-card vermelho"><div class="fin-card-label">Vencido</div><div class="fin-card-value">${fmtM(totVencido)}</div></div>
    <div class="fin-card laranja"><div class="fin-card-label">A Pagar</div><div class="fin-card-value">${fmtM(totAberto)}</div></div>
    <div class="fin-card verde"><div class="fin-card-label">Pago</div><div class="fin-card-value">${fmtM(totPago)}</div></div>
  `;
}

function abrirModalPagar() {
  document.getElementById('dp-id').value        = '';
  document.getElementById('form-despesa').reset();
  document.getElementById('modal-despesa-title').textContent = 'Nova Despesa';
  document.getElementById('dp-vencimento').value = new Date().toISOString().slice(0,10);
  openModal('modal-despesa');
}

function editarDespesa(id) {
  const c = _contas.find(x => x.id == id);
  if (!c) return;
  document.getElementById('dp-id').value           = c.id;
  document.getElementById('dp-descricao').value    = c.descricao;
  document.getElementById('dp-categoria').value    = c.categoria || '';
  document.getElementById('dp-fornecedor').value   = c.fornecedor || '';
  document.getElementById('dp-valor').value        = parseFloat(c.valor).toFixed(2);
  document.getElementById('dp-vencimento').value   = c.vencimento?.slice(0,10) || '';
  document.getElementById('dp-forma').value        = c.forma_pagamento || '';
  document.getElementById('dp-obs').value          = c.observacoes || '';
  document.getElementById('modal-despesa-title').textContent = 'Editar Despesa';
  openModal('modal-despesa');
}

document.getElementById('form-despesa').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id   = document.getElementById('dp-id').value;
  const body = {
    descricao:       document.getElementById('dp-descricao').value,
    categoria:       document.getElementById('dp-categoria').value  || null,
    fornecedor:      document.getElementById('dp-fornecedor').value || null,
    valor:           parseFloat(document.getElementById('dp-valor').value),
    vencimento:      document.getElementById('dp-vencimento').value,
    forma_pagamento: document.getElementById('dp-forma').value      || null,
    observacoes:     document.getElementById('dp-obs').value        || null,
  };
  const r = id
    ? await put(`/financeiro/pagar.php?id=${id}`, body)
    : await post('/financeiro/pagar.php', body);
  if (r?.ok) {
    toast(id ? 'Despesa atualizada!' : 'Despesa criada!', 'success');
    closeModal('modal-despesa');
    _pagLoaded = false; carregarPagar();
  } else {
    toast(r?.message || 'Erro', 'error');
    if (r?.errors) setFormErrors(r.errors);
  }
});

function abrirBaixaPag(id) {
  const c = _contas.find(x => x.id == id);
  if (!c) return;
  document.getElementById('bp-id').value = id;
  document.getElementById('bp-data').value = new Date().toISOString().slice(0,10);
  document.getElementById('bp-forma').value = c.forma_pagamento || 'outro';
  document.getElementById('bp-info').innerHTML =
    `<strong>${_esc(c.descricao)}</strong> — ${fmtM(c.valor)} · Vcto ${fmtD(c.vencimento)}`;
  openModal('modal-baixa-pag');
}

document.getElementById('form-baixa-pag').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = document.getElementById('bp-id').value;
  const r  = await put(`/financeiro/pagar.php?id=${id}`, {
    acao:           'baixa',
    pago_em:        document.getElementById('bp-data').value,
    forma_pagamento:document.getElementById('bp-forma').value,
  });
  if (r?.ok) {
    toast('Pagamento registrado!', 'success');
    closeModal('modal-baixa-pag');
    _pagLoaded = false; carregarPagar();
  } else {
    toast(r?.message || 'Erro', 'error');
  }
});

async function cancelarDespesa(id) {
  if (!confirmar('Cancelar esta despesa?')) return;
  const r = await del(`/financeiro/pagar.php?id=${id}`);
  if (r?.ok) { toast('Cancelada.', 'success'); _pagLoaded = false; carregarPagar(); }
  else toast(r?.message || 'Erro', 'error');
}

// ── REPASSES ──────────────────────────────────────────────────────────────────
async function carregarRepasses() {
  _repLoaded = true;
  const mes = document.getElementById('rep-mes').value;
  const psi = document.getElementById('rep-psi').value;
  if (!mes) { document.getElementById('tbody-repasses').innerHTML =
    '<tr><td colspan="7" style="text-align:center;color:var(--text-muted)">Selecione o mês</td></tr>'; return; }
  const [ano, m] = mes.split('-');
  const di = `${ano}-${m}-01`;
  const df = new Date(ano, m, 0).toISOString().slice(0,10);
  const params = new URLSearchParams({ data_inicio:di, data_fim:df, status:'realizada' });
  if (psi) params.set('psicologa_id', psi);
  const r = await get('/sessoes/index.php?' + params);
  if (!r?.ok) { toast('Erro ao carregar sessões', 'error'); return; }

  // Agrupa por profissional
  const map = {};
  r.data.forEach(s => {
    const pid = s.psicologa_id;
    if (!map[pid]) map[pid] = {
      nome: s.psicologa_nome, perc: s.percentual_repasse || 50,
      qtd: 0, bruto: 0
    };
    map[pid].qtd++;
    map[pid].bruto += (parseFloat(s.valor_paciente||0) + parseFloat(s.valor_terceiro||0));
  });

  const tbody = document.getElementById('tbody-repasses');
  if (!Object.keys(map).length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted)">Nenhuma sessão realizada no período.</td></tr>';
    return;
  }
  tbody.innerHTML = Object.values(map).map(p => {
    const percPsi  = parseFloat(p.perc) || 50;
    const percCli  = 100 - percPsi;
    const valPsi   = p.bruto * percPsi  / 100;
    const valCli   = p.bruto * percCli  / 100;
    return `<tr>
      <td><strong>${_esc(p.nome)}</strong></td>
      <td>${percPsi}%</td>
      <td style="text-align:right">${p.qtd}</td>
      <td style="text-align:right">${fmtM(p.bruto)}</td>
      <td style="text-align:right">${fmtM(valCli)}</td>
      <td style="text-align:right;font-weight:600;color:var(--primary)">${fmtM(valPsi)}</td>
      <td></td>
    </tr>`;
  }).join('');
}

// ── RELATÓRIOS ────────────────────────────────────────────────────────────────
async function carregarRelatorio() {
  _relLoaded = true;
  const di = document.getElementById('rel-di').value;
  const df = document.getElementById('rel-df').value;
  const r  = await get(`/financeiro/relatorio.php?data_inicio=${di}&data_fim=${df}`);
  if (!r?.ok) { toast('Erro ao carregar relatório', 'error'); return; }
  const d = r.data;
  const rs = d.resumo;

  document.getElementById('rel-cards').innerHTML = `
    <div class="fin-card verde">  <div class="fin-card-label">Recebido</div>  <div class="fin-card-value">${fmtM(rs.recebido)}</div></div>
    <div class="fin-card laranja"><div class="fin-card-label">A Receber</div> <div class="fin-card-value">${fmtM(rs.a_receber)}</div></div>
    <div class="fin-card vermelho"><div class="fin-card-label">Pago (Despesas)</div><div class="fin-card-value">${fmtM(rs.pago)}</div></div>
    <div class="fin-card laranja"><div class="fin-card-label">A Pagar</div>   <div class="fin-card-value">${fmtM(rs.a_pagar)}</div></div>
    <div class="fin-card ${rs.saldo >= 0 ? 'verde' : 'vermelho'}">
      <div class="fin-card-label">Saldo Líquido</div>
      <div class="fin-card-value">${fmtM(rs.saldo)}</div>
    </div>
  `;

  // Fluxo de caixa
  const tfl = document.getElementById('tbody-fluxo');
  if (!d.fluxo_caixa.length) {
    tfl.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted)">Sem dados</td></tr>';
  } else {
    tfl.innerHTML = d.fluxo_caixa.map(f => `<tr>
      <td><strong>${mesLabel(f.mes)}</strong></td>
      <td style="text-align:right;color:#059669">${fmtM(f.entradas)}</td>
      <td style="text-align:right;color:#dc2626">${fmtM(f.saidas)}</td>
      <td style="text-align:right;font-weight:600;color:${f.saldo>=0?'#059669':'#dc2626'}">${fmtM(f.saldo)}</td>
    </tr>`).join('');
  }

  // Recebimentos por profissional
  const trd = document.getElementById('tbody-rec-detalhe');
  if (!d.recebimentos_detalhe.length) {
    trd.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted)">Sem dados</td></tr>';
  } else {
    trd.innerHTML = d.recebimentos_detalhe.map(rd => `<tr>
      <td style="font-size:.82rem">${mesLabel(rd.mes)} · ${_esc(rd.psicologa)}</td>
      <td style="text-align:right">${rd.qtd_sessoes}</td>
      <td style="text-align:right">${fmtM(rd.valor_paciente)}</td>
      <td style="text-align:right">${fmtM(rd.valor_terceiro)}</td>
    </tr>`).join('');
  }

  // Recebimentos por forma de pagamento
  const formaLabel = { pix:'Pix', dinheiro:'Dinheiro', cartao:'Cartão',
    transferencia:'Transferência', link:'Link de Pgto', outro:'Outro' };
  const tmet = document.getElementById('tbody-metodo');
  const metodos = Object.entries(d.por_metodo || {});
  if (!metodos.length) {
    tmet.innerHTML = '<tr><td colspan="2" style="text-align:center;color:var(--text-muted)">Sem pagamentos registrados</td></tr>';
  } else {
    metodos.sort((a,b) => b[1]-a[1]);
    tmet.innerHTML = metodos.map(([k,v]) => `<tr>
      <td>${_esc(formaLabel[k] || k)}</td>
      <td style="text-align:right;font-weight:600;color:#059669">${fmtM(v)}</td>
    </tr>`).join('');
  }

  // Despesas por categoria
  const tcat = document.getElementById('tbody-categ');
  const cats = Object.entries(d.por_categoria_despesa || {});
  if (!cats.length) {
    tcat.innerHTML = '<tr><td colspan="2" style="text-align:center;color:var(--text-muted)">Sem despesas no período</td></tr>';
  } else {
    cats.sort((a,b) => b[1]-a[1]);
    tcat.innerHTML = cats.map(([k,v]) => `<tr>
      <td>${_esc(k)}</td>
      <td style="text-align:right;font-weight:600;color:#dc2626">${fmtM(v)}</td>
    </tr>`).join('');
  }
}

// ── Init ──────────────────────────────────────────────────────────────────────
(async () => {
  // Preenche selects de profissionais
  const rp = await get('/psicologas/index.php?ativo=1');
  if (rp?.ok) {
    _psiList = rp.data;
    ['rec-psi','rep-psi'].forEach(id => {
      const sel = document.getElementById(id);
      rp.data.forEach(p => sel.innerHTML += `<option value="${p.id}">${_esc(p.nome_exibicao)}</option>`);
    });
  }

  // Preenche select de pacientes
  const rpac = await get('/pacientes/index.php?ativo=1');
  if (rpac?.ok) {
    const sel = document.getElementById('rec-pac');
    rpac.data
      .sort((a,b) => (a.nome_registro||'').localeCompare(b.nome_registro||''))
      .forEach(p => sel.innerHTML += `<option value="${p.id}">${_esc(p.nome_registro || p.nome_social || '—')}</option>`);
  }

  // Defaults de datas
  const hoje = new Date();
  const ini  = new Date(hoje.getFullYear(), hoje.getMonth(), 1);
  const fim  = new Date(hoje.getFullYear(), hoje.getMonth() + 1, 0); // último dia do mês
  const diStr = ini.toISOString().slice(0,10);
  const dfStr = hoje.toISOString().slice(0,10);
  const dfMes = fim.toISOString().slice(0,10);
  const mes   = hoje.toISOString().slice(0,7);

  document.getElementById('rec-di').value  = diStr;
  document.getElementById('rec-df').value  = dfMes;
  ['pag-di','rel-di'].forEach(id => document.getElementById(id).value = diStr);
  ['pag-df','rel-df'].forEach(id => document.getElementById(id).value = dfStr);
  document.getElementById('rep-mes').value = mes;

  // Carrega aba inicial
  carregarReceber();
})();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
