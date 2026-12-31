<?php
// components/layout.php
require_once __DIR__ . '/../includes/config.php';

if (!isset($titulo))          $titulo          = 'PsiAiCo';
if (!isset($pagina_atual))    $pagina_atual    = '';
if (!isset($usuario_perfil))  $usuario_perfil  = 'admin';
if (!isset($usuario_nome))    $usuario_nome    = '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($titulo) ?> — PsiAiCo</title>
  <link rel="icon" href="<?= APP_BASE ?>/favicon.ico" sizes="48x48">
  <link rel="icon" type="image/png" sizes="32x32" href="<?= APP_BASE ?>/favicon-32x32.png">
  <link rel="icon" type="image/png" sizes="16x16" href="<?= APP_BASE ?>/favicon-16x16.png">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= APP_BASE ?>/apple-touch-icon.png">
  <link rel="manifest" href="<?= APP_BASE ?>/site.webmanifest">
  <meta name="theme-color" content="#4a7e7a">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>">
  <script>window.APP_BASE = '<?= APP_BASE ?>';</script>
</head>
<body>
<div class="app-wrapper">
  <?php include __DIR__ . '/menu.php'; ?>
  <div class="main">
    <header class="topbar">
      <button class="btn btn-icon btn-outline" onclick="toggleSidebar()" style="display:none" id="btn-menu-mobile">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
      <span class="topbar-title"><?= htmlspecialchars($titulo) ?></span>
      <div class="topbar-actions" id="topbar-actions">
        <div style="position:relative;display:inline-block;">
          <button class="btn btn-icon btn-ghost" id="btn-alertas" onclick="togglePainelAlertas()" title="Alertas internos" style="position:relative;">
            🔔
            <span id="alertas-badge" style="display:none;position:absolute;top:2px;right:2px;background:#dc2626;color:#fff;border-radius:999px;font-size:.6rem;font-weight:700;min-width:16px;height:16px;line-height:16px;text-align:center;padding:0 3px;"></span>
          </button>
          <div id="painel-alertas" style="display:none;position:absolute;right:0;top:calc(100% + 6px);width:340px;background:#fff;border:1px solid var(--border);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1rem;border-bottom:1px solid var(--border);">
              <strong style="font-size:.9rem;">Alertas</strong>
              <button class="btn btn-ghost btn-sm" onclick="marcarAlertasLidos()">Marcar todos lidos</button>
            </div>
            <div id="alertas-lista" style="max-height:360px;overflow-y:auto;padding:.5rem 0;">
              <div style="padding:1rem;text-align:center;color:var(--text-muted);font-size:.85rem;">Carregando…</div>
            </div>
          </div>
        </div>
      </div>
    </header>
    <div class="page-body">
