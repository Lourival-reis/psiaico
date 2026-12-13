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
      <div class="topbar-actions" id="topbar-actions"></div>
    </header>
    <div class="page-body">
