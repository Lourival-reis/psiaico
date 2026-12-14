<?php
// api/atestados/verificar.php — PUBLIC, sem autenticação JWT
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/config.php';

$hash = trim($_GET['h'] ?? '');
$pdo  = db();

$atestado = null;
if ($hash && preg_match('/^[0-9a-f]{64}$/', $hash)) {
    $stmt = $pdo->prepare(
        'SELECT a.*, pac.nome_registro AS paciente_nome, pac.nome_social AS paciente_nome_social,
                ps.nome_exibicao AS psicologa_nome,
                cfg_nc.valor AS clinica_nome
         FROM atestados a
         JOIN pacientes pac ON pac.id = a.paciente_id
         JOIN psicologas ps  ON ps.id = a.psicologa_id
         LEFT JOIN configuracoes cfg_nc ON cfg_nc.clinica_id = a.clinica_id AND cfg_nc.chave = \'nome_clinica\'
         WHERE a.hash_verificacao = ?'
    );
    $stmt->execute([$hash]);
    $atestado = $stmt->fetch(PDO::FETCH_ASSOC);
}

$encontrado = $atestado !== false && $atestado !== null;

// Nome exibido do paciente
$paciente_nome = '';
if ($encontrado) {
    $paciente_nome = !empty($atestado['paciente_nome_social'])
        ? $atestado['paciente_nome_social']
        : $atestado['paciente_nome'];
}

// Formata data por extenso (pt-BR)
function dataExtenso(string $data): string {
    $meses = ['janeiro','fevereiro','março','abril','maio','junho',
              'julho','agosto','setembro','outubro','novembro','dezembro'];
    [$ano, $mes, $dia] = explode('-', $data);
    return (int)$dia . ' de ' . $meses[(int)$mes - 1] . ' de ' . $ano;
}

$data_fmt = $encontrado ? dataExtenso($atestado['data_atendimento']) : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verificação de Atestado — PsiAiCo</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: system-ui, -apple-system, sans-serif;
      background: #f3f4f6;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem 1rem;
    }
    .card {
      background: #fff;
      border-radius: 12px;
      box-shadow: 0 4px 24px rgba(0,0,0,.1);
      padding: 2.5rem 2rem;
      max-width: 480px;
      width: 100%;
      text-align: center;
    }
    .icon { font-size: 4rem; margin-bottom: 1rem; }
    .titulo {
      font-size: 1.4rem;
      font-weight: 700;
      margin-bottom: .75rem;
    }
    .titulo.ok    { color: #065f46; }
    .titulo.erro  { color: #991b1b; }
    .detalhe {
      font-size: .95rem;
      color: #374151;
      margin-bottom: .4rem;
    }
    .detalhe strong { color: #111827; }
    .hash {
      margin-top: 1.5rem;
      font-size: .78rem;
      color: #9ca3af;
      word-break: break-all;
    }
    .footer {
      margin-top: 2rem;
      font-size: .78rem;
      color: #9ca3af;
    }
  </style>
</head>
<body>
<div class="card">
<?php if ($encontrado): ?>
  <div class="icon">&#10003;</div>
  <h1 class="titulo ok">Documento Autêntico</h1>
  <p class="detalhe">Paciente: <strong><?= htmlspecialchars($paciente_nome) ?></strong></p>
  <p class="detalhe">Data: <strong><?= htmlspecialchars($data_fmt) ?></strong></p>
  <?php if (!empty($atestado['hora_inicio'])): ?>
  <p class="detalhe">Horário: <strong><?= htmlspecialchars(substr($atestado['hora_inicio'],0,5)) ?>
    <?= !empty($atestado['hora_fim']) ? ' às ' . htmlspecialchars(substr($atestado['hora_fim'],0,5)) : '' ?></strong></p>
  <?php endif; ?>
  <p class="detalhe">Profissional: <strong><?= htmlspecialchars($atestado['psicologa_nome']) ?></strong></p>
  <p class="detalhe">Clínica: <strong><?= htmlspecialchars($atestado['clinica_nome'] ?? '') ?></strong></p>
  <p class="hash">Código: <?= htmlspecialchars($hash) ?></p>
<?php else: ?>
  <div class="icon" style="color:#991b1b;">&#10007;</div>
  <h1 class="titulo erro">Documento não encontrado</h1>
  <p class="detalhe">O código de verificação informado não corresponde a nenhum atestado em nosso sistema.</p>
  <p class="detalhe" style="margin-top:.75rem;">Verifique se o código foi digitado corretamente ou entre em contato com a clínica.</p>
<?php endif; ?>
  <div class="footer">PsiAiCo &mdash; Sistema de Gestão de Clínicas Psicológicas</div>
</div>
</body>
</html>
