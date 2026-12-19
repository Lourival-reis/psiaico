<?php
$titulo       = 'Profissionais';
$pagina_atual = 'psicologas';
include __DIR__ . '/../components/layout.php';
?>

<style>
.modal-tabs {
  display: flex;
  gap: 0;
  border-bottom: 2px solid var(--border);
  margin-bottom: 1rem;
}
.tab-btn {
  background: none;
  border: none;
  border-bottom: 3px solid transparent;
  margin-bottom: -2px;
  padding: .5rem 1rem;
  cursor: pointer;
  font-size: .875rem;
  font-weight: 500;
  color: var(--text-muted);
  transition: color .15s, border-color .15s;
}
.tab-btn.active {
  color: var(--primary);
  border-bottom-color: var(--primary);
}
.tab-panel { display: none; }
.tab-panel.active { display: block; }
.tipo-row {
  display: flex;
  align-items: center;
  gap: .75rem;
  padding: .4rem 0;
  border-bottom: 1px solid var(--border);
}
.tipo-row:last-child { border-bottom: none; }
.tipo-row label { flex: 1; cursor: pointer; display: flex; align-items: center; gap: .5rem; }
.tipo-row input[type="number"] { width: 110px; }
.check-list-item {
  display: flex;
  align-items: center;
  gap: .5rem;
  padding: .35rem 0;
  border-bottom: 1px solid var(--border);
  cursor: pointer;
}
.check-list-item:last-child { border-bottom: none; }
</style>

<div class="page-header">
  <div>
    <h1 class="page-title">Profissionais</h1>
    <p class="page-sub">Gestão de profissionais da clínica</p>
  </div>
  <div id="btn-nova-psi-wrap"></div>
</div>

