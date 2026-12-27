<?php
// components/menu.php — Sidebar com menu de navegação
// Requer: $usuario_perfil (string), $pagina_atual (string)

$perfil = $usuario_perfil ?? 'recepcao';
$atual  = $pagina_atual  ?? '';

$menus = [
    'recepcao' => [
        ['label' => 'Dashboard',    'href' => 'dashboard',    'icon' => 'home'],
        ['label' => 'Agenda',       'href' => 'agenda',       'icon' => 'calendar'],
        ['label' => 'Pacientes',    'href' => 'pacientes',    'icon' => 'users'],
        ['label' => 'Lista Espera', 'href' => 'lista-espera', 'icon' => 'clock'],
    ],
    'psicologa' => [
        ['label' => 'Dashboard',    'href' => 'dashboard',    'icon' => 'home'],
        ['label' => 'Minha Agenda', 'href' => 'agenda',       'icon' => 'calendar'],
        ['label' => 'Pacientes',    'href' => 'pacientes',    'icon' => 'users'],
        ['label' => 'Bloqueios',    'href' => 'bloqueios',    'icon' => 'slash'],
        ['label' => 'Minha Conta',  'href' => 'minha-conta',  'icon' => 'settings'],
    ],
    'financeiro' => [
        ['label' => 'Dashboard',    'href' => 'dashboard',    'icon' => 'home'],
        ['label' => 'Cobranças',    'href' => 'cobrancas',    'icon' => 'dollar-sign'],
        ['label' => 'Repasses',     'href' => 'repasses',     'icon' => 'trending-up'],
        ['label' => 'Documentos',   'href' => 'documentos',   'icon' => 'file-text'],
    ],
    'admin' => [
        ['label' => 'Dashboard',    'href' => 'dashboard',   'icon' => 'home'],
        ['label' => 'Agenda',       'href' => 'agenda',      'icon' => 'calendar'],
        ['label' => 'Pacientes',    'href' => 'pacientes',   'icon' => 'users'],
        ['label' => 'Lista Espera', 'href' => 'lista-espera','icon' => 'clock'],
        ['label' => 'Profissionais','href' => 'psicologas',  'icon' => 'user-check'],
        ['label' => 'Usuários',     'href' => 'usuarios',    'icon' => 'lock'],
        ['label' => 'CRM',          'href' => 'crm',         'icon' => 'message-square'],
        ['group' => true, 'label' => 'Tabelas Auxiliares', 'icon' => 'grid', 'children' => [
            ['label' => 'Salas',        'href' => 'salas',      'icon' => 'grid'],
            ['label' => 'Serviços (Modalidades)', 'href' => 'tipos', 'icon' => 'tag'],
            ['label' => 'Convênios',    'href' => 'convenios',  'icon' => 'shield'],
            ['label' => 'Abordagens',   'href' => 'abordagens', 'icon' => 'book-open'],
            ['label' => 'Feriados',     'href' => 'feriados',   'icon' => 'sun'],
        ]],
        ['group' => true, 'label' => 'Configurações', 'icon' => 'settings', 'children' => [
            ['label' => 'Clínica',   'href' => 'clinica',   'icon' => 'settings'],
            ['label' => 'Políticas', 'href' => 'politicas', 'icon' => 'file-text'],
            ['label' => 'WhatsApp',  'href' => 'whatsapp',  'icon' => 'message-circle'],
        ]],
    ],
];

// Recepção e admin veem o mesmo menu base
$itens = $menus[$perfil] ?? $menus['recepcao'];
if ($perfil === 'recepcao') {
    // Adiciona acesso a partes de admin se perfil for admin
}

// Iniciais do usuário para o avatar
$iniciais = '';
if (!empty($usuario_nome)) {
    $partes = explode(' ', trim($usuario_nome));
    $iniciais = strtoupper(substr($partes[0], 0, 1));
    if (count($partes) > 1) $iniciais .= strtoupper(substr(end($partes), 0, 1));
}

