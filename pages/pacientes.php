<?php
$titulo       = 'Pacientes';
$pagina_atual = 'pacientes';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Pacientes</h1>
    <p class="page-sub">Cadastro e gestão de pacientes</p>
  </div>
  <button class="btn btn-primary" onclick="abrirModalNovo()">+ Novo Paciente</button>
</div>

<div class="card" style="margin-bottom:1rem;">
  <div class="card-body" style="padding:.75rem 1rem;display:flex;gap:.75rem;flex-wrap:wrap;">
    <input type="search" id="search-pac" class="form-control" placeholder="Buscar por nome ou telefone…" style="max-width:320px;">
    <select id="filter-psi" class="form-control" style="max-width:220px;">
      <option value="">Todos os profissionais</option>
    </select>
  </div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th>Nome</th>
          <th>Telefone</th>
          <th>E-mail</th>
          <th>Cidade/UF</th>
          <th>Profissional</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-pac">
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal add -->
<div class="modal-overlay" id="modal-pac">
  <div class="modal" style="max-width:580px;">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-pac-title">Novo Paciente</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-pac')">✕</button>
    </div>
    <form id="form-pac">
      <div class="modal-body">
        <input type="hidden" id="pac-id">
        <div class="form-group">
          <label class="form-label">Nome de Registro *</label>
          <input type="text" class="form-control" id="pac-nome_registro" required>
          <span class="form-error" id="error-nome_registro"></span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Nome Social</label>
            <input type="text" class="form-control" id="pac-nome_social">
          </div>
          <div class="form-group">
            <label class="form-label">Apelido</label>
            <input type="text" class="form-control" id="pac-apelido">
          </div>
        </div>
        <div style="display:grid;grid-template-columns:80px 1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">País</label>
            <input type="text" class="form-control" id="pac-cod_pais" value="55" maxlength="5" placeholder="55">
          </div>
          <div class="form-group">
            <label class="form-label">WhatsApp *</label>
            <input type="text" class="form-control" id="pac-telefone_whatsapp" required placeholder="DDD + número">
            <span class="form-error" id="error-telefone_whatsapp"></span>
          </div>
          <div class="form-group">
            <label class="form-label">E-mail</label>
            <input type="email" class="form-control" id="pac-email">
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Data de Nascimento</label>
            <input type="date" class="form-control" id="pac-data_nascimento">
          </div>
          <div class="form-group">
            <label class="form-label">Gênero</label>
            <select class="form-control" id="pac-genero">
              <option value="">— Não informado —</option>
              <option value="feminino">Feminino</option>
              <option value="masculino">Masculino</option>
              <option value="nao_binario">Não-binário</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">CPF</label>
            <input type="text" class="form-control" id="pac-cpf" placeholder="000.000.000-00">
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr auto;gap:1rem;align-items:end;">
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Cidade</label>
            <input type="text" class="form-control" id="pac-cidade" placeholder="Ex.: São Paulo">
          </div>
          <div class="form-group" style="margin-bottom:0;min-width:90px;">
            <label class="form-label">UF</label>
            <select class="form-control" id="pac-uf">
              <option value="">—</option>
              <?php foreach (['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'] as $uf): ?>
              <option value="<?= $uf ?>"><?= $uf ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem;">
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Profissional Responsável</label>
            <select class="form-control" id="pac-psicologa_id">
              <option value="">— Sem vínculo —</option>
            </select>
          </div>
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">Convênio padrão</label>
            <select class="form-control" id="pac-convenio_id">
              <option value="">— Particular / sem convênio —</option>
            </select>
          </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Responsável (nome)</label>
            <input type="text" class="form-control" id="pac-responsavel_nome">
          </div>
          <div class="form-group">
            <label class="form-label">Responsável (telefone)</label>
            <input type="text" class="form-control" id="pac-responsavel_telefone">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-danger" id="btn-excluir-pac" style="display:none;margin-right:auto;">Excluir</button>
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-pac')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
let pacList     = [];
let psiMap      = {};
let convMap     = {};
let searchTimer = null;
let cfgClinica  = { fone_cod_pais_padrao: '55', fone_ddd_padrao: '' };

async function carregarCfgClinica() {
  const r = await get('/configuracoes/index.php');
  if (!r?.ok) return;
  r.data.forEach(({ chave, valor }) => {
    if (chave in cfgClinica) cfgClinica[chave] = valor;
  });
}

