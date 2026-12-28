<?php
$titulo       = 'Convênios';
$pagina_atual = 'convenios';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Convênios</h1>
    <p class="page-sub">Planos de saúde, plataformas e parcerias — valores e profissionais</p>
  </div>
  <div id="btn-novo-conv-wrap"></div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th>Nome</th>
          <th>Categoria</th>
          <th>Cobrança</th>
          <th>Tipos com preço</th>
          <th>Profissionais</th>
          <th>Vencimento</th>
          <th>WhatsApp</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-conv">
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<style>
.conv-tab {
  background: none; border: none; padding: .55rem 1rem;
  font-size: .875rem; color: var(--text-muted); cursor: pointer;
  border-bottom: 2px solid transparent; margin-bottom: -2px;
  font-weight: 500; transition: color .15s;
}
.conv-tab:hover { color: var(--text); }
.conv-tab.active { color: var(--primary); border-bottom-color: var(--primary); }
</style>

<!-- Modal Convênio -->
<div class="modal-overlay" id="modal-conv">
  <div class="modal" style="max-width:680px;">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-conv-title">Novo Convênio</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-conv')">✕</button>
    </div>
    <form id="form-conv">
      <!-- Abas -->
      <div style="display:flex;border-bottom:2px solid var(--border);padding:0 1.25rem;gap:.25rem;">
        <button type="button" class="conv-tab active" data-tab="dados"         onclick="setConvTab('dados')">Dados Gerais</button>
        <button type="button" class="conv-tab"        data-tab="valores"       onclick="setConvTab('valores')">Valores</button>
        <button type="button" class="conv-tab"        data-tab="profissionais" onclick="setConvTab('profissionais')">Profissionais</button>
      </div>

      <div class="modal-body" style="max-height:68vh;overflow-y:auto;">
        <input type="hidden" id="conv-id">

        <!-- ── Aba: Dados Gerais ── -->
        <div id="conv-tab-dados">
          <div class="form-group">
            <label class="form-label">Nome *</label>
            <input type="text" class="form-control" id="conv-nome" required>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
            <div class="form-group">
              <label class="form-label">Categoria</label>
              <select class="form-control" id="conv-categoria">
                <option value="plano_saude">Plano de Saúde</option>
                <option value="plataforma">Plataforma</option>
                <option value="empresa">Empresa</option>
                <option value="outro" selected>Outro</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Forma de Cobrança *</label>
              <select class="form-control" id="conv-forma_cobranca" required>
                <option value="paciente_paga_clinica">Paciente paga clínica</option>
                <option value="convenio_paga_clinica">Convênio paga clínica</option>
                <option value="coparticipacao">Coparticipação</option>
                <option value="pago_na_plataforma">Pago na plataforma</option>
              </select>
            </div>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
            <div class="form-group">
              <label class="form-label">Encaminhamento</label>
              <select class="form-control" id="conv-encaminhamento">
                <option value="agente">Agente (auto)</option>
                <option value="humano">Humano</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Prazo Pagamento (dias)</label>
              <input type="number" class="form-control" id="conv-prazo_pagamento_dias" min="0">
            </div>
          </div>
          <div class="form-group">
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
              <input type="checkbox" id="conv-exige_autorizacao">
              Exige autorização prévia
            </label>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
            <div class="form-group">
              <label class="form-label">Vencimento do Contrato</label>
              <input type="date" class="form-control" id="conv-data_vencimento_contrato">
              <div class="form-hint">Data em que o contrato expira.</div>
            </div>
            <div class="form-group">
              <label class="form-label">WhatsApp de Contato</label>
              <input type="text" class="form-control" id="conv-fone_whatsapp"
                     placeholder="5531999999999" maxlength="20">
              <div class="form-hint">Número com código do país (sem + ou espaços).</div>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Instruções para o Agente</label>
            <textarea class="form-control" id="conv-instrucoes_agente" rows="3"
              placeholder="Ex.: paciente não paga copay; cobrar apenas R$30 de coparticipação…"></textarea>
          </div>
        </div>

        <!-- ── Aba: Valores ── -->
        <div id="conv-tab-valores" style="display:none;">
          <div id="conv-valores-novo" style="text-align:center;color:var(--text-muted);padding:2.5rem 0;">
            Salve o convênio primeiro para configurar os valores.
          </div>
          <div id="conv-valores-edit" style="display:none;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.75rem;">
              <h3 style="font-size:.95rem;font-weight:600;margin:0;color:var(--text);">Preços por Tipo de Atendimento</h3>
              <small style="color:var(--text-muted);">Valor 0,00 = não cobrado / a combinar</small>
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
              <thead>
                <tr style="background:var(--surface-alt,#f7f7f7);">
                  <th style="padding:6px 10px;text-align:left;color:var(--text-muted);font-weight:500;">Tipo</th>
                  <th style="padding:6px 10px;text-align:right;color:var(--text-muted);font-weight:500;">Valor Paciente (R$)</th>
                  <th style="padding:6px 10px;text-align:right;color:var(--text-muted);font-weight:500;">Valor Convênio (R$)</th>
                </tr>
              </thead>
              <tbody id="tbody-precos"></tbody>
            </table>
          </div>
        </div>

        <!-- ── Aba: Profissionais ── -->
        <div id="conv-tab-profissionais" style="display:none;">
          <div id="conv-psis-novo" style="text-align:center;color:var(--text-muted);padding:2.5rem 0;">
            Salve o convênio primeiro para vincular profissionais.
          </div>
          <div id="conv-psis-edit" style="display:none;">
            <h3 style="font-size:.95rem;font-weight:600;margin:0 0 .75rem;color:var(--text);">Profissionais que Atendem</h3>
            <div id="lista-profissionais"
                 style="display:flex;flex-wrap:wrap;gap:.5rem 1.5rem;"></div>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-conv')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