function icone_svg(string $nome): string {
    $icons = [
        'home'         => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'calendar'     => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'users'        => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'clock'        => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'dollar-sign'  => '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'trending-up'  => '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
        'file-text'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
        'user-check'   => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/>',
        'grid'         => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
        'tag'          => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
        'shield'       => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'book-open'    => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
        'lock'         => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'settings'     => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'slash'          => '<circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>',
        'message-circle' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'message-square' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><line x1="8" y1="10" x2="8" y2="10"/><line x1="12" y1="10" x2="12" y2="10"/><line x1="16" y1="10" x2="16" y2="10"/>',
        'log-out'        => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'clipboard'      => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>',
        'sun'            => '<circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>',
    ];
    $path = $icons[$nome] ?? '<circle cx="12" cy="12" r="2"/>';
    return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $path . '</svg>';
}
?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-logo">
    <img src="<?= APP_BASE ?>/assets/img/logo.png" alt="PsiAiCo"
         style="width:40px;height:40px;flex-shrink:0;">
    <div>
      <span>PsiAiCo</span>
      <small>Gestão de Clínica de Psicologia</small>
    </div>
  </div>

  <?php if (APP_ENV === 'development'): ?>
  <div style="
    background: repeating-linear-gradient(
      -45deg,
      #f59e0b,
      #f59e0b 6px,
      #d97706 6px,
      #d97706 12px
    );
    color:#1c1917;
    font-size:.7rem;
    font-weight:700;
    letter-spacing:.08em;
    text-align:center;
    padding:4px 0;
    text-transform:uppercase;
    user-select:none;
  ">⚙ Desenvolvimento</div>
  <?php endif; ?>

  <nav class="sidebar-nav">
    <?php foreach ($itens as $item): ?>

      <?php if (!empty($item['group'])): ?>
        <?php
          // Verifica se algum filho está ativo para abrir o grupo automaticamente
          $filho_ativo = false;
          foreach ($item['children'] as $filho) {
              if ($atual === $filho['href']) { $filho_ativo = true; break; }
          }
        ?>
        <div class="nav-group <?= $filho_ativo ? 'open' : '' ?>"
             onclick="this.classList.toggle('open')">
          <div class="nav-group-header <?= $filho_ativo ? 'has-active' : '' ?>">
            <?= icone_svg($item['icon']) ?>
            <?= htmlspecialchars($item['label']) ?>
            <svg class="nav-group-chevron" xmlns="http://www.w3.org/2000/svg"
                 viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="9 18 15 12 9 6"/>
            </svg>
          </div>
          <div class="nav-submenu">
            <?php foreach ($item['children'] as $filho): ?>
              <a href="<?= APP_BASE ?>/pages/<?= $filho['href'] ?>.php"
                 class="nav-item <?= $atual === $filho['href'] ? 'active' : '' ?>"
                 onclick="event.stopPropagation()">
                <?= icone_svg($filho['icon']) ?>
                <?= htmlspecialchars($filho['label']) ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

      <?php elseif (!empty($item['sep'])): ?>
        <div class="nav-section-label"><?= htmlspecialchars($item['label']) ?></div>

      <?php else: ?>
        <a href="<?= APP_BASE ?>/pages/<?= $item['href'] ?>.php"
           class="nav-item <?= $atual === $item['href'] ? 'active' : '' ?>">
          <?= icone_svg($item['icon']) ?>
          <?= htmlspecialchars($item['label']) ?>
        </a>
      <?php endif; ?>

    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-user-avatar"><?= htmlspecialchars($iniciais ?: 'U') ?></div>
      <div>
        <div style="font-weight:600;font-size:.82rem;color:#fff;" id="sidebar-user-nome"><?= htmlspecialchars($usuario_nome ?? 'Usuário') ?></div>
        <div style="font-size:.7rem;color:rgba(255,255,255,.5);"><?= htmlspecialchars(ucfirst($perfil)) ?></div>
      </div>
      <a href="<?= APP_BASE ?>/api/auth/logout.php"
         style="margin-left:auto;color:rgba(255,255,255,.5);"
         title="Sair"
         onclick="event.preventDefault();Auth.clear();location.href=window.APP_BASE+'/pages/login.php'">
        <?= icone_svg('log-out') ?>
      </a>
    </div>
  </div>
</aside>
