<?php
$titulo        = 'Cobranças';
$pagina_atual  = 'cobrancas';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Cobranças</h1>
</div>

<div class="card">
  <div class="card-header">
    <div class="card-filters">
      <select id="filtro-status" class="form-control" onchange="carregar()" style="width:180px">
        <option value="">Todos os status</option>
        <option value="agendada">Agendada</option>
        <option value="confirmada">Confirmada</option>
        <option value="realizada">Realizada</option>
        <option value="falta">Falta</option>
        <option value="cancelada_paciente">Cancelada paciente</option>
        <option value="cancelada_clinica">Cancelada clínica</option>
      </select>
      <input type="date" id="filtro-data-inicio" class="form-control" style="width:160px" onchange="carregar()">
      <input type="date" id="filtro-data-fim"    class="form-control" style="width:160px" onchange="carregar()">
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Data</th>
          <th>Paciente</th>
          <th>Profissional</th>
          <th>Tipo</th>
          <th>Convênio</th>
          <th>Valor Paciente</th>
          <th>Valor Convênio</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
  <div id="totais" class="card-footer" style="display:none;padding:12px 20px;font-size:.85rem;color:var(--text-muted)"></div>
</div>

<script>
async function carregar() {
  const status = document.getElementById('filtro-status').value;
  const di     = document.getElementById('filtro-data-inicio').value;
  const df     = document.getElementById('filtro-data-fim').value;

  const params = new URLSearchParams();
  if (status) params.set('status', status);
  if (di)     params.set('data_inicio', di);
  if (df)     params.set('data_fim', df);

  const qs  = params.toString() ? '?' + params.toString() : '';
  const res = await get('/sessoes/index.php' + qs);
  renderTabela(res?.data || []);
}

function renderTabela(lista) {
  const tbody = document.getElementById('tbody');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:32px">Nenhuma sessão encontrada</td></tr>';
    document.getElementById('totais').style.display = 'none';
    return;
  }

  let totalPaciente = 0, totalConvenio = 0;

  tbody.innerHTML = lista.map(s => {
    totalPaciente += parseFloat(s.valor_paciente || 0);
    totalConvenio += parseFloat(s.valor_convenio || 0);
    return `
      <tr>
        <td>${fmtData(s.inicio)}</td>
        <td>${s.paciente_nome_exibicao || '—'}</td>
        <td>${s.psicologa_nome || '—'}</td>
        <td>${s.tipo_nome || '—'}</td>
        <td>${s.convenio_nome || '<span style="color:var(--text-muted)">Particular</span>'}</td>
        <td>${fmtMoeda(s.valor_paciente)}</td>
        <td>${fmtMoeda(s.valor_convenio)}</td>
        <td>${badgeStatus(s.status)}</td>
      </tr>
    `;
  }).join('');

  const totais = document.getElementById('totais');
  totais.style.display = 'block';
  totais.innerHTML = `Total paciente: <strong>${fmtMoeda(totalPaciente)}</strong> &nbsp;|&nbsp; Total convênio: <strong>${fmtMoeda(totalConvenio)}</strong> &nbsp;|&nbsp; <strong>${lista.length}</strong> sessões`;
}

document.addEventListener('DOMContentLoaded', () => {
  const hoje = new Date();
  const ini  = new Date(hoje.getFullYear(), hoje.getMonth(), 1);
  document.getElementById('filtro-data-inicio').value = ini.toISOString().slice(0,10);
  document.getElementById('filtro-data-fim').value    = hoje.toISOString().slice(0,10);
  carregar();
});
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
