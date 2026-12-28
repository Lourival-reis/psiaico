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
          <th style="width:40px;"></th>
          <th>Nome</th>
          <th>Telefone</th>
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
        <!-- Foto do paciente -->
        <div class="form-group" style="display:flex;align-items:center;gap:1rem;margin-bottom:1rem;">
          <div id="pac-foto-wrap" style="width:64px;height:64px;border-radius:50%;overflow:hidden;background:var(--surface-hover);border:2px solid var(--border);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <span id="pac-foto-iniciais" style="font-size:1.3rem;font-weight:600;color:var(--text-secondary);"></span>
            <img id="pac-foto-img" src="" alt="Foto" style="display:none;width:100%;height:100%;object-fit:cover;">
          </div>
          <div style="display:flex;flex-direction:column;gap:.35rem;">
            <label class="btn btn-sm btn-outline" style="cursor:pointer;width:fit-content;">
              Trocar foto
              <input type="file" id="input-foto-pac" accept="image/jpeg,image/png,image/webp" style="display:none;">
            </label>
            <button type="button" class="btn btn-sm btn-ghost" id="btn-remover-foto" style="display:none;" onclick="removerFotoPac()">Remover foto</button>
          </div>
        </div>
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
        <div style="display:grid;grid-template-columns:1fr auto 1fr;gap:1rem;align-items:end;">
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
          <div class="form-group" style="margin-bottom:0;">
            <label class="form-label">País</label>
            <input type="text" class="form-control" id="pac-pais" placeholder="Brasil" value="Brasil">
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

<!-- Modal Gerar Declaração -->
<div class="modal-overlay" id="modal-atestado">
  <div class="modal" style="max-width:440px;">
    <div class="modal-header">
      <h2 class="modal-title">Gerar Declaração</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-atestado')">✕</button>
    </div>
    <form id="form-atestado">
      <div class="modal-body">
        <input type="hidden" id="at-pac-id">
        <input type="hidden" id="at-sessao-id">
        <div class="form-group">
          <label class="form-label">Tipo</label>
          <select class="form-control" id="at-tipo">
            <option value="comparecimento">Declaração de Comparecimento</option>
            <option value="encaminhamento">Declaração de Encaminhamento</option>
            <option value="outro">Declaração (outro)</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Finalidade</label>
          <input type="text" class="form-control" id="at-finalidade"
                 list="at-finalidade-list"
                 placeholder="Ex.: comprovação trabalhista, escolar…">
          <datalist id="at-finalidade-list">
            <option value="comprovação trabalhista">
            <option value="comprovação escolar">
            <option value="comprovação perante plano de saúde">
            <option value="os fins que se fizerem necessários">
          </datalist>
          <div class="form-hint">Será inserida no texto: "para fins de <em>finalidade</em>".</div>
        </div>
        <div class="form-group">
          <label class="form-label">Data de Atendimento *</label>
          <input type="date" class="form-control" id="at-data" required>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Hora início</label>
            <input type="time" class="form-control" id="at-hora-ini">
          </div>
          <div class="form-group">
            <label class="form-label">Hora fim</label>
            <input type="time" class="form-control" id="at-hora-fim">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-atestado')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Gerar Declaração</button>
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

function fmtTel(v) {
  if (!v) return '—';
  const d = v.replace(/\D/g, '');
  // Remove DDI 55 se vier com código do país
  const n = d.length > 11 && d.startsWith('55') ? d.slice(2) : d;
  if (n.length === 11) return `(${n.slice(0,2)}) ${n.slice(2,7)}-${n.slice(7)}`;
  if (n.length === 10) return `(${n.slice(0,2)}) ${n.slice(2,6)}-${n.slice(6)}`;
  return v;
}

function _avatarHtml(p) {
  const base = window.APP_BASE || '';
  if (p.foto_path) {
    return `<img src="${base}/${p.foto_path}" alt="" style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:1px solid var(--border);">`;
  }
  const iniciais = (p.nome_exibicao || '?').split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase();
  return `<div style="width:32px;height:32px;border-radius:50%;background:var(--primary-light,#e0e7ff);display:inline-flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:600;color:var(--primary,#4f46e5);">${iniciais}</div>`;
}

