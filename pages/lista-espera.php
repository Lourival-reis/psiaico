<?php
$titulo        = 'Lista de Espera';
$pagina_atual  = 'lista-espera';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Lista de Espera</h1>
  <button class="btn btn-primary" onclick="openModal('modal-add')">
    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
    Adicionar
  </button>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">Pacientes aguardando vaga</span>
    <div class="search-bar">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
      <input type="text" class="form-control" id="search" placeholder="Buscar paciente…" oninput="filtrar()">
    </div>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Paciente</th>
          <th>Tipo</th>
          <th>Profissional</th>
          <th>Preferências</th>
          <th>Aguardando desde</th>
          <th>Ações</th>
        </tr>
      </thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
</div>

<!-- Modal Adicionar -->
<div class="modal-overlay" id="modal-add">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">Adicionar à Lista de Espera</span>
      <button class="btn btn-icon btn-outline" onclick="closeModal('modal-add')">✕</button>
    </div>
    <div class="modal-body">
      <form id="form-add">
        <div class="form-group">
          <label class="form-label">Paciente *</label>
          <select id="f-paciente" class="form-control" required>
            <option value="">Selecione…</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Tipo de Atendimento *</label>
          <select id="f-tipo" class="form-control" required>
            <option value="">Selecione…</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Profissional preferido</label>
          <select id="f-psicologa" class="form-control">
            <option value="">Qualquer profissional</option>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Horário preferido (início)</label>
            <input type="time" id="f-hora-ini" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Horário preferido (fim)</label>
            <input type="time" id="f-hora-fim" class="form-control">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Modalidade</label>
          <select id="f-modalidade" class="form-control">
            <option value="">Qualquer</option>
            <option value="presencial">Presencial</option>
            <option value="online">Online</option>
          </select>
        </div>
      </form>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-add')">Cancelar</button>
      <button class="btn btn-primary" onclick="salvar()">Salvar</button>
    </div>
  </div>
</div>

<script>
let lista = [];

async function carregar() {
  const [resLE, resPac, resTipos, resPsi] = await Promise.all([
    get('/lista-espera/index.php'),
    get('/pacientes/index.php'),
    get('/tipos/index.php'),
    get('/psicologas/index.php'),
  ]);

  lista = resLE?.data || [];
  renderTabela(lista);

  // Preencher selects
  const selPac = document.getElementById('f-paciente');
  (resPac?.data || []).forEach(p => {
    selPac.innerHTML += `<option value="${p.id}">${p.nome_exibicao} — ${p.telefone_whatsapp}</option>`;
  });

  const selTipo = document.getElementById('f-tipo');
  (resTipos?.data || []).forEach(t => {
    selTipo.innerHTML += `<option value="${t.id}">${t.nome}</option>`;
  });

  const selPsi = document.getElementById('f-psicologa');
  (resPsi?.data || []).forEach(p => {
    selPsi.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
  });
}

function renderTabela(dados) {
  const tbody = document.getElementById('tbody');
  if (!dados.length) {
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-muted);padding:32px">Nenhum paciente na lista de espera</td></tr>';
    return;
  }
  tbody.innerHTML = dados.map(r => `
    <tr>
      <td><strong>${r.paciente_nome || '—'}</strong></td>
      <td>${r.tipo_nome || '—'}</td>
      <td>${r.psicologa_nome || '<span class="text-muted">Qualquer</span>'}</td>
      <td>${formatarPrefs(r.preferencias)}</td>
      <td>${fmtData(r.criado_em)}</td>
      <td>
        <button class="btn btn-sm btn-success" onclick="atender(${r.id})" title="Marcar como atendido">✓ Atendido</button>
        <button class="btn btn-sm btn-outline" onclick="remover(${r.id})" title="Remover">✕</button>
      </td>
    </tr>
  `).join('');
}

function formatarPrefs(prefs) {
  if (!prefs) return '—';
  if (typeof prefs === 'string') prefs = JSON.parse(prefs);
  const partes = [];
  if (prefs.modalidade)   partes.push(prefs.modalidade);
  if (prefs.hora_inicio)  partes.push(prefs.hora_inicio + '–' + (prefs.hora_fim || ''));
  return partes.join(', ') || '—';
}

function filtrar() {
  const q = document.getElementById('search').value.toLowerCase();
  renderTabela(lista.filter(r =>
    (r.paciente_nome || '').toLowerCase().includes(q) ||
    (r.tipo_nome || '').toLowerCase().includes(q)
  ));
}

async function salvar() {
  const paciente_id  = document.getElementById('f-paciente').value;
  const tipo_id      = document.getElementById('f-tipo').value;
  const psicologa_id = document.getElementById('f-psicologa').value;
  const hora_inicio  = document.getElementById('f-hora-ini').value;
  const hora_fim     = document.getElementById('f-hora-fim').value;
  const modalidade   = document.getElementById('f-modalidade').value;

  if (!paciente_id || !tipo_id) { toast('Preencha paciente e tipo.', 'error'); return; }

  const prefs = {};
  if (modalidade)  prefs.modalidade  = modalidade;
  if (hora_inicio) prefs.hora_inicio = hora_inicio;
  if (hora_fim)    prefs.hora_fim    = hora_fim;

  const res = await post('/lista-espera/index.php', {
    paciente_id, tipo_id,
    psicologa_id: psicologa_id || null,
    preferencias: Object.keys(prefs).length ? prefs : null,
  });

  if (res?.ok) {
    toast('Adicionado à lista de espera.', 'success');
    closeModal('modal-add');
    carregar();
  } else {
    toast(res?.message || 'Erro ao salvar.', 'error');
  }
}

async function atender(id) {
  if (!confirmar('Marcar como atendido e remover da lista?')) return;
  const res = await put(`/lista-espera/item.php?id=${id}`, { atendido: true });
  if (res?.ok) { toast('Marcado como atendido.', 'success'); carregar(); }
  else toast(res?.message || 'Erro.', 'error');
}

async function remover(id) {
  if (!confirmar('Remover da lista de espera?')) return;
  const res = await del(`/lista-espera/item.php?id=${id}`);
  if (res?.ok) { toast('Removido.', 'success'); carregar(); }
  else toast(res?.message || 'Erro.', 'error');
}

document.addEventListener('DOMContentLoaded', carregar);
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