<div class="card" style="margin-bottom:1rem;">
  <div class="card-body" style="padding:.75rem 1rem;">
    <input type="search" id="search-psi" class="form-control" placeholder="Buscar por nome, CRP ou e-mail…" style="max-width:360px;">
  </div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table" id="tabela-psi">
      <thead>
        <tr>
          <th>Nome</th>
          <th>CRP</th>
          <th>WhatsApp</th>
          <th>Modalidade</th>
          <th>Repasse</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-psi">
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal add/edit com abas -->
<div class="modal-overlay" id="modal-psi">
  <div class="modal" style="max-width:620px;">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-psi-title">Novo Profissional</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-psi')">✕</button>
    </div>
    <form id="form-psi">
      <div class="modal-body">
        <input type="hidden" id="psi-id">

        <!-- Tabs -->
        <div class="modal-tabs" id="psi-tabs">
          <button type="button" class="tab-btn active" data-tab="dados" onclick="switchTab('dados')">Dados</button>
          <button type="button" class="tab-btn" data-tab="tipos" onclick="switchTab('tipos')">Tipos</button>
          <button type="button" class="tab-btn" data-tab="convenios" onclick="switchTab('convenios')">Convênios</button>
          <button type="button" class="tab-btn" data-tab="abordagens" onclick="switchTab('abordagens')">Abordagens</button>
          <button type="button" class="tab-btn" data-tab="publico" onclick="switchTab('publico')">Público</button>
          <button type="button" class="tab-btn" data-tab="horarios" onclick="switchTab('horarios')">Horários</button>
        </div>

        <!-- Tab: Dados básicos -->
        <div id="tab-dados" class="tab-panel active">
          <div class="form-group">
            <label class="form-label">Pronome de Tratamento</label>
            <input type="text" class="form-control" id="psi-pronome_tratamento"
                   placeholder="Ex: Dr., Dra., Psi., Me., Prof." maxlength="20"
                   style="max-width:220px;">
            <small class="form-hint" style="color:var(--text-muted);font-size:.8rem;">
              Como o agente deve chamar o profissional. Deixe em branco para usar só o nome.
            </small>
          </div>
          <div class="form-group">
            <label class="form-label">Nome de Exibição *</label>
            <input type="text" class="form-control" id="psi-nome_exibicao" required>
            <span class="form-error" id="error-nome_exibicao"></span>
          </div>
          <div class="form-group">
            <label class="form-label">Conselho nº *</label>
            <input type="text" class="form-control" id="psi-crp" placeholder="CRP 06/XXXXX ou CFP 00000" required>
            <span class="form-error" id="error-crp"></span>
          </div>
          <div class="form-group">
            <label class="form-label">WhatsApp</label>
            <input type="text" class="form-control" id="psi-telefone_whatsapp" placeholder="(11) 99999-9999">
          </div>
          <div class="form-group">
            <label class="form-label">E-mail</label>
            <input type="email" class="form-control" id="psi-email">
          </div>
          <div class="form-group">
            <label class="form-label">Gênero</label>
            <select class="form-control" id="psi-genero">
              <option value="">Prefiro não informar</option>
              <option value="feminino">Feminino</option>
              <option value="masculino">Masculino</option>
              <option value="nao_binario">Não-binário</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Especialidades (CFP Res. 23/2022)</label>
            <div id="especialidades-list" style="display:grid;grid-template-columns:1fr 1fr;gap:.25rem .75rem;margin-top:.25rem;">
              <?php
              $especialidades_cfp = [
                'Avaliação Psicológica',
                'Neuropsicologia',
                'Psicologia Clínica',
                'Psicologia do Esporte',
                'Psicologia Escolar e Educacional',
                'Psicologia Hospitalar',
                'Psicologia Jurídica',
                'Psicologia Organizacional e do Trabalho',
                'Psicologia Social',
                'Psicologia de Tráfego',
                'Psicologia em Saúde',
                'Psicomotricidade',
                'Psicopedagogia',
              ];
              foreach ($especialidades_cfp as $esp): ?>
              <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.875rem;padding:.2rem 0;">
                <input type="checkbox" class="esp-check" value="<?= htmlspecialchars($esp) ?>">
                <?= htmlspecialchars($esp) ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Repasse (%)</label>
            <input type="number" class="form-control" id="psi-percentual_repasse" min="0" max="100" step="0.01" value="50">
          </div>
          <div class="form-group" style="display:flex;gap:1.5rem;">
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
              <input type="checkbox" id="psi-atende_presencial" checked>
              Presencial
            </label>
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
              <input type="checkbox" id="psi-atende_online">
              Online
            </label>
          </div>
        </div>

        <!-- Tab: Tipos de atendimento -->
        <div id="tab-tipos" class="tab-panel">
          <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:.75rem;">
            Marque os tipos de atendimento desta psicóloga. Informe valor diferenciado se aplicável.
          </p>
          <div id="tipos-list">
            <p style="color:var(--text-muted);">Carregando tipos…</p>
          </div>
        </div>

        <!-- Tab: Convênios -->
        <div id="tab-convenios" class="tab-panel">
          <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:.75rem;">
            Marque os convênios aceitos por esta psicóloga.
          </p>
          <div id="convenios-list">
            <p style="color:var(--text-muted);">Carregando convênios…</p>
          </div>
        </div>

        <!-- Tab: Abordagens -->
        <div id="tab-abordagens" class="tab-panel">
          <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:.75rem;">
            Marque as abordagens terapêuticas utilizadas por esta psicóloga.
          </p>
          <div id="abordagens-list">
            <p style="color:var(--text-muted);">Carregando abordagens…</p>
          </div>
        </div>

        <!-- Tab: Público atendido -->
        <div id="tab-publico" class="tab-panel">
          <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:.75rem;">
            Marque os públicos atendidos por este profissional.
          </p>
          <div style="display:flex;flex-wrap:wrap;gap:1rem;margin-bottom:1.25rem;">
            <?php foreach ([
              'adulto'      => 'Adulto',
              'adolescente' => 'Adolescente',
              'infantil'    => 'Infantil',
              'casal'       => 'Casal',
              'familia'     => 'Família',
              'idoso'       => 'Idoso',
            ] as $val => $label): ?>
            <label style="display:flex;align-items:center;gap:.45rem;cursor:pointer;font-size:.9rem;">
              <input type="checkbox" class="pub-psi-check" value="<?= $val ?>">
              <?= $label ?>
            </label>
            <?php endforeach; ?>
          </div>
          <label class="form-label">Gêneros atendidos</label>
          <div style="display:flex;flex-wrap:wrap;gap:1rem;margin-top:.25rem;">
            <?php foreach ([
              'masculino'  => 'Masculino',
              'feminino'   => 'Feminino',
              'nao_binario'=> 'Não-binário',
              'todos'      => 'Todos',
            ] as $val => $label): ?>
            <label style="display:flex;align-items:center;gap:.45rem;cursor:pointer;font-size:.9rem;">
              <input type="checkbox" class="gen-atend-check" value="<?= $val ?>">
              <?= $label ?>
            </label>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Tab: Horários de disponibilidade -->
        <div id="tab-horarios" class="tab-panel">
          <p style="color:var(--text-muted);font-size:.85rem;margin-bottom:.75rem;">
            Cadastre os turnos de atendimento. Cada turno é um bloco de horário em que o profissional está disponível — adicione quantos turnos precisar por dia. A duração de cada sessão segue o tipo de atendimento.
          </p>
          <div id="horarios-list" style="margin-bottom:1rem;"></div>
          <div id="form-horario-add" style="display:none;border-top:1px solid var(--border);padding-top:.75rem;">
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:.5rem;margin-bottom:.5rem;">
              <div>
                <label class="form-label" style="font-size:.8rem;">Dia *</label>
                <select id="h-dia" class="form-control">
                  <option value="1">Segunda</option>
                  <option value="2">Terça</option>
                  <option value="3">Quarta</option>
                  <option value="4">Quinta</option>
                  <option value="5">Sexta</option>
                  <option value="6">Sábado</option>
                  <option value="0">Domingo</option>
                </select>
              </div>
              <div>
                <label class="form-label" style="font-size:.8rem;">Início *</label>
                <input type="time" id="h-inicio" class="form-control" value="08:00">
              </div>
              <div>
                <label class="form-label" style="font-size:.8rem;">Fim *</label>
                <input type="time" id="h-fim" class="form-control" value="18:00">
              </div>
            </div>
            <div style="display:flex;align-items:center;gap:.5rem;">
              <select id="h-modalidade" class="form-control" style="flex:1;">
                <option value="presencial">Presencial</option>
                <option value="online">Online</option>
                <option value="ambas">Ambas</option>
              </select>
              <button type="button" class="btn btn-primary btn-sm" onclick="adicionarHorario()">Adicionar</button>
            </div>
          </div>

          <!-- Google Calendar Sync -->
          <div id="google-sync-section" style="display:none;margin-top:1.25rem;padding-top:1rem;border-top:1px solid var(--border);">
            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.5rem;">
              <svg width="18" height="18" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M43.6 20.1H42V20H24v8h11.3C33.9 32.2 29.4 35 24 35c-6.1 0-11-4.9-11-11s4.9-11 11-11c2.8 0 5.3 1 7.2 2.7l5.7-5.7C33.6 7.1 29.1 5 24 5 13 5 4 14 4 25s9 20 20 20 20-9 20-20c0-1.3-.1-2.6-.4-3.9z" fill="#FFC107"/><path d="M6.3 15.5l6.6 4.8C14.6 16.6 19 14 24 14c2.8 0 5.3 1 7.2 2.7l5.7-5.7C33.6 7.1 29.1 5 24 5c-7.6 0-14.3 4.3-17.7 10.5z" fill="#FF3D00"/><path d="M24 45c5 0 9.5-1.9 12.9-5l-6-5.1A11.9 11.9 0 0 1 24 37c-5.3 0-9.8-3.6-11.3-8.5l-6.6 5C9.5 40.5 16.2 45 24 45z" fill="#4CAF50"/><path d="M43.6 20.1H42V20H24v8h11.3c-.7 2-2 3.7-3.7 5l6 5.1C37.3 35.9 44 31 44 25c0-1.3-.1-2.6-.4-3.9z" fill="#1976D2"/></svg>
              <strong style="font-size:.9rem;">Google Calendar</strong>
            </div>
            <div id="google-sync-status"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-danger" id="btn-excluir-psi" style="display:none;margin-right:auto;">Excluir</button>
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-psi')">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="btn-salvar-psi">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
let psiList       = [];
let todosTipos    = [];
let todosConvenios = [];
let todasAbordagens = [];

