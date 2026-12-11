<?php
$titulo        = 'Documentos';
$pagina_atual  = 'documentos';
$usuario_perfil = 'financeiro';
$usuario_nome   = '';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Documentos</h1>
</div>

<div class="card" style="padding:48px;text-align:center;color:var(--text-muted)">
  <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="opacity:.4;margin-bottom:16px">
    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
    <polyline points="14 2 14 8 20 8"/>
    <line x1="16" y1="13" x2="8" y2="13"/>
    <line x1="16" y1="17" x2="8" y2="17"/>
    <polyline points="10 9 9 9 8 9"/>
  </svg>
  <div style="font-size:1.1rem;font-weight:600;margin-bottom:8px">Módulo em desenvolvimento</div>
  <div style="font-size:.9rem">Geração de recibos, declarações e relatórios financeiros estará disponível em breve.</div>
</div>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
