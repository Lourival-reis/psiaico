<?php
$titulo       = 'Dashboard';
$pagina_atual = 'dashboard';
include __DIR__ . '/../components/layout.php';
?>

<div id="dash-welcome" style="margin-bottom:1.5rem;">
  <h2 style="font-size:1.3rem;font-weight:600;color:var(--text-primary);">
    Bem-vinda, <span id="nome-usuario"></span>
  </h2>
  <p style="color:var(--text-muted);margin-top:.25rem;">
    <?= date('l, d \d\e F \d\e Y', strtotime('today')) ?>
  </p>
</div>

<div class="stats-grid" id="stats-grid">
  <div class="stat-card">
    <div class="stat-label">Sessões Hoje</div>
    <div class="stat-value" id="stat-sessoes-hoje">—</div>
    <div class="stat-sub">agendadas / confirmadas</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Pacientes Ativos</div>
    <div class="stat-value" id="stat-pacientes-ativos">—</div>
    <div class="stat-sub">cadastrados e ativos</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Aguardando Aprovação</div>
    <div class="stat-value" id="stat-pendente">—</div>
    <div class="stat-sub">pendente de aprovação</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Lista de Espera</div>
    <div class="stat-value" id="stat-espera">—</div>
    <div class="stat-sub">aguardando vaga</div>
  </div>
</div>

<div style="margin-top:2rem;" id="sessoes-hoje-list"></div>

<?php
$inline_js = <<<'JS'
(async function() {
  // Set user name
  const nome = Auth.user?.nome || Auth.user?.email || 'Usuário';
  document.getElementById('nome-usuario').textContent = nome;

  const hoje = new Date().toISOString().slice(0, 10);

  // Fetch sessions today
  const resSessoes = await get(`/sessoes/index.php?data_inicio=${hoje}&data_fim=${hoje}`);
  if (resSessoes?.ok) {
    const sessoes = resSessoes.data;
    const ativas = sessoes.filter(s =>
      !['cancelada_paciente','cancelada_clinica'].includes(s.status)
    );
    document.getElementById('stat-sessoes-hoje').textContent = ativas.length;

    // Show today's sessions
    if (ativas.length > 0) {
      let html = '<h3 style="font-size:1rem;font-weight:600;margin-bottom:.75rem;">Sessões de Hoje</h3>';
      html += '<div class="table-wrapper"><table class="table"><thead><tr>';
      html += '<th>Horário</th><th>Paciente</th><th>Profissional</th><th>Tipo</th><th>Status</th>';
      html += '</tr></thead><tbody>';
      ativas.forEach(s => {
        const hora = new Date(s.inicio).toLocaleTimeString('pt-BR', {hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'});
        html += `<tr>
          <td>${hora}</td>
          <td>${s.paciente_nome_exibicao || '—'}</td>
          <td>${s.psicologa_nome || '—'}</td>
          <td>${s.tipo_nome || '—'}</td>
          <td>${badgeStatus(s.status)}</td>
        </tr>`;
      });
      html += '</tbody></table></div>';
      document.getElementById('sessoes-hoje-list').innerHTML = html;
    }
  }

  // Fetch patients count
  const resPac = await get('/pacientes/index.php?ativo=1');
  if (resPac?.ok) {
    document.getElementById('stat-pacientes-ativos').textContent = resPac.data.length;
  }

  // Pending approval
  const resPend = await get('/sessoes/index.php?status=pendente_aprovacao');
  if (resPend?.ok) {
    document.getElementById('stat-pendente').textContent = resPend.data.length;
  }

  // Lista de espera
  const resEspera = await get('/lista-espera/index.php');
  if (resEspera?.ok) {
    document.getElementById('stat-espera').textContent = resEspera.data.length;
  }
})();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