const CAT_LABELS = {
  plano_saude:     'Plano de Saúde',
  plataforma:      'Plataforma',
  empresa:         'Empresa',
  convenio:        'Convênio',
  valor_acessivel: 'Val. Acessível',
  particular:      'Particular',
  especial:        'Especial',
  outro:           'Outro',
};
const COB_LABELS = {
  paciente_paga_clinica:   'Paciente → Clínica',
  convenio_paga_clinica:   'Convênio → Clínica',
  terceiro_paga_clinica:   'Terceiro → Clínica',
  coparticipacao:          'Coparticipação',
  pago_na_plataforma:      'Plataforma',
};

let _tipos        = [];   // cache de tipos_atendimento
let _psicologas   = [];   // cache de profissionais

// ── Carrega a lista ──────────────────────────────────────────────────────────
async function carregarConv() {
  const r = await get('/convenios/index.php');
  if (!r?.ok) { toast('Erro ao carregar', 'error'); return; }
  const isAdmin = Auth.user?.perfil === 'admin';
  const tbody   = document.getElementById('tbody-conv');
  if (!r.data.length) {
    tbody.innerHTML = '<tr><td colspan="9" style="text-align:center;color:var(--text-muted);">Nenhum convênio cadastrado.</td></tr>';
    return;
  }
  tbody.innerHTML = r.data.map(c => `
    <tr>
      <td><strong>${c.nome}</strong>${c.codigo_link ? `<br><small style="color:var(--text-muted)">${c.codigo_link}</small>` : ''}</td>
      <td><span class="badge badge-blue">${CAT_LABELS[c.categoria || c.tipo] || c.categoria || c.tipo || '—'}</span></td>
      <td style="font-size:.82rem">${COB_LABELS[c.forma_cobranca] || c.forma_cobranca}</td>
      <td style="color:var(--text-muted);font-size:.82rem">—</td>
      <td style="color:var(--text-muted);font-size:.82rem">—</td>
      <td style="font-size:.82rem">${_fmtVencimento(c.data_vencimento_contrato)}</td>
      <td style="font-size:.82rem">${c.fone_whatsapp ? `<a href="https://wa.me/${c.fone_whatsapp}" target="_blank" style="color:var(--primary)">📱 ${c.fone_whatsapp}</a>` : '<span style="color:var(--text-muted)">—</span>'}</td>
      <td>${c.ativo ? '<span class="badge badge-green">Ativo</span>' : '<span class="badge badge-gray">Inativo</span>'}</td>
      <td>
        ${isAdmin ? `
          <button class="btn btn-sm btn-outline" onclick="editarConv(${c.id})">Editar</button>
          <button class="btn btn-sm btn-ghost" onclick="toggleConv(${c.id}, ${c.ativo})">${c.ativo ? 'Inativar' : 'Ativar'}</button>
        ` : ''}
      </td>
    </tr>
  `).join('');
}

// ── Troca de aba ────────────────────────────────────────────────────────────
function setConvTab(tab) {
  ['dados','valores','profissionais'].forEach(t => {
    document.getElementById(`conv-tab-${t}`).style.display = t === tab ? '' : 'none';
    document.querySelectorAll(`.conv-tab[data-tab="${t}"]`)
      .forEach(btn => btn.classList.toggle('active', t === tab));
  });
}

