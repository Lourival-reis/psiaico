<?php
$titulo       = 'Salas';
$pagina_atual = 'salas';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Salas</h1>
    <p class="page-sub">Salas de atendimento presencial</p>
  </div>
  <div id="btn-nova-sala-wrap"></div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th>Nome</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-salas">
        <tr><td colspan="3" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modal-sala">
  <div class="modal">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-sala-title">Nova Sala</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-sala')">✕</button>
    </div>
    <form id="form-sala">
      <div class="modal-body">
        <input type="hidden" id="sala-id">
        <div class="form-group">
          <label class="form-label">Nome *</label>
          <input type="text" class="form-control" id="sala-nome" required>
          <span class="form-error" id="error-nome"></span>
        </div>
        <div class="form-group">
          <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
            <input type="checkbox" id="sala-ativo" checked>
            Sala ativa
          </label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-sala')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
async function carregarSalas() {
  const r = await get('/salas/index.php');
  if (!r?.ok) { toast('Erro ao carregar salas', 'error'); return; }
  const isAdmin = Auth.user?.perfil === 'admin';
  const tbody = document.getElementById('tbody-salas');
  if (!r.data.length) {
    tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:var(--text-muted);">Nenhuma sala cadastrada.</td></tr>';
    return;
  }
  tbody.innerHTML = r.data.map(s => `
    <tr>
      <td><strong>${s.nome}</strong></td>
      <td>${s.ativo ? '<span class="badge badge-green">Ativa</span>' : '<span class="badge badge-gray">Inativa</span>'}</td>
      <td>
        ${isAdmin ? `
          <button class="btn btn-sm btn-outline" onclick="editarSala(${s.id}, '${s.nome.replace(/'/g,"\\'")}', ${s.ativo})">Editar</button>
          <button class="btn btn-sm btn-ghost" onclick="toggleSala(${s.id}, ${s.ativo})">${s.ativo ? 'Inativar' : 'Ativar'}</button>
        ` : ''}
      </td>
    </tr>
  `).join('');
}

function editarSala(id, nome, ativo) {
  document.getElementById('sala-id').value     = id;
  document.getElementById('sala-nome').value   = nome;
  document.getElementById('sala-ativo').checked = !!ativo;
  document.getElementById('modal-sala-title').textContent = 'Editar Sala';
  openModal('modal-sala');
}

async function toggleSala(id, ativo) {
  if (!confirmar(ativo ? 'Inativar esta sala?' : 'Ativar esta sala?')) return;
  const r = await put(`/salas/item.php?id=${id}`, { ativo: !ativo });
  if (r?.ok) { toast('Sala atualizada!', 'success'); carregarSalas(); }
  else toast(r?.message || 'Erro', 'error');
}

document.getElementById('form-sala').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id   = document.getElementById('sala-id').value;
  const body = {
    nome:  document.getElementById('sala-nome').value,
    ativo: document.getElementById('sala-ativo').checked,
  };
  const r = id
    ? await put(`/salas/item.php?id=${id}`, body)
    : await post('/salas/index.php', body);
  if (r?.ok) {
    toast(id ? 'Sala atualizada!' : 'Sala criada!', 'success');
    closeModal('modal-sala');
    carregarSalas();
  } else {
    toast(r?.message || 'Erro', 'error');
    if (r?.errors) setFormErrors(r.errors);
  }
});

if (Auth.user?.perfil === 'admin') {
  document.getElementById('btn-nova-sala-wrap').innerHTML =
    `<button class="btn btn-primary" onclick="
      document.getElementById('sala-id').value='';
      document.getElementById('form-sala').reset();
      document.getElementById('sala-ativo').checked=true;
      document.getElementById('modal-sala-title').textContent='Nova Sala';
      openModal('modal-sala')
    ">+ Nova Sala</button>`;
}

carregarSalas();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
