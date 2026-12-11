<?php
$titulo        = 'Usuários';
$pagina_atual  = 'usuarios';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Usuários do Sistema</h1>
  <button class="btn btn-primary" onclick="abrirModal()">
    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
    Novo Usuário
  </button>
</div>

<div class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Nome</th>
          <th>E-mail</th>
          <th>Perfil</th>
          <th>Profissional vinculado</th>
          <th>Status</th>
          <th>Criado em</th>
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
      <span class="modal-title" id="modal-titulo">Novo Usuário</span>
      <button class="btn btn-icon btn-outline" onclick="closeModal('modal')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="f-id">
      <div class="form-group">
        <label class="form-label">Nome *</label>
        <input type="text" id="f-nome" class="form-control" placeholder="Nome completo">
        <div class="form-error" id="error-nome"></div>
      </div>
      <div class="form-group">
        <label class="form-label">E-mail *</label>
        <input type="email" id="f-email" class="form-control" placeholder="email@exemplo.com">
        <div class="form-error" id="error-email"></div>
      </div>
      <div class="form-group">
        <label class="form-label">Perfil *</label>
        <select id="f-perfil" class="form-control" onchange="togglePsicologa()">
          <option value="admin">Admin</option>
          <option value="recepcao">Recepção</option>
          <option value="psicologa">Profissional</option>
          <option value="financeiro">Financeiro</option>
        </select>
      </div>
      <div class="form-group" id="grupo-psicologa" style="display:none">
        <label class="form-label">Profissional vinculado</label>
        <select id="f-psicologa" class="form-control">
          <option value="">Selecione…</option>
        </select>
        <div class="form-hint">Obrigatório para perfil Profissional.</div>
      </div>
      <div class="form-group" id="grupo-senha">
        <label class="form-label" id="label-senha">Senha *</label>
        <input type="password" id="f-senha" class="form-control" placeholder="Mínimo 8 caracteres">
        <div class="form-error" id="error-senha"></div>
      </div>
      <div class="form-group">
        <div class="form-check">
          <input type="checkbox" id="f-ativo" checked>
          <label class="form-label" for="f-ativo" style="margin:0">Usuário ativo</label>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal')">Cancelar</button>
      <button class="btn btn-primary" onclick="salvar()">Salvar</button>
    </div>
  </div>
</div>

<script>
let psicologas = [];

async function carregar() {
  const [resU, resP] = await Promise.all([
    get('/usuarios/index.php'),
    get('/psicologas/index.php'),
  ]);
  psicologas = resP?.data || [];

  const selPsi = document.getElementById('f-psicologa');
  psicologas.forEach(p => {
    selPsi.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
  });

  renderTabela(resU?.data || []);
}

const PERFIL_BADGE = {
  admin:      'badge-red',
  recepcao:   'badge-blue',
  psicologa:  'badge-green',
  financeiro: 'badge-orange',
};

function renderTabela(lista) {
  const tbody = document.getElementById('tbody');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:32px">Nenhum usuário</td></tr>';
    return;
  }
  tbody.innerHTML = lista.map(u => {
    const psi = psicologas.find(p => p.id == u.psicologa_id);
    return `
      <tr>
        <td><strong>${u.nome || '—'}</strong></td>
        <td>${u.email}</td>
        <td><span class="badge ${PERFIL_BADGE[u.perfil] || 'badge-gray'}">${u.perfil}</span></td>
        <td>${psi ? psi.nome_exibicao : '<span class="text-muted">—</span>'}</td>
        <td><span class="badge ${u.ativo ? 'badge-green' : 'badge-gray'}">${u.ativo ? 'Ativo' : 'Inativo'}</span></td>
        <td>${fmtData(u.criado_em)}</td>
        <td>
          <button class="btn btn-sm btn-outline" onclick="editar(${u.id})">Editar</button>
        </td>
      </tr>
    `;
  }).join('');
}

function togglePsicologa() {
  const perfil = document.getElementById('f-perfil').value;
  document.getElementById('grupo-psicologa').style.display =
    perfil === 'psicologa' ? 'block' : 'none';
}

function abrirModal(u = null) {
  document.getElementById('f-id').value     = u?.id || '';
  document.getElementById('f-nome').value   = u?.nome || '';
  document.getElementById('f-email').value  = u?.email || '';
  document.getElementById('f-perfil').value = u?.perfil || 'recepcao';
  document.getElementById('f-psicologa').value = u?.psicologa_id || '';
  document.getElementById('f-ativo').checked = u ? !!u.ativo : true;
  document.getElementById('f-senha').value  = '';
  document.getElementById('modal-titulo').textContent = u ? 'Editar Usuário' : 'Novo Usuário';
  document.getElementById('label-senha').textContent  = u ? 'Nova senha (deixe em branco para manter)' : 'Senha *';
  setFormErrors({});
  togglePsicologa();
  openModal('modal');
}

async function editar(id) {
  const res = await get(`/usuarios/item.php?id=${id}`);
  if (res?.ok) abrirModal(res.data);
}

async function salvar() {
  setFormErrors({});
  const id      = document.getElementById('f-id').value;
  const nome    = document.getElementById('f-nome').value.trim();
  const email   = document.getElementById('f-email').value.trim();
  const perfil  = document.getElementById('f-perfil').value;
  const psi_id  = document.getElementById('f-psicologa').value;
  const senha   = document.getElementById('f-senha').value;
  const ativo   = document.getElementById('f-ativo').checked;

  const erros = {};
  if (!nome)          erros.nome  = 'Obrigatório';
  if (!email)         erros.email = 'Obrigatório';
  if (!id && !senha)  erros.senha = 'Obrigatório para novo usuário';
  if (senha && senha.length < 8) erros.senha = 'Mínimo 8 caracteres';
  if (Object.keys(erros).length) { setFormErrors(erros); return; }

  const body = { nome, email, perfil, ativo, psicologa_id: psi_id || null };
  if (senha) body.nova_senha = senha;

  const res = id
    ? await put(`/usuarios/item.php?id=${id}`, body)
    : await post('/usuarios/index.php', { ...body, senha });

  if (res?.ok) {
    toast(id ? 'Usuário atualizado.' : 'Usuário criado.', 'success');
    closeModal('modal');
    carregar();
  } else {
    toast(res?.message || 'Erro ao salvar.', 'error');
    if (res?.errors) setFormErrors(res.errors);
  }
}

document.addEventListener('DOMContentLoaded', carregar);
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