// ── Abre modal de edição ─────────────────────────────────────────────────────
async function editarConv(id) {
  // Carrega dados do convênio (já inclui convenio_valores e psicologa_convenios)
  const [rConv, rTipos, rPsis] = await Promise.all([
    get(`/convenios/item.php?id=${id}`),
    _tipos.length     ? Promise.resolve({ ok:true, data:_tipos })   : get('/tipos/index.php'),
    _psicologas.length? Promise.resolve({ ok:true, data:_psicologas }) : get('/psicologas/index.php'),
  ]);
  if (!rConv?.ok) { toast('Erro ao carregar convênio', 'error'); return; }

  if (rTipos?.ok)  _tipos      = rTipos.data;
  if (rPsis?.ok)   _psicologas = rPsis.data;

  const c = rConv.data;

  // Campos básicos
  document.getElementById('conv-id').value                   = c.id;
  document.getElementById('conv-nome').value                 = c.nome;
  document.getElementById('conv-categoria').value            = c.categoria || c.tipo || 'outro';
  document.getElementById('conv-forma_cobranca').value       = c.forma_cobranca === 'terceiro_paga_clinica'
      ? 'convenio_paga_clinica' : c.forma_cobranca;
  document.getElementById('conv-encaminhamento').value       = c.encaminhamento || 'agente';
  document.getElementById('conv-prazo_pagamento_dias').value = c.prazo_pagamento_dias || '';
  document.getElementById('conv-exige_autorizacao').checked         = !!c.exige_autorizacao;
  document.getElementById('conv-data_vencimento_contrato').value    = c.data_vencimento_contrato ? c.data_vencimento_contrato.slice(0,10) : '';
  document.getElementById('conv-fone_whatsapp').value               = c.fone_whatsapp || '';
  document.getElementById('conv-instrucoes_agente').value           = c.instrucoes_agente || '';
  document.getElementById('modal-conv-title').textContent           = 'Editar Convênio';

  // Aba Valores — mostrar tabela
  _renderPrecos(c.convenio_valores || []);
  document.getElementById('conv-valores-novo').style.display  = 'none';
  document.getElementById('conv-valores-edit').style.display  = '';

  // Aba Profissionais — mostrar checkboxes
  _renderProfissionais(c.psicologa_convenios || []);
  document.getElementById('conv-psis-novo').style.display = 'none';
  document.getElementById('conv-psis-edit').style.display = '';

  setConvTab('dados');
  openModal('modal-conv');
}

// ── Renderiza tabela de preços ───────────────────────────────────────────────
function _renderPrecos(existentes) {
  const mapPrecos = {};
  existentes.forEach(v => { mapPrecos[v.tipo_id] = v; });

  const tbody = document.getElementById('tbody-precos');
  if (!_tipos.length) {
    tbody.innerHTML = '<tr><td colspan="3" style="color:var(--text-muted);padding:8px 10px">Nenhum tipo de atendimento cadastrado.</td></tr>';
    return;
  }
  tbody.innerHTML = _tipos.map(t => {
    const ex = mapPrecos[t.id] || {};
    return `
      <tr style="border-top:1px solid var(--border);">
        <td style="padding:6px 10px;">${t.nome}</td>
        <td style="padding:6px 10px;text-align:right;">
          <input type="number" class="form-control"
                 data-tipo="${t.id}" data-campo="vp"
                 value="${fmtDecimal(ex.valor_paciente ?? 0)}"
                 step="0.01" min="0" style="width:110px;text-align:right;padding:4px 8px;">
        </td>
        <td style="padding:6px 10px;text-align:right;">
          <input type="number" class="form-control"
                 data-tipo="${t.id}" data-campo="vc"
                 value="${fmtDecimal(ex.valor_terceiro ?? 0)}"
                 step="0.01" min="0" style="width:110px;text-align:right;padding:4px 8px;">
        </td>
      </tr>`;
  }).join('');
}

// ── Renderiza checkboxes de profissionais ────────────────────────────────────
function _renderProfissionais(vinculadas) {
  const idsVinc = new Set(vinculadas.map(p => p.id));
  const wrap    = document.getElementById('lista-profissionais');
  if (!_psicologas.length) {
    wrap.innerHTML = '<span style="color:var(--text-muted);font-size:.85rem">Nenhuma profissional cadastrada.</span>';
    return;
  }
  wrap.innerHTML = _psicologas
    .filter(p => p.ativo)
    .map(p => `
      <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.88rem;white-space:nowrap;">
        <input type="checkbox" data-psi="${p.id}" ${idsVinc.has(p.id) ? 'checked' : ''}>
        ${p.nome_exibicao}
      </label>
    `).join('');
}

