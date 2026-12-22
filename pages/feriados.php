<?php
$titulo       = 'Feriados e Recessos';
$pagina_atual = 'feriados';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Feriados e Recessos</h1>
    <p class="page-sub">Feriados nacionais, recessos e períodos de férias da clínica</p>
  </div>
  <div style="display:flex;gap:.6rem;align-items:center;flex-wrap:wrap;" id="header-acoes"></div>
</div>

<!-- Filtros -->
<div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;margin-bottom:1rem;">
  <div style="display:flex;align-items:center;gap:.5rem;">
    <label style="font-size:.87rem;color:var(--text-muted);font-weight:500;">Ano:</label>
    <select id="sel-ano" class="form-control" style="width:auto;padding:.3rem .7rem;font-size:.88rem;">
      <?php for ($y = 2025; $y <= 2034; $y++): ?>
        <option value="<?= $y ?>" <?= $y == date('Y') ? 'selected' : '' ?>><?= $y ?></option>
      <?php endfor; ?>
    </select>
  </div>
  <div style="display:flex;align-items:center;gap:.5rem;">
    <label style="font-size:.87rem;color:var(--text-muted);font-weight:500;">Categoria:</label>
    <select id="sel-cat" class="form-control" style="width:auto;padding:.3rem .7rem;font-size:.88rem;">
      <option value="">Todas</option>
      <option value="feriado">Feriado</option>
      <option value="recesso">Recesso</option>
      <option value="ferias">Férias</option>
    </select>
  </div>
  <div id="stats-row" style="margin-left:auto;display:flex;gap:.5rem;flex-wrap:wrap;"></div>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th>Data</th>
          <th>Dia</th>
          <th>Nome</th>
          <th>Categoria</th>
          <th>Descrição</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody id="tbody-feriados">
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal criar/editar -->
<div class="modal-overlay" id="modal-feriado">
  <div class="modal" style="max-width:460px;">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-feriado-title">Novo Feriado</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-feriado')">✕</button>
    </div>
    <form id="form-feriado">
      <div class="modal-body">
        <input type="hidden" id="fer-id">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Data *</label>
            <input type="date" class="form-control" id="fer-data" required>
            <span class="form-error" id="error-fer-data"></span>
          </div>
          <div class="form-group">
            <label class="form-label">Categoria *</label>
            <select class="form-control" id="fer-categoria" required>
              <option value="feriado">Feriado</option>
              <option value="recesso">Recesso</option>
              <option value="ferias">Férias</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Nome *</label>
          <input type="text" class="form-control" id="fer-nome" placeholder="Ex.: Corpus Christi" required>
          <span class="form-error" id="error-fer-nome"></span>
        </div>
        <div class="form-group">
          <label class="form-label">Descrição</label>
          <input type="text" class="form-control" id="fer-descricao" placeholder="Observação opcional">
        </div>
        <div class="form-group" style="margin-top:.25rem;">
          <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.88rem;">
            <input type="checkbox" id="fer-ativo" checked>
            Ativo
          </label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-feriado')">Cancelar</button>
        <button type="submit" class="btn btn-primary">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
const DIAS_SEMANA = ['Domingo','Segunda','Terça','Quarta','Quinta','Sexta','Sábado'];
const CAT_BADGE = {
  feriado: '<span class="badge badge-red">Feriado</span>',
  recesso: '<span class="badge badge-orange">Recesso</span>',
  ferias:  '<span class="badge badge-blue">Férias</span>',
};
const CAT_LABEL = { feriado: 'Feriado', recesso: 'Recesso', ferias: 'Férias' };

let feriados_cache = [];

function anoAtual() { return parseInt(document.getElementById('sel-ano').value, 10); }
function catAtual()  { return document.getElementById('sel-cat').value; }

function diaSemana(dataStr) {
  // Parse sem problema de fuso: "YYYY-MM-DD" → day index
  const [y, m, d] = dataStr.split('-').map(Number);
  return DIAS_SEMANA[new Date(y, m - 1, d).getDay()];
}

function fmtData(dataStr) {
  const [y, m, d] = dataStr.split('-');
  return `${d}/${m}/${y}`;
}

