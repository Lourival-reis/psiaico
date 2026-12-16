<?php require_once __DIR__ . '/../includes/config.php'; ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — PsiAiCo</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/app.css">
  <script>window.APP_BASE = '<?= APP_BASE ?>';</script>
</head>
<body>
<div class="login-page">
  <div class="login-card">
    <div class="login-logo">
      <img src="<?= APP_BASE ?>/assets/img/logo.jpeg" alt="PsiAiCo"
           style="width:88px;height:88px;border-radius:20px;object-fit:cover;object-position:50% 23%;margin-bottom:12px;box-shadow:0 4px 20px rgba(0,0,0,.12);">
      <h1>PsiAiCo</h1>
      <p>Gestão de Clínica de Psicologia</p>
    </div>

    <div id="alert-login" class="alert alert-danger hidden"></div>

    <form id="form-login" novalidate>
      <div class="form-group">
        <label class="form-label" for="email">E-mail</label>
        <input type="email" id="email" name="email" class="form-control"
               placeholder="seu@email.com" autocomplete="email" required
               <?= APP_DEBUG ? 'value="admin@psiaico.com.br"' : '' ?>>
        <div class="form-error" id="error-email"></div>
      </div>
      <div class="form-group">
        <label class="form-label" for="senha">Senha</label>
        <input type="password" id="senha" name="senha" class="form-control"
               placeholder="••••••••" autocomplete="current-password" required
               <?= APP_DEBUG ? 'value="Admin@123"' : '' ?>>
        <div class="form-error" id="error-senha"></div>
      </div>
      <button type="submit" class="btn btn-primary btn-lg w-100 mt-2" id="btn-login">
        Entrar
      </button>
    </form>
  </div>
</div>

<script src="<?= APP_BASE ?>/assets/js/app.js"></script>
<script>
if (Auth.isLoggedIn()) location.href = window.APP_BASE + '/pages/dashboard.php';

document.getElementById('form-login').addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn   = document.getElementById('btn-login');
  const alert = document.getElementById('alert-login');
  alert.classList.add('hidden');
  setFormErrors({});

  const email = document.getElementById('email').value.trim();
  const senha = document.getElementById('senha').value;

  if (!email) { setFormErrors({ email: 'Informe o e-mail' }); return; }
  if (!senha) { setFormErrors({ senha: 'Informe a senha'  }); return; }

  btn.disabled = true;
  btn.textContent = 'Entrando…';

  const res = await fetch(window.APP_BASE + '/api/auth/login.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, senha }),
  });
  const data = await res.json().catch(() => ({}));

  btn.disabled = false;
  btn.textContent = 'Entrar';

  if (data.ok) {
    Auth.set(data.data.token, data.data.usuario);
    location.href = window.APP_BASE + '/pages/dashboard.php';
  } else {
    alert.textContent = data.message || 'Erro ao autenticar.';
    alert.classList.remove('hidden');
  }
});
</script>
</body>
</html>