function switchTab(tab) {
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.getElementById('tab-' + tab).classList.add('active');
  document.querySelector(`.tab-btn[data-tab="${tab}"]`).classList.add('active');
  // Delete button only on Dados tab, and only in edit mode
  const btnEx = document.getElementById('btn-excluir-psi');
  if (btnEx) {
    const emEdicao = !!document.getElementById('psi-id').value;
    btnEx.style.display = (tab === 'dados' && emEdicao) ? 'inline-flex' : 'none';
  }
}

async function carregarListas() {
  const [rT, rC, rA] = await Promise.all([
    get('/tipos/index.php?ativo=1'),
    get('/convenios/index.php?ativo=1'),
    get('/abordagens/index.php?ativo=1'),
  ]);
  todosTipos      = rT?.data  || [];
  todosConvenios  = rC?.data  || [];
  todasAbordagens = rA?.data  || [];
}

async function carregarPsi() {
  const r = await get('/psicologas/index.php');
  if (!r?.ok) { toast('Erro ao carregar profissionais', 'error'); return; }
  psiList = r.data;
  renderPsi(psiList);
}

function renderPsi(lista) {
  const tbody = document.getElementById('tbody-psi');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Nenhum profissional encontrado.</td></tr>';
    return;
  }
  const isAdmin = Auth.user?.perfil === 'admin';
  tbody.innerHTML = lista.map(p => `
    <tr>
      <td><strong>${p.nome_exibicao}</strong></td>
      <td>${p.crp}</td>
      <td>${p.telefone_whatsapp || '—'}</td>
      <td>
        ${p.atende_presencial ? '<span class="badge badge-blue">Presencial</span>' : ''}
        ${p.atende_online     ? '<span class="badge badge-green">Online</span>'    : ''}
      </td>
      <td>${p.percentual_repasse}%</td>
      <td>${p.ativo ? '<span class="badge badge-green">Ativa</span>' : '<span class="badge badge-gray">Inativa</span>'}</td>
      <td style="white-space:nowrap;">
        ${isAdmin ? `
          <button class="btn btn-sm btn-outline" onclick="editarPsi(${p.id})">Editar</button>
          <button class="btn btn-sm ${p.ativo ? 'btn-ghost' : 'btn-primary'}" onclick="togglePsi(${p.id}, ${p.ativo})">
            ${p.ativo ? 'Inativar' : 'Ativar'}
          </button>
        ` : ''}
      </td>
    </tr>
  `).join('');
}

