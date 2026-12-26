<?php
$titulo       = 'Serviços / Modalidades';
$pagina_atual = 'tipos';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Serviços / Modalidades</h1>
    <p class="page-sub">Tipos de atendimento e configurações de sessões</p>
  </div>
  <div id="btn-novo-tipo-wrap"></div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th>Nome</th>
          <th>Duração</th>
          <th>Intervalo</th>
          <th>Valor Particular</th>
          <th>Flags</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-tipos">
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modal-tipo">
  <div class="modal">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-tipo-title">Novo Tipo</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-tipo')">✕</button>
    </div>
    <form id="form-tipo">
      <div class="modal-body">
        <input type="hidden" id="tipo-id">
        <div class="form-group">
          <label class="form-label">Nome *</label>
          <input type="text" class="form-control" id="tipo-nome" required>
          <span class="form-error" id="error-nome"></span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Duração (min) *</label>
            <input type="number" class="form-control" id="tipo-duracao_min" min="1" required>
            <span class="form-error" id="error-duracao_min"></span>
          </div>
          <div class="form-group">
            <label class="form-label">Intervalo após (min)</label>
            <input type="number" class="form-control" id="tipo-intervalo_apos_min" min="0" value="10">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Valor Particular / sem convênio (R$)</label>
          <input type="number" class="form-control" id="tipo-valor_padrao" min="0" step="0.01" value="0">
        </div>
        <div class="form-group" style="display:flex;flex-direction:column;gap:.5rem;">
          <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
            <input type="checkbox" id="tipo-permite_recorrencia" checked>
            Permite recorrência
          </label>
          <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
            <input type="checkbox" id="tipo-exige_elegibilidade">
            Exige elegibilidade social
          </label>
          <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
            <input type="checkbox" id="tipo-exige_confirmacao_humana">
            Exige confirmação humana (WhatsApp)
          </label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-tipo')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
async function carregarTipos() {
  const r = await get('/tipos/index.php');
  if (!r?.ok) { toast('Erro ao carregar', 'error'); return; }
  const isAdmin = Auth.user?.perfil === 'admin';
  const tbody = document.getElementById('tbody-tipos');
  if (!r.data.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Nenhum tipo cadastrado.</td></tr>';
    return;
  }
  tbody.innerHTML = r.data.map(t => `
    <tr>
      <td><strong>${t.nome}</strong></td>
      <td>${t.duracao_min} min</td>
      <td>${t.intervalo_apos_min} min</td>
      <td>${fmtMoeda(t.valor_padrao)}</td>
      <td>
        ${t.permite_recorrencia      ? '<span class="badge badge-blue">Recorrência</span>' : ''}
        ${t.exige_elegibilidade      ? '<span class="badge badge-yellow">Elegib.</span>'   : ''}
        ${t.exige_confirmacao_humana ? '<span class="badge badge-red">Conf. Humana</span>' : ''}
      </td>
      <td>${t.ativo ? '<span class="badge badge-green">Ativo</span>' : '<span class="badge badge-gray">Inativo</span>'}</td>
      <td>
        ${isAdmin ? `
          <button class="btn btn-sm btn-outline" onclick="editarTipo(${t.id})">Editar</button>
          <button class="btn btn-sm btn-ghost" onclick="toggleTipo(${t.id}, ${t.ativo})">${t.ativo ? 'Inativar' : 'Ativar'}</button>
        ` : ''}
      </td>
    </tr>
  `).join('');
}

async function editarTipo(id) {
  const r = await get(`/tipos/item.php?id=${id}`);
  if (!r?.ok) { toast('Erro ao carregar', 'error'); return; }
  const t = r.data;
  document.getElementById('tipo-id').value                       = t.id;
  document.getElementById('tipo-nome').value                     = t.nome ?? '';
  document.getElementById('tipo-duracao_min').value              = t.duracao_min ?? '';
  document.getElementById('tipo-intervalo_apos_min').value       = t.intervalo_apos_min ?? 10;
  document.getElementById('tipo-valor_padrao').value             = t.valor_padrao ?? 0;
  document.getElementById('tipo-permite_recorrencia').checked    = t.permite_recorrencia == null ? true : !!t.permite_recorrencia;
  document.getElementById('tipo-exige_elegibilidade').checked    = !!t.exige_elegibilidade;
  document.getElementById('tipo-exige_confirmacao_humana').checked = !!t.exige_confirmacao_humana;
  document.getElementById('modal-tipo-title').textContent = 'Editar Tipo';
  openModal('modal-tipo');
}

async function toggleTipo(id, ativo) {
  if (!confirmar(ativo ? 'Inativar este tipo?' : 'Ativar este tipo?')) return;
  const r = await put(`/tipos/item.php?id=${id}`, { ativo: !ativo });
  if (r?.ok) { toast('Atualizado!', 'success'); carregarTipos(); }
  else toast(r?.message || 'Erro', 'error');
}

document.getElementById('form-tipo').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = document.getElementById('tipo-id').value;
  const body = {
    nome:                    document.getElementById('tipo-nome').value,
    duracao_min:             parseInt(document.getElementById('tipo-duracao_min').value),
    intervalo_apos_min:      parseInt(document.getElementById('tipo-intervalo_apos_min').value),
    valor_padrao:            parseFloat(document.getElementById('tipo-valor_padrao').value),
    permite_recorrencia:     document.getElementById('tipo-permite_recorrencia').checked,
    exige_elegibilidade:     document.getElementById('tipo-exige_elegibilidade').checked,
    exige_confirmacao_humana:document.getElementById('tipo-exige_confirmacao_humana').checked,
  };
  const r = id
    ? await put(`/tipos/item.php?id=${id}`, body)
    : await post('/tipos/index.php', body);
  if (r?.ok) {
    toast(id ? 'Tipo atualizado!' : 'Tipo criado!', 'success');
    closeModal('modal-tipo');
    carregarTipos();
  } else {
    toast(r?.message || 'Erro', 'error');
    if (r?.errors) setFormErrors(r.errors);
  }
});

if (Auth.user?.perfil === 'admin') {
  document.getElementById('btn-novo-tipo-wrap').innerHTML =
    `<button class="btn btn-primary" onclick="
      document.getElementById('tipo-id').value='';
      document.getElementById('form-tipo').reset();
      document.getElementById('tipo-permite_recorrencia').checked=true;
      document.getElementById('modal-tipo-title').textContent='Novo Tipo';
      openModal('modal-tipo')
    ">+ Novo Tipo</button>`;
}

carregarTipos();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