async function carregarPsicolagas() {
  const r = await get('/psicologas/index.php?ativo=1');
  if (!r?.ok) return;
  const sel1 = document.getElementById('pac-psicologa_id');
  const sel2 = document.getElementById('filter-psi');
  r.data.forEach(p => {
    psiMap[p.id] = p.nome_exibicao;
    sel1.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
    sel2.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
  });
}

async function carregarConvenios() {
  const r = await get('/convenios/index.php?ativo=1');
  if (!r?.ok) return;
  const sel = document.getElementById('pac-convenio_id');
  r.data.forEach(c => {
    convMap[c.id] = c.nome;
    sel.innerHTML += `<option value="${c.id}">${c.nome}</option>`;
  });
}

async function carregarPac(q = '', psiId = '') {
  let url = '/pacientes/index.php?ativo=1';
  if (q)     url += `&q=${encodeURIComponent(q)}`;
  if (psiId) url += `&psicologa_id=${psiId}`;
  const r = await get(url);
  if (!r?.ok) { toast('Erro ao carregar pacientes', 'error'); return; }
  pacList = r.data;
  renderPac(pacList);
}

function renderPac(lista) {
  const tbody = document.getElementById('tbody-pac');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Nenhum paciente encontrado.</td></tr>';
    return;
  }
  tbody.innerHTML = lista.map(p => {
    const cidadeUf = [p.cidade, p.uf].filter(Boolean).join('/') || '—';
    return `
    <tr style="cursor:pointer;" onclick="verPaciente(${p.id})">
      <td>
        <strong>${p.nome_exibicao}</strong>${p.nome_tratamento !== p.nome_exibicao ? `<br><small style="color:var(--text-muted)">${p.nome_tratamento}</small>` : ''}
        <br><small style="color:var(--text-muted);font-size:.72rem;">#${p.id}</small>
      </td>
      <td>${p.telefone_whatsapp || '—'}</td>
      <td>${p.email || '—'}</td>
      <td>${cidadeUf}</td>
      <td>${psiMap[p.psicologa_id] || '—'}</td>
      <td>${p.ativo ? '<span class="badge badge-green">Ativo</span>' : '<span class="badge badge-gray">Inativo</span>'}</td>
      <td style="white-space:nowrap;">
        <button class="btn btn-sm btn-outline" onclick="event.stopPropagation();editarPac(${p.id})">Editar</button>
        <a href="${window.APP_BASE||''}/pages/prontuario.php?paciente_id=${p.id}&nome=${encodeURIComponent(p.nome_exibicao)}&psicologa_id=${p.psicologa_id||0}"
           class="btn btn-sm btn-ghost" onclick="event.stopPropagation();" style="margin-left:.25rem;">Prontuário</a>
        <a href="${window.APP_BASE||''}/pages/anamnese.php?paciente_id=${p.id}&nome=${encodeURIComponent(p.nome_exibicao)}&psicologa_id=${p.psicologa_id||0}"
           class="btn btn-sm btn-ghost" onclick="event.stopPropagation();" style="margin-left:.25rem;">Anamnese</a>
      </td>
    </tr>
  `}).join('');
}

async function verPaciente(id) {
  // For now, opens edit modal; a detail view can be implemented in a future fase
  editarPac(id);
}

async function editarPac(id) {
  const r = await get(`/pacientes/item.php?id=${id}`);
  if (!r?.ok) { toast('Erro ao carregar', 'error'); return; }
  const p = r.data;
  document.getElementById('pac-id').value                = p.id;
  document.getElementById('pac-nome_registro').value     = p.nome_registro || '';
  document.getElementById('pac-nome_social').value       = p.nome_social || '';
  document.getElementById('pac-apelido').value           = p.nome_tratamento && p.nome_tratamento !== p.nome_exibicao.split(' ')[0] ? p.nome_tratamento : '';
  document.getElementById('pac-cod_pais').value          = p.cod_pais || '55';
  document.getElementById('pac-telefone_whatsapp').value = p.telefone_whatsapp || '';
  document.getElementById('pac-email').value             = p.email || '';
  document.getElementById('pac-data_nascimento').value   = p.data_nascimento || '';
  document.getElementById('pac-genero').value            = p.genero || '';
  document.getElementById('pac-cpf').value               = p.cpf || '';
  document.getElementById('pac-cidade').value            = p.cidade || '';
  document.getElementById('pac-uf').value                = p.uf || '';
  document.getElementById('pac-psicologa_id').value      = p.psicologa_id || '';
  document.getElementById('pac-convenio_id').value       = p.convenio_id  || '';
  document.getElementById('pac-responsavel_nome').value  = p.responsavel_nome || '';
  document.getElementById('pac-responsavel_telefone').value = p.responsavel_telefone || '';
  document.getElementById('modal-pac-title').textContent       = 'Editar Paciente';
  document.getElementById('btn-excluir-pac').style.display      = 'inline-flex';

  // Show/hide nome_registro based on perfil
  const perfil = Auth.user?.perfil;
  const grpReg = document.getElementById('pac-nome_registro').closest('.form-group');
  if (!['admin','financeiro'].includes(perfil)) {
    grpReg.style.display = 'none';
  } else {
    grpReg.style.display = '';
  }

  openModal('modal-pac');
}

