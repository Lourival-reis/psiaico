<?php
$titulo        = 'Políticas';
$pagina_atual  = 'politicas';
$usuario_perfil = 'admin';
$usuario_nome   = '';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Políticas Configuráveis</h1>
  <button class="btn btn-primary" id="btn-salvar" onclick="salvar()">Salvar alterações</button>
</div>

<div class="card">
  <div class="card-header">
    <span class="card-title">Configurações gerais da clínica</span>
  </div>

  <div id="alert-ok" class="alert alert-success hidden">Configurações salvas com sucesso.</div>

  <form id="form-politicas">
    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Antecedência mínima para cancelamento (horas)</label>
        <input type="number" id="antecedencia_minima_cancelamento_h" class="form-control" min="0" max="168" placeholder="24">
        <div class="form-hint">Cancelamentos após este prazo podem ser cobrados.</div>
      </div>
      <div class="form-group">
        <label class="form-label">Antecedência do lembrete (horas)</label>
        <input type="number" id="antecedencia_lembrete_h" class="form-control" min="1" max="168" placeholder="24">
        <div class="form-hint">Com quantas horas de antecedência enviar o lembrete de sessão.</div>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Horizonte de materialização de séries (semanas)</label>
        <input type="number" id="horizonte_materializacao_semanas" class="form-control" min="1" max="52" placeholder="8">
        <div class="form-hint">Quantas semanas à frente gerar sessões recorrentes.</div>
      </div>
      <div class="form-group">
        <label class="form-label">Passo de sugestão de horários (minutos)</label>
        <input type="number" id="passo_slots_min" class="form-control" min="5" max="60" step="5" placeholder="10">
        <div class="form-hint">Intervalo entre opções de horário sugeridas (ex.: 10 min).</div>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Horário de atendimento humano</label>
      <input type="text" id="horario_atendimento_humano" class="form-control" placeholder="08:00-18:00">
      <div class="form-hint">Formato HH:MM-HH:MM. Fora deste horário, transferências ficam em fila.</div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <div class="form-check mt-3">
          <input type="checkbox" id="cobrar_falta">
          <label class="form-label" for="cobrar_falta" style="margin:0">Cobrar sessão em caso de falta</label>
        </div>
      </div>
      <div class="form-group">
        <div class="form-check mt-3">
          <input type="checkbox" id="cobrar_cancelamento_tardio">
          <label class="form-label" for="cobrar_cancelamento_tardio" style="margin:0">Cobrar cancelamento fora do prazo</label>
        </div>
      </div>
    </div>
  </form>
</div>

<script>
const CAMPOS_BOOL = ['cobrar_falta', 'cobrar_cancelamento_tardio'];
const CAMPOS_TEXT = [
  'antecedencia_minima_cancelamento_h',
  'antecedencia_lembrete_h',
  'horizonte_materializacao_semanas',
  'passo_slots_min',
  'horario_atendimento_humano',
];

async function carregar() {
  const res = await get('/configuracoes/index.php');
  if (!res?.ok) return;
  const cfg = res.data; // array de {chave, valor}
  cfg.forEach(({ chave, valor }) => {
    const el = document.getElementById(chave);
    if (!el) return;
    if (CAMPOS_BOOL.includes(chave)) {
      el.checked = valor === 'true';
    } else {
      el.value = valor;
    }
  });
}

async function salvar() {
  const btn = document.getElementById('btn-salvar');
  btn.disabled = true;

  const dados = {};
  CAMPOS_TEXT.forEach(c => {
    const el = document.getElementById(c);
    if (el) dados[c] = el.value.trim();
  });
  CAMPOS_BOOL.forEach(c => {
    const el = document.getElementById(c);
    if (el) dados[c] = el.checked ? 'true' : 'false';
  });

  const res = await post('/configuracoes/index.php', dados);
  btn.disabled = false;

  if (res?.ok) {
    const alerta = document.getElementById('alert-ok');
    alerta.classList.remove('hidden');
    setTimeout(() => alerta.classList.add('hidden'), 3000);
    toast('Configurações salvas.', 'success');
  } else {
    toast(res?.message || 'Erro ao salvar.', 'error');
  }
}

document.addEventListener('DOMContentLoaded', carregar);
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