function renderTiposTab(tiposVinculados) {
  // tiposVinculados: [{tipo_id, valor_override}, ...]
  const vinculadosMap = {};
  (tiposVinculados || []).forEach(t => { vinculadosMap[t.tipo_id] = t.valor_override; });

  const container = document.getElementById('tipos-list');
  if (!todosTipos.length) {
    container.innerHTML = '<p style="color:var(--text-muted);">Nenhum tipo cadastrado.</p>';
    return;
  }
  container.innerHTML = todosTipos.map(t => {
    const checked = t.id in vinculadosMap ? 'checked' : '';
    const override = vinculadosMap[t.id] != null ? vinculadosMap[t.id] : '';
    const valorPadrao = parseFloat(t.valor_padrao || 0).toLocaleString('pt-BR', {style:'currency',currency:'BRL'});
    return `<div class="tipo-row">
      <label>
        <input type="checkbox" class="tipo-check" data-id="${t.id}" ${checked}>
        ${t.nome}
      </label>
      <input type="number" class="form-control tipo-override" data-id="${t.id}"
             placeholder="Valor padrão: ${valorPadrao}" value="${override}" min="0" step="0.01"
             style="display:${checked ? 'block' : 'none'}">
    </div>`;
  }).join('');

  // Toggle visibility of override input
  container.querySelectorAll('.tipo-check').forEach(cb => {
    cb.addEventListener('change', () => {
      const inp = container.querySelector(`.tipo-override[data-id="${cb.dataset.id}"]`);
      inp.style.display = cb.checked ? 'block' : 'none';
      if (!cb.checked) inp.value = '';
    });
  });
}