function abrirModalNovo() {
  document.getElementById('pac-id').value = '';
  document.getElementById('form-pac').reset();
  document.getElementById('modal-pac-title').textContent  = 'Novo Paciente';
  document.getElementById('btn-excluir-pac').style.display = 'none';
  document.getElementById('pac-nome_registro').closest('.form-group').style.display = '';
  // Pré-preenche com defaults da clínica
  document.getElementById('pac-cod_pais').value = cfgClinica.fone_cod_pais_padrao || '55';
  openModal('modal-pac');
}

async function excluirPac() {
  const id   = document.getElementById('pac-id').value;
  const nome = document.getElementById('pac-nome_registro').value
            || document.getElementById('pac-nome_social').value
            || 'este paciente';
  const ok = await confirmarExclusao(
    'Inativar Paciente',
    `<p>Você está prestes a inativar:</p>
     <p style="font-weight:600;font-size:1rem;margin:.5rem 0;">${nome}</p>
     <p style="color:var(--text-muted);font-size:.875rem;">
       O paciente será <strong>inativado</strong> e não aparecerá mais nas listas de agendamento.
       O histórico de sessões e os dados cadastrais serão <strong>preservados</strong>.
     </p>`
  );
  if (!ok) return;
  const r = await del(`/pacientes/item.php?id=${id}`);
  if (r?.ok) {
    toast('Paciente inativado.', 'success');
    closeModal('modal-pac');
    carregarPac(
      document.getElementById('search-pac').value,
      document.getElementById('filter-psi').value
    );
  } else {
    toast(r?.message || 'Erro ao inativar.', 'error');
  }
}

document.getElementById('form-pac').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id   = document.getElementById('pac-id').value;
  const body = {
    nome_registro:       document.getElementById('pac-nome_registro').value,
    nome_social:         document.getElementById('pac-nome_social').value || null,
    apelido:             document.getElementById('pac-apelido').value || null,
    cod_pais:            document.getElementById('pac-cod_pais').value || '55',
    telefone_whatsapp:   document.getElementById('pac-telefone_whatsapp').value,
    email:               document.getElementById('pac-email').value || null,
    data_nascimento:     document.getElementById('pac-data_nascimento').value || null,
    genero:              document.getElementById('pac-genero').value || null,
    cpf:                 document.getElementById('pac-cpf').value || null,
    cidade:              document.getElementById('pac-cidade').value || null,
    uf:                  document.getElementById('pac-uf').value || null,
    psicologa_id:        document.getElementById('pac-psicologa_id').value || null,
    convenio_id:         document.getElementById('pac-convenio_id').value  || null,
    responsavel_nome:    document.getElementById('pac-responsavel_nome').value || null,
    responsavel_telefone:document.getElementById('pac-responsavel_telefone').value || null,
  };
  const r = id
    ? await put(`/pacientes/item.php?id=${id}`, body)
    : await post('/pacientes/index.php', body);
  if (r?.ok) {
    toast(id ? 'Paciente atualizado!' : 'Paciente criado!', 'success');
    closeModal('modal-pac');
    carregarPac(
      document.getElementById('search-pac').value,
      document.getElementById('filter-psi').value
    );
  } else {
    toast(r?.message || 'Erro', 'error');
    if (r?.errors) setFormErrors(r.errors);
  }
});

document.getElementById('search-pac').addEventListener('input', (e) => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    carregarPac(e.target.value, document.getElementById('filter-psi').value);
  }, 300);
});

document.getElementById('filter-psi').addEventListener('change', (e) => {
  carregarPac(document.getElementById('search-pac').value, e.target.value);
});

document.getElementById('btn-excluir-pac').addEventListener('click', excluirPac);

(async () => {
  await Promise.all([carregarPsicolagas(), carregarConvenios(), carregarCfgClinica()]);
  carregarPac();
})();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
