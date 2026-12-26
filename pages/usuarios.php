<?php
$titulo       = 'Usuários';
$pagina_atual = 'usuarios';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Usuários do Sistema</h1>
    <p class="page-sub">Controle de acesso e perfis</p>
  </div>
  <div id="btn-novo-wrap"></div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th>Nome</th>
          <th>E-mail</th>
          <th>Perfil</th>
          <th>Profissional vinculado</th>
          <th>Status</th>
          <th>Criado em</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-usuarios">
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal -->
<div class="modal-overlay" id="modal-usuario">
  <div class="modal">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-usuario-title">Novo Usuário</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-usuario')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="u-id">
      <div class="form-group">
        <label class="form-label">Nome *</label>
        <input type="text" id="u-nome" class="form-control" placeholder="Nome completo">
        <div class="form-error" id="error-nome"></div>
      </div>
      <div class="form-group">
        <label class="form-label">E-mail *</label>
        <input type="email" id="u-email" class="form-control" placeholder="email@exemplo.com">
        <div class="form-error" id="error-email"></div>
      </div>
      <div class="form-group">
        <label class="form-label">Perfil *</label>
        <select id="u-perfil" class="form-control" onchange="togglePsicologaField()">
          <option value="admin">Admin</option>
          <option value="recepcao">Recepção</option>
          <option value="psicologa">Profissional</option>
          <option value="financeiro">Financeiro</option>
        </select>
      </div>
      <div class="form-group" id="grupo-psicologa" style="display:none">
        <label class="form-label">Profissional vinculado</label>
        <select id="u-psicologa" class="form-control">
          <option value="">Selecione…</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label" id="label-senha">Senha *</label>
        <input type="password" id="u-senha" class="form-control" placeholder="Mínimo 8 caracteres">
        <div class="form-error" id="error-senha"></div>
      </div>
      <div class="form-group">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
          <input type="checkbox" id="u-ativo" checked>
          Usuário ativo
        </label>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" onclick="closeModal('modal-usuario')">Cancelar</button>
      <button type="button" class="btn btn-primary" onclick="salvarUsuario()">Salvar</button>
    </div>
  </div>
</div>

<?php
$inline_js = <<<'JS'
let _psicologas = [];

async function carregarUsuarios() {
  // Carrega psicólogos em paralelo, mas não bloqueia a tabela se falhar
  get('/psicologas/index.php').then(res => {
    _psicologas = res?.data || [];
    const sel = document.getElementById('u-psicologa');
    if (sel) {
      sel.innerHTML = '<option value="">Selecione…</option>';
      _psicologas.forEach(p => {
        sel.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
      });
    }
  }).catch(() => {});

  const r = await get('/usuarios/index.php');
  const tbody = document.getElementById('tbody-usuarios');
  if (!r?.ok) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;color:var(--danger);">
      Erro ao carregar usuários: ${r?.message || 'Falha na requisição'}
    </td></tr>`;
    return;
  }
  renderUsuarios(r.data || []);
}

const PERFIL_BADGE = {
  admin:      'badge-red',
  recepcao:   'badge-blue',
  psicologa:  'badge-green',
  financeiro: 'badge-orange',
  superadmin: 'badge-red',
};

function renderUsuarios(lista) {
  const tbody = document.getElementById('tbody-usuarios');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:2rem">Nenhum usuário cadastrado.</td></tr>';
    return;
  }
  tbody.innerHTML = lista.map(u => {
    const psi = _psicologas.find(p => p.id == u.psicologa_id);
    return `<tr>
      <td><strong>${u.nome || '—'}</strong></td>
      <td>${u.email}</td>
      <td><span class="badge ${PERFIL_BADGE[u.perfil] || 'badge-gray'}">${u.perfil}</span></td>
      <td>${psi ? psi.nome_exibicao : '<span style="color:var(--text-muted)">—</span>'}</td>
      <td><span class="badge ${u.ativo ? 'badge-green' : 'badge-gray'}">${u.ativo ? 'Ativo' : 'Inativo'}</span></td>
      <td>${fmtData(u.criado_em)}</td>
      <td>
        <button class="btn btn-sm btn-outline" onclick="editarUsuario(${u.id})">Editar</button>
      </td>
    </tr>`;
  }).join('');
}

function togglePsicologaField() {
  const perfil = document.getElementById('u-perfil').value;
  document.getElementById('grupo-psicologa').style.display =
    perfil === 'psicologa' ? 'block' : 'none';
}

function abrirModalUsuario(u = null) {
  document.getElementById('u-id').value      = u?.id    || '';
  document.getElementById('u-nome').value    = u?.nome  || '';
  document.getElementById('u-email').value   = u?.email || '';
  document.getElementById('u-perfil').value  = u?.perfil || 'recepcao';
  document.getElementById('u-psicologa').value = u?.psicologa_id || '';
  document.getElementById('u-ativo').checked = u ? !!u.ativo : true;
  document.getElementById('u-senha').value   = '';
  document.getElementById('modal-usuario-title').textContent = u ? 'Editar Usuário' : 'Novo Usuário';
  document.getElementById('label-senha').textContent         = u ? 'Nova senha (deixe em branco para manter)' : 'Senha *';
  setFormErrors({});
  togglePsicologaField();
  openModal('modal-usuario');
}

async function editarUsuario(id) {
  const r = await get(`/usuarios/item.php?id=${id}`);
  if (r?.ok) abrirModalUsuario(r.data);
  else toast(r?.message || 'Erro ao carregar usuário.', 'error');
}

async function salvarUsuario() {
  setFormErrors({});
  const id    = document.getElementById('u-id').value;
  const nome  = document.getElementById('u-nome').value.trim();
  const email = document.getElementById('u-email').value.trim();
  const perfil= document.getElementById('u-perfil').value;
  const psi_id= document.getElementById('u-psicologa').value;
  const senha = document.getElementById('u-senha').value;
  const ativo = document.getElementById('u-ativo').checked;

  const erros = {};
  if (!nome)         erros.nome  = 'Obrigatório';
  if (!email)        erros.email = 'Obrigatório';
  if (!id && !senha) erros.senha = 'Obrigatório para novo usuário';
  if (senha && senha.length < 8) erros.senha = 'Mínimo 8 caracteres';
  if (Object.keys(erros).length) { setFormErrors(erros); return; }

  const body = { nome, email, perfil, ativo, psicologa_id: psi_id || null };
  if (senha) body.nova_senha = senha;
  if (!id)   body.senha = senha;

  const r = id
    ? await put(`/usuarios/item.php?id=${id}`, body)
    : await post('/usuarios/index.php', body);

  if (r?.ok) {
    toast(id ? 'Usuário atualizado.' : 'Usuário criado.', 'success');
    closeModal('modal-usuario');
    carregarUsuarios();
  } else {
    toast(r?.message || 'Erro ao salvar.', 'error');
    if (r?.errors) setFormErrors(r.errors);
  }
}

if (Auth.user?.perfil === 'admin' || Auth.user?.perfil === 'superadmin') {
  document.getElementById('btn-novo-wrap').innerHTML =
    `<button class="btn btn-primary" onclick="abrirModalUsuario()">+ Novo Usuário</button>`;
}

carregarUsuarios();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