function renderConveniosTab(conveniosVinculados) {
  const ids = new Set((conveniosVinculados || []).map(c => parseInt(c.convenio_id ?? c)));
  const container = document.getElementById('convenios-list');
  if (!todosConvenios.length) {
    container.innerHTML = '<p style="color:var(--text-muted);">Nenhum convênio cadastrado.</p>';
    return;
  }
  container.innerHTML = todosConvenios.map(c => `
    <label class="check-list-item">
      <input type="checkbox" class="conv-check" data-id="${c.id}" ${ids.has(c.id) ? 'checked' : ''}>
      ${c.nome}
    </label>
  `).join('');
}

function renderAbordagensTab(abordagensVinculadas) {
  const ids = new Set((abordagensVinculadas || []).map(a => parseInt(a.abordagem_id ?? a)));
  const container = document.getElementById('abordagens-list');
  if (!todasAbordagens.length) {
    container.innerHTML = '<p style="color:var(--text-muted);">Nenhuma abordagem cadastrada.</p>';
    return;
  }
  container.innerHTML = todasAbordagens.map(a => `
    <label class="check-list-item">
      <input type="checkbox" class="abord-check" data-id="${a.id}" ${ids.has(a.id) ? 'checked' : ''}>
      ${a.nome}
    </label>
  `).join('');
}

async function editarPsi(id) {
  const r = await get(`/psicologas/item.php?id=${id}`);
  if (!r?.ok) { toast('Erro ao carregar dados', 'error'); return; }
  const p = r.data;
  document.getElementById('psi-id').value                  = p.id;
  document.getElementById('psi-pronome_tratamento').value   = p.pronome_tratamento || '';
  document.getElementById('psi-nome_exibicao').value        = p.nome_exibicao || '';
  document.getElementById('psi-crp').value                  = p.crp || '';
  document.getElementById('psi-telefone_whatsapp').value    = p.telefone_whatsapp || '';
  document.getElementById('psi-email').value                = p.email || '';
  document.getElementById('psi-percentual_repasse').value   = p.percentual_repasse || 50;
  document.getElementById('psi-atende_presencial').checked  = !!p.atende_presencial;
  document.getElementById('psi-atende_online').checked      = !!p.atende_online;
  document.getElementById('psi-genero').value               = p.genero || '';
  // Especialidades
  const espAtivas = Array.isArray(p.especialidades) ? p.especialidades : (p.especialidades ? JSON.parse(p.especialidades) : []);
  document.querySelectorAll('.esp-check').forEach(cb => {
    cb.checked = espAtivas.includes(cb.value);
  });
  // Públicos atendidos
  const pubAtivos = Array.isArray(p.publicos) ? p.publicos : (p.publicos ? JSON.parse(p.publicos) : []);
  document.querySelectorAll('.pub-psi-check').forEach(cb => {
    cb.checked = pubAtivos.includes(cb.value);
  });
  // Gêneros atendidos
  const genAtivos = Array.isArray(p.generos_atendidos) ? p.generos_atendidos : (p.generos_atendidos ? JSON.parse(p.generos_atendidos) : []);
  document.querySelectorAll('.gen-atend-check').forEach(cb => {
    cb.checked = genAtivos.includes(cb.value);
  });
  document.getElementById('modal-psi-title').textContent    = 'Editar Profissional';
  document.getElementById('btn-excluir-psi').style.display  = 'inline-flex';
  document.getElementById('form-horario-add').style.display = 'block';

  // Render tabs with existing data
  renderTiposTab(p.tipos || []);
  renderConveniosTab(p.convenios || []);
  renderAbordagensTab(p.abordagens || []);
  carregarHorarios(p.id);
  carregarGoogleSync(p.id);

  switchTab('dados');
  openModal('modal-psi');
}

