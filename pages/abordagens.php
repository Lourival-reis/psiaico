<?php
$titulo       = 'Abordagens';
$pagina_atual = 'abordagens';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Abordagens Terapêuticas</h1>
    <p class="page-sub">Abordagens oferecidas pela clínica</p>
  </div>
  <div id="btn-nova-abord-wrap"></div>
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
      <tbody id="tbody-abord">
        <tr><td colspan="3" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modal-abord">
  <div class="modal">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-abord-title">Nova Abordagem</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-abord')">✕</button>
    </div>
    <form id="form-abord">
      <div class="modal-body">
        <input type="hidden" id="abord-id">
        <div class="form-group">
          <label class="form-label">Nome *</label>
          <input type="text" class="form-control" id="abord-nome" required>
          <span class="form-error" id="error-nome"></span>
        </div>
        <div class="form-group">
          <label class="form-label">Descrição Pública</label>
          <textarea class="form-control" id="abord-descricao_publica" rows="3"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-abord')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
async function carregarAbord() {
  const r = await get('/abordagens/index.php');
  if (!r?.ok) { toast('Erro ao carregar', 'error'); return; }
  const isAdmin = Auth.user?.perfil === 'admin';
  const tbody = document.getElementById('tbody-abord');
  if (!r.data.length) {
    tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:var(--text-muted);">Nenhuma abordagem cadastrada.</td></tr>';
    return;
  }
  tbody.innerHTML = r.data.map(a => `<tr>
    <td><strong>${a.nome}</strong>${a.descricao_publica ? `<br><small style="color:var(--text-muted)">${a.descricao_publica.substring(0,80)}…</small>` : ''}</td>
    <td>${a.ativo ? '<span class="badge badge-green">Ativa</span>' : '<span class="badge badge-gray">Inativa</span>'}</td>
    <td>
      ${isAdmin ? `
        <button class="btn btn-sm btn-outline" onclick="editarAbord(${a.id})">Editar</button>
        <button class="btn btn-sm btn-ghost" onclick="toggleAbord(${a.id}, ${a.ativo})">${a.ativo ? 'Inativar' : 'Ativar'}</button>
      ` : ''}
    </td>
  </tr>`).join('');
}

async function editarAbord(id) {
  const r = await get(`/abordagens/item.php?id=${id}`);
  if (!r?.ok) { toast('Erro', 'error'); return; }
  const a = r.data;
  document.getElementById('abord-id').value                 = a.id;
  document.getElementById('abord-nome').value               = a.nome;
  document.getElementById('abord-descricao_publica').value  = a.descricao_publica || '';
  document.getElementById('modal-abord-title').textContent = 'Editar Abordagem';
  openModal('modal-abord');
}

async function toggleAbord(id, ativo) {
  if (!confirmar(ativo ? 'Inativar esta abordagem?' : 'Ativar esta abordagem?')) return;
  const r = await put(`/abordagens/item.php?id=${id}`, { ativo: !ativo });
  if (r?.ok) { toast('Atualizado!', 'success'); carregarAbord(); }
  else toast(r?.message || 'Erro', 'error');
}

document.getElementById('form-abord').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id   = document.getElementById('abord-id').value;
  const body = {
    nome:              document.getElementById('abord-nome').value,
    descricao_publica: document.getElementById('abord-descricao_publica').value || null,
  };
  const r = id
    ? await put(`/abordagens/item.php?id=${id}`, body)
    : await post('/abordagens/index.php', body);
  if (r?.ok) {
    toast(id ? 'Abordagem atualizada!' : 'Abordagem criada!', 'success');
    closeModal('modal-abord');
    carregarAbord();
  } else {
    toast(r?.message || 'Erro', 'error');
    if (r?.errors) setFormErrors(r.errors);
  }
});

if (Auth.user?.perfil === 'admin') {
  document.getElementById('btn-nova-abord-wrap').innerHTML =
    `<button class="btn btn-primary" onclick="
      document.getElementById('abord-id').value='';
      document.getElementById('form-abord').reset();
      document.getElementById('modal-abord-title').textContent='Nova Abordagem';
      openModal('modal-abord')
    ">+ Nova Abordagem</button>`;
}

carregarAbord();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