function fmtDecimal(v) {
  return parseFloat(v || 0).toFixed(2);
}

function _fmtVencimento(d) {
  if (!d) return '<span style="color:var(--text-muted)">—</span>';
  const dt   = new Date(d + 'T00:00:00');
  const hoje = new Date(); hoje.setHours(0,0,0,0);
  const diff = Math.ceil((dt - hoje) / 86400000);
  const str  = dt.toLocaleDateString('pt-BR');
  if (diff < 0)  return `<span style="color:#dc2626;font-weight:600">${str} (vencido)</span>`;
  if (diff <= 30) return `<span style="color:#d97706;font-weight:600">${str} (${diff}d)</span>`;
  return `<span>${str}</span>`;
}

// ── Coleta preços da tabela ──────────────────────────────────────────────────
function _coletarValores() {
  return Array.from(document.querySelectorAll('#tbody-precos tr')).map(tr => {
    const vp = tr.querySelector('[data-campo="vp"]');
    const vc = tr.querySelector('[data-campo="vc"]');
    if (!vp) return null;
    return {
      tipo_id:        parseInt(vp.dataset.tipo),
      valor_paciente: parseFloat(vp.value) || 0,
      valor_terceiro: parseFloat(vc?.value) || 0,
    };
  }).filter(Boolean);
}

// ── Coleta IDs de profissionais marcadas ────────────────────────────────────
function _coletarPsicologaIds() {
  return Array.from(document.querySelectorAll('#lista-profissionais [data-psi]:checked'))
    .map(el => parseInt(el.dataset.psi));
}

// ── Toggle ativo/inativo ─────────────────────────────────────────────────────
async function toggleConv(id, ativo) {
  if (!confirmar(ativo ? 'Inativar este convênio?' : 'Ativar este convênio?')) return;
  const r = await put(`/convenios/item.php?id=${id}`, { ativo: !ativo });
  if (r?.ok) { toast('Atualizado!', 'success'); carregarConv(); }
  else toast(r?.message || 'Erro', 'error');
}

// ── Submit do formulário ─────────────────────────────────────────────────────
document.getElementById('form-conv').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = document.getElementById('conv-id').value;
  const body = {
    nome:                 document.getElementById('conv-nome').value,
    categoria:            document.getElementById('conv-categoria').value,
    forma_cobranca:       document.getElementById('conv-forma_cobranca').value,
    encaminhamento:       document.getElementById('conv-encaminhamento').value,
    prazo_pagamento_dias: parseInt(document.getElementById('conv-prazo_pagamento_dias').value) || null,
    exige_autorizacao:          document.getElementById('conv-exige_autorizacao').checked,
    data_vencimento_contrato:   document.getElementById('conv-data_vencimento_contrato').value || null,
    fone_whatsapp:              document.getElementById('conv-fone_whatsapp').value.replace(/\D/g, '') || null,
    instrucoes_agente:          document.getElementById('conv-instrucoes_agente').value || null,
  };

  // Inclui preços e profissionais somente ao editar
  if (id) {
    body.valores       = _coletarValores();
    body.psicologa_ids = _coletarPsicologaIds();
  }

  const r = id
    ? await put(`/convenios/item.php?id=${id}`, body)
    : await post('/convenios/index.php', body);

  if (r?.ok) {
    toast(id ? 'Convênio atualizado!' : 'Convênio criado!', 'success');
    closeModal('modal-conv');
    carregarConv();
  } else {
    toast(r?.message || 'Erro', 'error');
    if (r?.errors) setFormErrors(r.errors);
  }
});

// ── Botão "Novo Convênio" ────────────────────────────────────────────────────
if (Auth.user?.perfil === 'admin') {
  document.getElementById('btn-novo-conv-wrap').innerHTML =
    `<button class="btn btn-primary" onclick="
      document.getElementById('conv-id').value='';
      document.getElementById('form-conv').reset();
      document.getElementById('modal-conv-title').textContent='Novo Convênio';
      document.getElementById('conv-valores-novo').style.display='';
      document.getElementById('conv-valores-edit').style.display='none';
      document.getElementById('conv-psis-novo').style.display='';
      document.getElementById('conv-psis-edit').style.display='none';
      setConvTab('dados');
      openModal('modal-conv')
    ">+ Novo Convênio</button>`;
}

carregarConv();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