async function excluirPsi() {
  const id   = document.getElementById('psi-id').value;
  const nome = document.getElementById('psi-nome_exibicao').value;
  const ok   = await confirmarExclusao(
    'Excluir Psicóloga',
    `<p>Você está prestes a excluir:</p>
     <p style="font-weight:600;font-size:1rem;margin:.5rem 0;">${nome}</p>
     <p style="color:var(--text-muted);font-size:.875rem;">
       Isso irá <strong>inativar</strong> o cadastro da psicóloga. As sessões já registradas
       serão preservadas, mas ela não aparecerá mais para novos agendamentos.
     </p>`
  );
  if (!ok) return;
  const r = await del(`/psicologas/item.php?id=${id}`);
  if (r?.ok) {
    toast('Profissional inativado.', 'success');
    closeModal('modal-psi');
    carregarPsi();
  } else {
    toast(r?.message || 'Erro ao excluir.', 'error');
  }
}

async function togglePsi(id, ativo) {
  const acao = ativo ? 'inativar' : 'ativar';
  if (!confirmar(`Deseja ${acao} esta psicóloga?`)) return;
  const r = await del(`/psicologas/item.php?id=${id}`);
  if (!r) return;
  if (r.ok) { toast(`Psicóloga ${acao}da com sucesso!`, 'success'); carregarPsi(); }
  else toast(r.message || 'Erro', 'error');
}

document.getElementById('form-psi').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id = document.getElementById('psi-id').value;

  // Collect tipos
  const tipos = [];
  document.querySelectorAll('.tipo-check:checked').forEach(cb => {
    const override = document.querySelector(`.tipo-override[data-id="${cb.dataset.id}"]`).value;
    tipos.push({
      tipo_id: parseInt(cb.dataset.id),
      valor_override: override !== '' ? parseFloat(override) : null,
    });
  });

  // Collect convenios
  const convenios = [...document.querySelectorAll('.conv-check:checked')]
    .map(cb => parseInt(cb.dataset.id));

  // Collect abordagens
  const abordagens = [...document.querySelectorAll('.abord-check:checked')]
    .map(cb => parseInt(cb.dataset.id));

  // Collect especialidades
  const especialidades = [...document.querySelectorAll('.esp-check:checked')]
    .map(cb => cb.value);

  // Collect públicos
  const publicos = [...document.querySelectorAll('.pub-psi-check:checked')]
    .map(cb => cb.value);

  // Collect gêneros atendidos
  const generos_atendidos = [...document.querySelectorAll('.gen-atend-check:checked')]
    .map(cb => cb.value);

  const body = {
    pronome_tratamento: document.getElementById('psi-pronome_tratamento').value.trim() || null,
    nome_exibicao:      document.getElementById('psi-nome_exibicao').value,
    crp:                document.getElementById('psi-crp').value,
    telefone_whatsapp:  document.getElementById('psi-telefone_whatsapp').value,
    email:              document.getElementById('psi-email').value,
    genero:             document.getElementById('psi-genero').value || null,
    percentual_repasse: parseFloat(document.getElementById('psi-percentual_repasse').value),
    atende_presencial:  document.getElementById('psi-atende_presencial').checked,
    atende_online:      document.getElementById('psi-atende_online').checked,
    tipos,
    convenios,
    abordagens,
    especialidades,
    publicos,
    generos_atendidos,
  };

  const r = id
    ? await put(`/psicologas/item.php?id=${id}`, body)
    : await post('/psicologas/index.php', body);
  if (!r) return;
  if (r.ok) {
    toast(id ? 'Profissional atualizado!' : 'Profissional criado!', 'success');
    closeModal('modal-psi');
    document.getElementById('psi-id').value = '';
    carregarPsi();
  } else {
    toast(r.message || 'Erro ao salvar', 'error');
    if (r.errors) setFormErrors(r.errors);
  }
});

document.getElementById('search-psi').addEventListener('input', (e) => {
  const q = e.target.value.toLowerCase();
  renderPsi(psiList.filter(p =>
    p.nome_exibicao.toLowerCase().includes(q) ||
    p.crp.toLowerCase().includes(q) ||
    (p.email || '').toLowerCase().includes(q)
  ));
});

// ---- Horários ----
const DIAS = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
let horariosCache = [];

async function carregarHorarios(psiId) {
  const r = await get(`/disponibilidades/index.php?psicologa_id=${psiId}`);
  horariosCache = r?.data || [];
  renderHorarios();
}

