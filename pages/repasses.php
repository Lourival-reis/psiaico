<?php
$titulo        = 'Repasses';
$pagina_atual  = 'repasses';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Repasses aos Profissionais</h1>
</div>

<div class="card">
  <div class="card-header">
    <div class="card-filters">
      <select id="filtro-psicologa" class="form-control" onchange="carregar()" style="width:220px">
        <option value="">Todos os profissionais</option>
      </select>
      <input type="date" id="filtro-data-inicio" class="form-control" style="width:160px" onchange="carregar()">
      <input type="date" id="filtro-data-fim"    class="form-control" style="width:160px" onchange="carregar()">
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Profissional</th>
          <th>Sessões realizadas</th>
          <th>Total bruto</th>
          <th>% Repasse</th>
          <th>Valor repasse</th>
        </tr>
      </thead>
      <tbody id="tbody"></tbody>
    </table>
  </div>
</div>

<script>
let psicologas = [];

async function init() {
  const res = await get('/psicologas/index.php');
  psicologas = res?.data || [];
  const sel = document.getElementById('filtro-psicologa');
  psicologas.forEach(p => {
    sel.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
  });
  carregar();
}

async function carregar() {
  const psi_id = document.getElementById('filtro-psicologa').value;
  const di     = document.getElementById('filtro-data-inicio').value;
  const df     = document.getElementById('filtro-data-fim').value;

  const params = new URLSearchParams({ status: 'realizada' });
  if (psi_id) params.set('psicologa_id', psi_id);
  if (di)     params.set('data_inicio', di);
  if (df)     params.set('data_fim', df);

  const res  = await get('/sessoes/index.php?' + params.toString());
  const sess = res?.data || [];

  // Agrupar por psicóloga
  const mapa = {};
  sess.forEach(s => {
    const pid = s.psicologa_id;
    if (!mapa[pid]) {
      const psi = psicologas.find(p => p.id == pid);
      mapa[pid] = { nome: psi?.nome_exibicao || '—', percentual: parseFloat(psi?.percentual_repasse || 50), total: 0, count: 0 };
    }
    mapa[pid].total += parseFloat(s.valor_paciente || 0) + parseFloat(s.valor_convenio || 0);
    mapa[pid].count++;
  });

  const tbody = document.getElementById('tbody');
  const linhas = Object.values(mapa);
  if (!linhas.length) {
    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:32px">Nenhuma sessão realizada no período</td></tr>';
    return;
  }
  tbody.innerHTML = linhas.map(r => {
    const repasse = r.total * r.percentual / 100;
    return `
      <tr>
        <td><strong>${r.nome}</strong></td>
        <td>${r.count}</td>
        <td>${fmtMoeda(r.total)}</td>
        <td>${r.percentual.toFixed(0)}%</td>
        <td><strong>${fmtMoeda(repasse)}</strong></td>
      </tr>
    `;
  }).join('');
}

document.addEventListener('DOMContentLoaded', () => {
  const hoje = new Date();
  const ini  = new Date(hoje.getFullYear(), hoje.getMonth(), 1);
  document.getElementById('filtro-data-inicio').value = ini.toISOString().slice(0,10);
  document.getElementById('filtro-data-fim').value    = hoje.toISOString().slice(0,10);
  init();
});
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
