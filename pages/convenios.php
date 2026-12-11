<?php
$titulo       = 'Convênios';
$pagina_atual = 'convenios';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Convênios</h1>
    <p class="page-sub">Planos de saúde, plataformas e parcerias</p>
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
          <th>Autorização</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-conv">
        <tr><td colspan="6" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modal-conv">
  <div class="modal" style="max-width:580px;">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-conv-title">Novo Convênio</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-conv')">✕</button>
    </div>
    <form id="form-conv">
      <div class="modal-body">
        <input type="hidden" id="conv-id">
        <div class="form-group">
          <label class="form-label">Nome *</label>
          <input type="text" class="form-control" id="conv-nome" required>
          <span class="form-error" id="error-nome"></span>
        </div>
        <div class="form-group">
          <label class="form-label">Código / Slug</label>
          <input type="text" class="form-control" id="conv-codigo_link" placeholder="ex: amil, sulamerica">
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
            <span class="form-error" id="error-forma_cobranca"></span>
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
        <div class="form-group">
          <label class="form-label">Instruções para o Agente</label>
          <textarea class="form-control" id="conv-instrucoes_agente" rows="3"></textarea>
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
  plano_saude: 'Plano de Saúde',
  plataforma:  'Plataforma',
  empresa:     'Empresa',
  outro:       'Outro',
};
const COB_LABELS = {
  paciente_paga_clinica: 'Paciente → Clínica',
  convenio_paga_clinica: 'Convênio → Clínica',
  coparticipacao:        'Coparticipação',
  pago_na_plataforma:    'Plataforma',
};

async function carregarConv() {
  const r = await get('/convenios/index.php');
  if (!r?.ok) { toast('Erro ao carregar', 'error'); return; }
  const isAdmin = Auth.user?.perfil === 'admin';
  const tbody = document.getElementById('tbody-conv');
  if (!r.data.length) {
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-muted);">Nenhum convênio cadastrado.</td></tr>';
    return;
  }
  tbody.innerHTML = r.data.map(c => `
    <tr>
      <td><strong>${c.nome}</strong>${c.codigo_link ? `<br><small style="color:var(--text-muted)">${c.codigo_link}</small>` : ''}</td>
      <td><span class="badge badge-blue">${CAT_LABELS[c.categoria] || c.categoria}</span></td>
      <td>${COB_LABELS[c.forma_cobranca] || c.forma_cobranca}</td>
      <td>${c.exige_autorizacao ? '<span class="badge badge-yellow">Sim</span>' : '—'}</td>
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

async function editarConv(id) {
  const r = await get(`/convenios/item.php?id=${id}`);
  if (!r?.ok) { toast('Erro', 'error'); return; }
  const c = r.data;
  document.getElementById('conv-id').value                  = c.id;
  document.getElementById('conv-nome').value                = c.nome;
  document.getElementById('conv-codigo_link').value         = c.codigo_link || '';
  document.getElementById('conv-categoria').value           = c.categoria;
  document.getElementById('conv-forma_cobranca').value      = c.forma_cobranca;
  document.getElementById('conv-encaminhamento').value      = c.encaminhamento;
  document.getElementById('conv-prazo_pagamento_dias').value = c.prazo_pagamento_dias || '';
  document.getElementById('conv-exige_autorizacao').checked = !!c.exige_autorizacao;
  document.getElementById('conv-instrucoes_agente').value   = c.instrucoes_agente || '';
  document.getElementById('modal-conv-title').textContent   = 'Editar Convênio';
  openModal('modal-conv');
}

async function toggleConv(id, ativo) {
  if (!confirmar(ativo ? 'Inativar este convênio?' : 'Ativar este convênio?')) return;
  const r = await put(`/convenios/item.php?id=${id}`, { ativo: !ativo });
  if (r?.ok) { toast('Atualizado!', 'success'); carregarConv(); }
  else toast(r?.message || 'Erro', 'error');
}

document.getElementById('form-conv').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = document.getElementById('conv-id').value;
  const body = {
    nome:                 document.getElementById('conv-nome').value,
    codigo_link:          document.getElementById('conv-codigo_link').value || null,
    categoria:            document.getElementById('conv-categoria').value,
    forma_cobranca:       document.getElementById('conv-forma_cobranca').value,
    encaminhamento:       document.getElementById('conv-encaminhamento').value,
    prazo_pagamento_dias: parseInt(document.getElementById('conv-prazo_pagamento_dias').value) || null,
    exige_autorizacao:    document.getElementById('conv-exige_autorizacao').checked,
    instrucoes_agente:    document.getElementById('conv-instrucoes_agente').value || null,
  };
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

if (Auth.user?.perfil === 'admin') {
  document.getElementById('btn-novo-conv-wrap').innerHTML =
    `<button class="btn btn-primary" onclick="
      document.getElementById('conv-id').value='';
      document.getElementById('form-conv').reset();
      document.getElementById('modal-conv-title').textContent='Novo Convênio';
      openModal('modal-conv')
    ">+ Novo Convênio</button>`;
}

carregarConv();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