function renderHorarios() {
  const div = document.getElementById('horarios-list');
  if (!horariosCache.length) {
    div.innerHTML = '<p style="color:var(--text-muted);font-size:.85rem;">Nenhum horário cadastrado.</p>';
  } else {
    div.innerHTML = horariosCache.map(h => `
      <div style="display:flex;align-items:center;justify-content:space-between;padding:.35rem .5rem;border-bottom:1px solid var(--border);">
        <span style="font-size:.875rem;">
          <strong>${DIAS[h.dia_semana]}</strong>
          &nbsp;${h.hora_inicio.slice(0,5)}–${h.hora_fim.slice(0,5)}
          &nbsp;<span class="badge ${h.modalidade === 'presencial' ? 'badge-blue' : h.modalidade === 'online' ? 'badge-green' : 'badge-orange'}" style="font-size:.7rem;">${h.modalidade}</span>
        </span>
        <button type="button" class="btn btn-sm btn-danger" onclick="removerHorario(${h.id})">✕</button>
      </div>
    `).join('');
  }
}

async function adicionarHorario() {
  const psiId = document.getElementById('psi-id').value;
  if (!psiId) { toast('Salve o profissional primeiro.', 'error'); return; }
  const dia    = document.getElementById('h-dia').value;
  const inicio = document.getElementById('h-inicio').value;
  const fim    = document.getElementById('h-fim').value;
  const mod    = document.getElementById('h-modalidade').value;
  if (!inicio || !fim || inicio >= fim) { toast('Horário inválido.', 'error'); return; }

  // Verificar sobreposição com turnos já cadastrados no mesmo dia
  const sobrepostos = horariosCache.filter(h =>
    parseInt(h.dia_semana) === parseInt(dia) &&
    inicio < h.hora_fim.slice(0,5) &&
    fim    > h.hora_inicio.slice(0,5)
  );
  if (sobrepostos.length) {
    const DIAS = ['Dom','Seg','Ter','Qua','Qui','Sex','Sáb'];
    const ex = sobrepostos[0];
    toast(`Sobreposição com turno existente: ${DIAS[ex.dia_semana]} ${ex.hora_inicio.slice(0,5)}–${ex.hora_fim.slice(0,5)}`, 'error');
    return;
  }

  const r = await post('/disponibilidades/index.php', {
    psicologa_id: parseInt(psiId),
    dia_semana: parseInt(dia),
    hora_inicio: inicio,
    hora_fim: fim,
    modalidade: mod,
  });
  if (r?.ok) {
    horariosCache.push(r.data);
    renderHorarios();
    toast('Horário adicionado.', 'success');
  } else {
    toast(r?.message || 'Erro ao adicionar.', 'error');
  }
}

async function removerHorario(id) {
  const r = await del(`/disponibilidades/item.php?id=${id}`);
  if (r?.ok) {
    horariosCache = horariosCache.filter(h => h.id !== id);
    renderHorarios();
    toast('Horário removido.', 'success');
  } else {
    toast(r?.message || 'Erro ao remover.', 'error');
  }
}

// ---- Google Calendar Sync ----

async function carregarGoogleSync(psiId) {
  const section = document.getElementById('google-sync-section');
  section.style.display = 'block';
  const r = await get(`/psicologas/item.php?id=${psiId}`);
  if (!r?.ok) return;
  renderGoogleSync(r.data, psiId);
}

function renderGoogleSync(psi, psiId) {
  const div = document.getElementById('google-sync-status');
  const conectado = !!(psi.google_account_email);

  if (!conectado) {
    div.innerHTML = `
      <p style="color:var(--text-muted);font-size:.82rem;margin-bottom:.5rem;">
        Conecte a conta Google da profissional para sincronizar sessões e bloqueios automaticamente.
      </p>
      <button type="button" class="btn btn-sm btn-outline" onclick="conectarGooglePsi(${psiId})">
        Conectar Google Calendar
      </button>`;
    return;
  }

  div.innerHTML = `
    <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;">
      <span class="badge badge-green" style="font-size:.75rem;">Conectado</span>
      <span style="font-size:.82rem;color:var(--text-muted);">${psi.google_account_email}</span>
    </div>
    <label style="display:flex;align-items:center;gap:.5rem;margin-top:.5rem;cursor:pointer;font-size:.875rem;">
      <input type="checkbox" id="google-sync-toggle" ${psi.google_sync_enabled ? 'checked' : ''}
             onchange="toggleGoogleSync(${psiId}, this.checked)">
      Sincronização ativa
    </label>
    <div style="margin-top:.5rem;">
      <button type="button" class="btn btn-sm btn-ghost" style="color:var(--danger);font-size:.8rem;"
              onclick="desconectarGooglePsi(${psiId})">
        Desconectar
      </button>
    </div>`;
}

