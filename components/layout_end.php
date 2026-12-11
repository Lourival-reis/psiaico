    </div><!-- /page-body -->
  </div><!-- /main -->
</div><!-- /app-wrapper -->

<div id="toast-container"></div>

<script src="<?= APP_BASE ?>/assets/js/app.js"></script>
<?php if (isset($extra_js)): ?>
  <script src="<?= $extra_js ?>"></script>
<?php endif; ?>
<?php if (isset($inline_js)): ?>
  <script><?= $inline_js ?></script>
<?php endif; ?>

<script>
if (window.innerWidth <= 768) {
  document.getElementById('btn-menu-mobile').style.display = 'flex';
}
if (!Auth.isLoggedIn()) {
  location.href = window.APP_BASE + '/pages/login.php';
}
(function() {
  const nome = Auth.user?.nome || Auth.user?.email || '';
  if (nome) {
    const el = document.getElementById('sidebar-user-nome');
    if (el) el.textContent = nome;
  }
})();
</script>
</body>
</html>
