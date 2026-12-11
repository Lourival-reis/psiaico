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
      <div style="display:flex;align-items:center;justify-content:center;gap:10px;margin-bottom:8px;">
        <div style="width:44px;height:44px;background:var(--primary);border-radius:10px;display:flex;align-items:center;justify-content:center;">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
          </svg>
        </div>
        <h1>PsiAiCo</h1>
      </div>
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