function conectarGooglePsi(psiId) {
  const token = Auth.token;
  if (!token) { toast('Sessão expirada. Faça login novamente.', 'error'); return; }
  window.location.href = `${window.APP_BASE}/api/google/psicologa_connect.php?t=${encodeURIComponent(token)}&psicologa_id=${psiId}`;
}

async function toggleGoogleSync(psiId, enabled) {
  const r = await fetch(`${window.APP_BASE}/api/google/psicologa_connect.php?psicologa_id=${psiId}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + Auth.token },
    body: JSON.stringify({ google_sync_enabled: enabled }),
  }).then(res => res.json()).catch(() => null);
  if (!r?.ok) toast('Erro ao alterar sincronização.', 'error');
  else toast(enabled ? 'Sincronização ativada.' : 'Sincronização pausada.', 'success');
}

async function desconectarGooglePsi(psiId) {
  if (!confirm('Desconectar o Google Calendar desta profissional?')) return;
  const r = await fetch(`${window.APP_BASE}/api/google/psicologa_connect.php?psicologa_id=${psiId}`, {
    method: 'DELETE',
    headers: { 'Authorization': 'Bearer ' + Auth.token },
  }).then(res => res.json()).catch(() => null);
  if (r?.ok) {
    toast('Google Calendar desconectado.', 'success');
    carregarGoogleSync(psiId);
  } else {
    toast('Erro ao desconectar.', 'error');
  }
}

// Exibe toast de sucesso/erro do callback OAuth
(function() {
  const params = new URLSearchParams(window.location.search);
  if (params.get('google_psi_success')) {
    toast('Google Calendar conectado com sucesso!', 'success');
    const psiId = params.get('psi_id');
    if (psiId) setTimeout(() => editarPsi(parseInt(psiId)), 400);
    history.replaceState({}, '', window.location.pathname);
  } else if (params.get('google_psi_error')) {
    toast('Erro ao conectar Google: ' + params.get('google_psi_error'), 'error');
    history.replaceState({}, '', window.location.pathname);
  }
})();

document.getElementById('btn-excluir-psi').addEventListener('click', excluirPsi);

function abrirModalNovoPsi() {
  document.getElementById('psi-id').value = '';
  document.getElementById('modal-psi-title').textContent = 'Novo Profissional';
  document.getElementById('btn-excluir-psi').style.display = 'none';
  document.getElementById('form-horario-add').style.display = 'none';
  document.getElementById('horarios-list').innerHTML =
    '<p style="color:var(--text-muted);font-size:.85rem;">Salve o profissional para gerenciar horários.</p>';
  document.getElementById('form-psi').reset();
  document.querySelectorAll('.esp-check').forEach(cb => cb.checked = false);
  document.querySelectorAll('.pub-psi-check').forEach(cb => cb.checked = false);
  document.querySelectorAll('.gen-atend-check').forEach(cb => cb.checked = false);
  renderTiposTab([]);
  renderConveniosTab([]);
  renderAbordagensTab([]);
  switchTab('dados');
  openModal('modal-psi');
}

// Admin button — opens modal in nova mode
if (Auth.user?.perfil === 'admin') {
  const btn = document.createElement('button');
  btn.className = 'btn btn-primary';
  btn.textContent = '+ Novo Profissional';
  btn.addEventListener('click', abrirModalNovoPsi);
  document.getElementById('btn-nova-psi-wrap').appendChild(btn);
}

(async () => {
  await carregarListas();
  await carregarPsi();
})();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