function renderPac(lista) {
  const tbody = document.getElementById('tbody-pac');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Nenhum paciente encontrado.</td></tr>';
    return;
  }
  tbody.innerHTML = lista.map(p => {
    const isBrasil  = !p.pais || p.pais.trim().toLowerCase() === 'brasil';
    const cidadeUf  = isBrasil
      ? [p.cidade, p.uf].filter(Boolean).join('/') || '—'
      : [p.cidade, p.pais].filter(Boolean).join('/') || '—';
    return `
    <tr style="cursor:pointer;" onclick="verPaciente(${p.id})">
      <td style="text-align:center;padding:.4rem .5rem;">${_avatarHtml(p)}</td>
      <td>
        <strong>${p.nome_exibicao}</strong>${p.nome_tratamento !== p.nome_exibicao ? `<br><small style="color:var(--text-muted)">${p.nome_tratamento}</small>` : ''}
        <br><small style="color:var(--text-muted);font-size:.72rem;">#${p.id}</small>
      </td>
      <td>${fmtTel(p.telefone_whatsapp)}</td>
      <td>${cidadeUf}</td>
      <td>${psiMap[p.psicologa_id] || '—'}</td>
      <td>${p.ativo ? '<span class="badge badge-green">Ativo</span>' : '<span class="badge badge-gray">Inativo</span>'}</td>
      <td>
        <div class="td-actions">
          <button class="btn-action" data-hint="Editar" onclick="event.stopPropagation();editarPac(${p.id})">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </button>
          <a class="btn-action" data-hint="Prontuário"
             href="${window.APP_BASE||''}/pages/prontuario.php?paciente_id=${p.id}&nome=${encodeURIComponent(p.nome_exibicao)}&psicologa_id=${p.psicologa_id||0}"
             onclick="event.stopPropagation();">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
          </a>
          <a class="btn-action" data-hint="Anamnese"
             href="${window.APP_BASE||''}/pages/anamnese.php?paciente_id=${p.id}&nome=${encodeURIComponent(p.nome_exibicao)}&psicologa_id=${p.psicologa_id||0}"
             onclick="event.stopPropagation();">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/></svg>
          </a>
          <button class="btn-action" data-hint="Declaração" onclick="event.stopPropagation();abrirAtestado(${p.id})">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89L17 22l-5-3-5 3 1.523-9.11"/></svg>
          </button>
        </div>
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
  // Separa DDI do número: telefone_whatsapp pode vir em E.164 (ex: 5531999999999)
  const _codPais   = String(p.cod_pais || '55').replace(/\D/g, '');
  const _foneRaw   = String(p.telefone_whatsapp || '').replace(/\D/g, '');
  const _foneSemDdi = _foneRaw.startsWith(_codPais) && _foneRaw.length > 11
      ? _foneRaw.slice(_codPais.length)
      : _foneRaw;
  document.getElementById('pac-cod_pais').value          = _codPais;
  document.getElementById('pac-telefone_whatsapp').value = _foneSemDdi;
  document.getElementById('pac-email').value             = p.email || '';
  document.getElementById('pac-data_nascimento').value   = p.data_nascimento || '';
  document.getElementById('pac-genero').value            = p.genero || '';
  document.getElementById('pac-cpf').value               = p.cpf || '';
  document.getElementById('pac-cidade').value            = p.cidade || '';
  document.getElementById('pac-uf').value                = p.uf || '';
  document.getElementById('pac-pais').value              = p.pais  || 'Brasil';
  document.getElementById('pac-psicologa_id').value      = p.psicologa_id || '';
  document.getElementById('pac-convenio_id').value       = p.convenio_id  || '';
  document.getElementById('pac-responsavel_nome').value  = p.responsavel_nome || '';
  document.getElementById('pac-responsavel_telefone').value = p.responsavel_telefone || '';
  document.getElementById('modal-pac-title').textContent       = 'Editar Paciente';
  document.getElementById('btn-excluir-pac').style.display      = 'inline-flex';

  // Foto
  _atualizarFotoModal(p);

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

// ── Foto do paciente ──────────────────────────────────────────────────────────
function _atualizarFotoModal(p) {
  const base    = window.APP_BASE || '';
  const img     = document.getElementById('pac-foto-img');
  const inicias = document.getElementById('pac-foto-iniciais');
  const btnRem  = document.getElementById('btn-remover-foto');
  if (p.foto_path) {
    img.src = base + '/' + p.foto_path;
    img.style.display = '';
    inicias.style.display = 'none';
    btnRem.style.display = '';
  } else {
    img.style.display = 'none';
    img.src = '';
    const ini = (p.nome_exibicao || '?').split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase();
    inicias.textContent = ini;
    inicias.style.display = '';
    btnRem.style.display = 'none';
  }
}

document.getElementById('input-foto-pac').addEventListener('change', async (e) => {
  const id   = document.getElementById('pac-id').value;
  const file = e.target.files[0];
  if (!id || !file) return;
  const fd = new FormData();
  fd.append('foto', file);
  const res = await fetch((window.APP_BASE || '') + `/api/pacientes/foto.php?paciente_id=${id}`, {
    method: 'POST',
    headers: { 'Authorization': 'Bearer ' + (Auth.token || '') },
    body: fd,
  });
  const data = await res.json().catch(() => ({}));
  e.target.value = '';
  if (data?.ok) {
    const img = document.getElementById('pac-foto-img');
    img.src = data.data.foto_url;
    img.style.display = '';
    document.getElementById('pac-foto-iniciais').style.display = 'none';
    document.getElementById('btn-remover-foto').style.display = '';
    toast('Foto atualizada.', 'success');
    carregarPac(
      document.getElementById('search-pac').value,
      document.getElementById('filter-psi').value
    );
  } else {
    toast(data?.message || 'Erro ao enviar foto.', 'error');
  }
});

async function removerFotoPac() {
  const id = document.getElementById('pac-id').value;
  if (!id) return;
  const res = await fetch((window.APP_BASE || '') + `/api/pacientes/foto.php?paciente_id=${id}`, {
    method: 'DELETE',
    headers: { 'Authorization': 'Bearer ' + (Auth.token || '') },
  });
  const data = await res.json().catch(() => ({}));
  if (data?.ok) {
    document.getElementById('pac-foto-img').style.display = 'none';
    document.getElementById('pac-foto-img').src = '';
    document.getElementById('btn-remover-foto').style.display = 'none';
    document.getElementById('pac-foto-iniciais').style.display = '';
    toast('Foto removida.', 'success');
    carregarPac(
      document.getElementById('search-pac').value,
      document.getElementById('filter-psi').value
    );
  } else {
    toast(data?.message || 'Erro ao remover foto.', 'error');
  }
}

// ── Declaração ────────────────────────────────────────────────────────────────
function abrirAtestado(pacId) {
  document.getElementById('at-pac-id').value     = pacId;
  document.getElementById('at-sessao-id').value  = '';
  document.getElementById('at-tipo').value       = 'comparecimento';
  document.getElementById('at-finalidade').value = '';
  // Data padrão = hoje
  const hoje = new Date().toISOString().slice(0, 10);
  document.getElementById('at-data').value       = hoje;
  document.getElementById('at-hora-ini').value   = '';
  document.getElementById('at-hora-fim').value   = '';
  openModal('modal-atestado');
}

document.getElementById('form-atestado').addEventListener('submit', async (e) => {
  e.preventDefault();
  const body = {
    paciente_id:      parseInt(document.getElementById('at-pac-id').value),
    tipo:             document.getElementById('at-tipo').value,
    finalidade:       document.getElementById('at-finalidade').value.trim() || null,
    data_atendimento: document.getElementById('at-data').value,
    hora_inicio:      document.getElementById('at-hora-ini').value || null,
    hora_fim:         document.getElementById('at-hora-fim').value || null,
  };
  const sessaoId = document.getElementById('at-sessao-id').value;
  if (sessaoId) body.sessao_id = parseInt(sessaoId);

  const r = await post('/atestados/index.php', body);
  if (r?.ok) {
    closeModal('modal-atestado');
    window.location.href = (window.APP_BASE || '') + '/pages/atestado.php?id=' + r.data.id;
  } else {
    toast(r?.message || 'Erro ao gerar atestado.', 'error');
  }
});

function abrirModalNovo() {
  document.getElementById('pac-id').value = '';
  document.getElementById('form-pac').reset();
  document.getElementById('modal-pac-title').textContent  = 'Novo Paciente';
  document.getElementById('btn-excluir-pac').style.display = 'none';
  document.getElementById('pac-nome_registro').closest('.form-group').style.display = '';
  // Limpa foto
  document.getElementById('pac-foto-img').style.display = 'none';
  document.getElementById('pac-foto-img').src = '';
  document.getElementById('pac-foto-iniciais').textContent = '?';
  document.getElementById('pac-foto-iniciais').style.display = '';
  document.getElementById('btn-remover-foto').style.display = 'none';
  // Pré-preenche com defaults da clínica
  document.getElementById('pac-cod_pais').value = cfgClinica.fone_cod_pais_padrao || '55';
  document.getElementById('pac-pais').value     = 'Brasil';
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
    pais:                document.getElementById('pac-pais').value || 'Brasil',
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