function renderTabela(dados) {
  const tbody  = document.getElementById('tbody-feriados');
  const catFil = catAtual();
  const filtrados = catFil ? dados.filter(r => r.categoria === catFil) : dados;

  // Stats
  const totais = { feriado: 0, recesso: 0, ferias: 0 };
  dados.forEach(r => { if (totais[r.categoria] !== undefined) totais[r.categoria]++; });
  document.getElementById('stats-row').innerHTML = Object.entries(totais)
    .filter(([,v]) => v > 0)
    .map(([k, v]) => `${CAT_BADGE[k]} <span style="font-size:.8rem;color:var(--text-muted);">${v}</span>`)
    .join(' ');

  if (!filtrados.length) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">
      Nenhum registro para ${anoAtual()}${catFil ? ' — ' + CAT_LABEL[catFil] : ''}.
    </td></tr>`;
    return;
  }

  const isAdmin = Auth.user?.perfil === 'admin';
  tbody.innerHTML = filtrados.map(r => {
    const dia = diaSemana(r.data);
    const diaColor = (dia === 'Sábado' || dia === 'Domingo')
      ? 'style="color:var(--text-muted);"' : '';
    return `
    <tr ${!r.ativo ? 'style="opacity:.55;"' : ''}>
      <td><strong>${fmtData(r.data)}</strong></td>
      <td><span ${diaColor}>${dia}</span></td>
      <td>${escHtml(r.nome)}</td>
      <td>${CAT_BADGE[r.categoria] || r.categoria}</td>
      <td style="color:var(--text-muted);font-size:.85rem;">${escHtml(r.descricao || '')}</td>
      <td>${r.ativo
        ? '<span class="badge badge-green">Ativo</span>'
        : '<span class="badge badge-gray">Inativo</span>'}</td>
      <td style="white-space:nowrap;">
        ${isAdmin ? `
          <button class="btn btn-sm btn-outline" onclick="editarFeriado(${r.id})">Editar</button>
          <button class="btn btn-sm btn-ghost" onclick="excluirFeriado(${r.id}, '${escAttr(r.nome)}')">Excluir</button>
        ` : ''}
      </td>
    </tr>`;
  }).join('');
}

function escHtml(s) {
  return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
function escAttr(s) {
  return String(s || '').replace(/'/g,"\\'");
}

async function carregarFeriados() {
  document.getElementById('tbody-feriados').innerHTML =
    '<tr><td colspan="7" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>';
  const r = await get(`/feriados/index.php?ano=${anoAtual()}`);
  if (!r?.ok) { toast('Erro ao carregar feriados.', 'error'); return; }
  feriados_cache = r.data;
  renderTabela(feriados_cache);
}

// Filtro de categoria — só re-renderiza sem chamar a API
document.getElementById('sel-cat').addEventListener('change', () => renderTabela(feriados_cache));

// Troca de ano — recarrega da API
document.getElementById('sel-ano').addEventListener('change', carregarFeriados);

// ---- CRUD ----

function abrirNovoFeriado() {
  document.getElementById('fer-id').value           = '';
  document.getElementById('fer-data').value         = '';
  document.getElementById('fer-nome').value         = '';
  document.getElementById('fer-categoria').value    = 'feriado';
  document.getElementById('fer-descricao').value    = '';
  document.getElementById('fer-ativo').checked      = true;
  document.getElementById('error-fer-data').textContent = '';
  document.getElementById('error-fer-nome').textContent = '';
  document.getElementById('modal-feriado-title').textContent = 'Novo Feriado';
  openModal('modal-feriado');
}

function editarFeriado(id) {
  const r = feriados_cache.find(f => f.id === id);
  if (!r) return;
  document.getElementById('fer-id').value           = r.id;
  document.getElementById('fer-data').value         = r.data;
  document.getElementById('fer-nome').value         = r.nome;
  document.getElementById('fer-categoria').value    = r.categoria;
  document.getElementById('fer-descricao').value    = r.descricao || '';
  document.getElementById('fer-ativo').checked      = !!parseInt(r.ativo);
  document.getElementById('error-fer-data').textContent = '';
  document.getElementById('error-fer-nome').textContent = '';
  document.getElementById('modal-feriado-title').textContent = 'Editar Feriado';
  openModal('modal-feriado');
}

async function excluirFeriado(id, nome) {
  if (!confirmar(`Excluir "${nome}"?`)) return;
  const r = await del(`/feriados/item.php?id=${id}`);
  if (r?.ok) {
    toast('Excluído.', 'success');
    carregarFeriados();
  } else {
    toast(r?.message || 'Erro ao excluir.', 'error');
  }
}

async function importarPadrao() {
  if (!confirmar('Importar os feriados nacionais padrão? Datas já existentes não serão sobrescritas.')) return;
  const r = await post('/feriados/index.php?acao=seed', {});
  if (r?.ok) {
    const n = r.data?.inseridos ?? 0;
    toast(n > 0 ? `${n} data(s) importada(s).` : 'Nenhuma data nova (já importadas).', 'success');
    carregarFeriados();
  } else {
    toast(r?.message || 'Erro.', 'error');
  }
}

document.getElementById('form-feriado').addEventListener('submit', async (e) => {
  e.preventDefault();
  document.getElementById('error-fer-data').textContent = '';
  document.getElementById('error-fer-nome').textContent = '';

  const id   = document.getElementById('fer-id').value;
  const body = {
    data:       document.getElementById('fer-data').value,
    nome:       document.getElementById('fer-nome').value.trim(),
    categoria:  document.getElementById('fer-categoria').value,
    descricao:  document.getElementById('fer-descricao').value.trim() || null,
    ativo:      document.getElementById('fer-ativo').checked,
  };

  const r = id
    ? await put(`/feriados/item.php?id=${id}`, body)
    : await post('/feriados/index.php', body);

  if (r?.ok) {
    toast(id ? 'Feriado atualizado!' : 'Feriado criado!', 'success');
    closeModal('modal-feriado');
    carregarFeriados();
  } else {
    if (r?.errors?.data) document.getElementById('error-fer-data').textContent = r.errors.data;
    if (r?.errors?.nome) document.getElementById('error-fer-nome').textContent = r.errors.nome;
    toast(r?.message || 'Erro ao salvar.', 'error');
  }
});

// Botões de ação — só admin vê
if (Auth.user?.perfil === 'admin') {
  document.getElementById('header-acoes').innerHTML = `
    <button class="btn btn-outline" onclick="importarPadrao()" title="Recarrega os feriados nacionais padrão sem sobrescrever personalizações">
      Importar Padrão
    </button>
    <button class="btn btn-primary" onclick="abrirNovoFeriado()">+ Novo</button>
  `;
}

carregarFeriados();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
