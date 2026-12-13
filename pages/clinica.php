<?php
$titulo       = 'Clínica';
$pagina_atual = 'clinica';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <h1>Configurações da Clínica</h1>
  <button class="btn btn-primary" id="btn-salvar" onclick="salvar()">Salvar alterações</button>
</div>

<div id="alert-ok" class="alert alert-success hidden">Configurações salvas com sucesso.</div>

<div class="card" style="margin-bottom:1.5rem;">
  <div class="card-header">
    <span class="card-title">Padrões de Telefone</span>
  </div>
  <p style="margin:.75rem 0 .75rem;font-size:.85rem;color:var(--text-secondary);">
    Usados como fallback quando um telefone é registrado sem código do país ou sem DDD.
    O agente WhatsApp também usa esses valores ao normalizar números recebidos.
  </p>
  <div class="form-row">
    <div class="form-group">
      <label class="form-label">Código do país padrão</label>
      <input type="text" class="form-control" id="fone_cod_pais_padrao"
             placeholder="55" maxlength="5" style="max-width:120px;">
      <div class="form-hint">Código internacional sem o +. Ex.: 55 para Brasil.</div>
    </div>
    <div class="form-group">
      <label class="form-label">DDD padrão</label>
      <input type="text" class="form-control" id="fone_ddd_padrao"
             placeholder="Ex.: 31" maxlength="4" style="max-width:120px;">
      <div class="form-hint">Aplicado quando o número tem apenas 8 dígitos (sem DDD).</div>
    </div>
  </div>
</div>

<script>
const CAMPOS = ['fone_cod_pais_padrao', 'fone_ddd_padrao'];

async function carregar() {
  const res = await get('/configuracoes/index.php');
  if (!res?.ok) return;
  res.data.forEach(({ chave, valor }) => {
    const el = document.getElementById(chave);
    if (el) el.value = valor;
  });
}

async function salvar() {
  const btn = document.getElementById('btn-salvar');
  btn.disabled = true;
  const dados = {};
  CAMPOS.forEach(c => {
    const el = document.getElementById(c);
    if (el) dados[c] = el.value.trim();
  });
  const res = await post('/configuracoes/index.php', dados);
  btn.disabled = false;
  if (res?.ok) {
    document.getElementById('alert-ok').classList.remove('hidden');
    setTimeout(() => document.getElementById('alert-ok').classList.add('hidden'), 3000);
    toast('Configurações salvas.', 'success');
  } else {
    toast(res?.message || 'Erro ao salvar.', 'error');
  }
}

document.addEventListener('DOMContentLoaded', carregar);
</script>

<?php include __DIR__ . '/../components/layout_end.php'; ?>
