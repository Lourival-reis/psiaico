<?php
$titulo        = 'Bloqueios';
$pagina_atual  = 'bloqueios';
$usuario_perfil = 'psicologa';
$usuario_nome   = '';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Meus Bloqueios</h1>
  <button class="btn btn-primary" onclick="abrirModal()">
    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
    Novo Bloqueio
  </button>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Início</th>
          <th>Fim</th>
          <th>Motivo</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modal">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title" id="modal-titulo">Novo Bloqueio</span>
      <button class="btn btn-icon btn-outline" onclick="closeModal('modal')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="f-id">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Início *</label>
          <input type="datetime-local" id="f-inicio" class="form-control">
          <div class="form-error" id="error-inicio"></div>
        </div>
        <div class="form-group">
          <label class="form-label">Fim *</label>
          <input type="datetime-local" id="f-fim" class="form-control">
          <div class="form-error" id="error-fim"></div>
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Motivo</label>
        <input type="text" id="f-motivo" class="form-control" placeholder="Ex.: Férias, compromisso pessoal…">
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal')">Cancelar</button>
      <button class="btn btn-primary" onclick="salvar()">Salvar</button>
    </div>
  </div>
</div>

<script>
async function carregar() {
  const res = await get('/bloqueios/index.php');
  renderTabela(res?.data || []);
}

function renderTabela(lista) {
  const tbody = document.getElementById('tbody');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted);padding:32px">Nenhum bloqueio cadastrado</td></tr>';
    return;
  }
  tbody.innerHTML = lista.map(b => `
    <tr>
      <td>${fmtData(b.inicio)}</td>
      <td>${fmtData(b.fim)}</td>
      <td>${b.motivo || '<span class="text-muted">—</span>'}</td>
      <td>
        <button class="btn btn-sm btn-outline" onclick="editar(${b.id})">Editar</button>
        <button class="btn btn-sm btn-danger" onclick="excluir(${b.id})">Excluir</button>
      </td>
    </tr>
  `).join('');
}

function abrirModal(b = null) {
  document.getElementById('f-id').value     = b?.id || '';
  document.getElementById('f-inicio').value = b?.inicio ? b.inicio.replace(' ', 'T').slice(0,16) : '';
  document.getElementById('f-fim').value    = b?.fim    ? b.fim.replace(' ', 'T').slice(0,16)    : '';
  document.getElementById('f-motivo').value = b?.motivo || '';
  document.getElementById('modal-titulo').textContent = b ? 'Editar Bloqueio' : 'Novo Bloqueio';
  setFormErrors({});
  openModal('modal');
}

async function editar(id) {
  const res = await get(`/bloqueios/item.php?id=${id}`);
  if (res?.ok) abrirModal(res.data);
}

async function salvar() {
  setFormErrors({});
  const id     = document.getElementById('f-id').value;
  const inicio = document.getElementById('f-inicio').value;
  const fim    = document.getElementById('f-fim').value;
  const motivo = document.getElementById('f-motivo').value.trim();

  const erros = {};
  if (!inicio) erros.inicio = 'Obrigatório';
  if (!fim)    erros.fim    = 'Obrigatório';
  if (inicio && fim && inicio >= fim) erros.fim = 'Fim deve ser após o início';
  if (Object.keys(erros).length) { setFormErrors(erros); return; }

  const body = { inicio: inicio.replace('T', ' '), fim: fim.replace('T', ' '), motivo: motivo || null };

  const res = id
    ? await put(`/bloqueios/item.php?id=${id}`, body)
    : await post('/bloqueios/index.php', body);

  if (res?.ok) {
    toast(id ? 'Bloqueio atualizado.' : 'Bloqueio criado.', 'success');
    closeModal('modal');
    carregar();
  } else {
    toast(res?.message || 'Erro ao salvar.', 'error');
    if (res?.errors) setFormErrors(res.errors);
  }
}

async function excluir(id) {
  if (!confirm('Excluir este bloqueio?')) return;
  const res = await del(`/bloqueios/item.php?id=${id}`);
  if (res?.ok) {
    toast('Bloqueio excluído.', 'success');
    carregar();
  } else {
    toast(res?.message || 'Erro ao excluir.', 'error');
  }
}

document.addEventListener('DOMContentLoaded', carregar);
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
