<?php
$titulo       = 'Atestado';
$pagina_atual = 'atestado';
include __DIR__ . '/../components/layout.php';
?>

<style>
/* ── Estilos específicos da tela de atestado ──────────────────────────── */
.atestado-actions {
  display: flex;
  gap: .75rem;
  margin-bottom: 1.5rem;
  flex-wrap: wrap;
}
#atestado-print {
  background: #fff;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 3rem 3.5rem;
  max-width: 760px;
  margin: 0 auto;
  font-family: 'Times New Roman', Times, serif;
  font-size: 1rem;
  line-height: 1.6;
  color: #111;
}
.at-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 2rem;
  gap: 1rem;
}
.at-logo {
  flex: 1;
  display: flex;
  align-items: center;
}
.at-logo img {
  min-height: 96px;
  max-height: 140px;
  max-width: 280px;
  width: auto;
  object-fit: contain;
}
.at-logo-placeholder {
  width: 120px;
  height: 96px;
  background: #f3f4f6;
  border: 1px dashed #d1d5db;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: .75rem;
  color: #9ca3af;
}
#at-qrcode {
  flex-shrink: 0;
}
.at-titulo {
  text-align: center;
  font-size: 1.2rem;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
  margin: 1.5rem 0 1.5rem;
  border-top: 2px solid #111;
  border-bottom: 2px solid #111;
  padding: .4rem 0;
}
.at-corpo {
  margin-bottom: 2rem;
  text-align: justify;
}
.at-data-local {
  margin-bottom: 2.5rem;
}
.at-assinatura {
  margin-top: 3rem;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: .2rem;
}
.at-assinatura-linha {
  border-top: 1px solid #111;
  width: 280px;
  margin-bottom: .3rem;
}
.at-rodape {
  margin-top: 2.5rem;
  padding-top: 1rem;
  border-top: 1px solid #d1d5db;
  font-size: .82rem;
  color: #6b7280;
}
.at-verify {
  margin-top: 1rem;
  font-size: .78rem;
  color: #9ca3af;
  word-break: break-all;
}
/* ── Print ────────────────────────────────────────────────────────────── */
@media print {
  .sidebar, .topbar, .atestado-actions, #toast-container { display: none !important; }
  .main { padding: 0 !important; margin: 0 !important; }
  .page-body { padding: 0 !important; }
  #atestado-print {
    border: none;
    padding: 1cm 1.5cm;
    max-width: 100%;
    margin: 0;
    box-shadow: none;
  }
  body { background: #fff; }
  .app-wrapper { display: block; }
}
</style>

<div class="atestado-actions" id="at-actions">
  <button class="btn btn-outline" onclick="history.back()">&#8592; Voltar</button>
  <button class="btn btn-primary" onclick="window.print()">Imprimir / Salvar PDF</button>
</div>

<div id="atestado-print">
  <div id="at-loading" style="text-align:center;padding:3rem;color:var(--text-muted);">Carregando atestado…</div>
  <div id="at-conteudo" style="display:none;">
    <div class="at-header">
      <div class="at-logo" id="at-logo-wrap">
        <div class="at-logo-placeholder">SEM LOGO</div>
      </div>
      <div id="at-qrcode"></div>
    </div>

    <div class="at-titulo" id="at-titulo-doc">ATESTADO DE COMPARECIMENTO</div>

    <div class="at-corpo" id="at-corpo"></div>

    <div class="at-data-local" id="at-data-local"></div>

    <div class="at-assinatura">
      <div class="at-assinatura-linha"></div>
      <strong id="at-psi-nome"></strong>
      <span id="at-psi-crp"></span>
    </div>

    <div class="at-rodape">
      <div id="at-clinica-info"></div>
      <div class="at-verify" id="at-verify"></div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>

<?php
$inline_js = <<<'JS'
const MESES = [
  'janeiro','fevereiro','março','abril','maio','junho',
  'julho','agosto','setembro','outubro','novembro','dezembro'
];

function dataExtenso(dataStr) {
  if (!dataStr) return '';
  const [ano, mes, dia] = dataStr.split('-');
  return `${parseInt(dia)} de ${MESES[parseInt(mes) - 1]} de ${ano}`;
}

function fmtHora(h) {
  return h ? h.substring(0, 5) : '';
}

async function carregarAtestado() {
  const params = new URLSearchParams(window.location.search);
  const id = parseInt(params.get('id') || '0');
  if (!id) {
    document.getElementById('at-loading').textContent = 'ID de atestado não informado.';
    return;
  }

  const r = await get(`/atestados/item.php?id=${id}`);
  if (!r?.ok) {
    document.getElementById('at-loading').textContent = r?.message || 'Erro ao carregar atestado.';
    return;
  }

  const d = r.data;

  // Título conforme tipo
  const titulos = {
    comparecimento:  'ATESTADO DE COMPARECIMENTO',
    encaminhamento:  'ATESTADO DE ENCAMINHAMENTO',
    outro:           'ATESTADO',
  };
  document.getElementById('at-titulo-doc').textContent = titulos[d.tipo] || 'ATESTADO';

  // Logo
  if (d.clinica_logo_url) {
    document.getElementById('at-logo-wrap').innerHTML =
      `<img src="${d.clinica_logo_url}" alt="Logo ${d.clinica_nome}">`;
  }

  // QR Code
  if (d.verify_url) {
    new QRCode(document.getElementById('at-qrcode'), {
      text:   d.verify_url,
      width:  96,
      height: 96,
      colorDark:  '#000000',
      colorLight: '#ffffff',
    });
  }

  // Corpo do texto
  const nome  = d.paciente_nome  || '';
  const cpf   = d.paciente_cpf   ? `, portador(a) do CPF ${d.paciente_cpf},` : '';
  const data  = dataExtenso(d.data_atendimento);
  const hIni  = fmtHora(d.hora_inicio);
  const hFim  = fmtHora(d.hora_fim);
  const horario = (hIni && hFim)
    ? `, no horário de ${hIni} às ${hFim},`
    : (hIni ? `, às ${hIni},` : '');

  let textoCorp = '';
  if (d.tipo === 'comparecimento') {
    textoCorp = `Atesto que <strong>${nome}</strong>${cpf} compareceu a esta clínica no dia <strong>${data}</strong>${horario} para atendimento psicológico.`;
  } else if (d.tipo === 'encaminhamento') {
    textoCorp = `Atesto que <strong>${nome}</strong>${cpf} está sendo encaminhado(a) para atendimento psicológico especializado, conforme avaliação realizada em <strong>${data}</strong>.`;
  } else {
    textoCorp = `Atesto que <strong>${nome}</strong>${cpf} esteve presente nesta clínica em <strong>${data}</strong>${horario} para fins que se fizerem necessários.`;
  }
  textoCorp += `<br><br>Este atestado é emitido a pedido do(a) interessado(a) para os fins que se fizerem necessários.`;

  document.getElementById('at-corpo').innerHTML = `<p>${textoCorp}</p>`;

  // Data e local
  const cidadeUf = d.cidade_uf || d.clinica_nome || '';
  const dataHoje  = dataExtenso(d.data_atendimento);
  document.getElementById('at-data-local').textContent = cidadeUf
    ? `${cidadeUf}, ${dataHoje}`
    : dataHoje;

  // Assinatura
  document.getElementById('at-psi-nome').textContent = d.psicologa_nome || '';
  document.getElementById('at-psi-crp').textContent  = d.psicologa_crp ? `CRP ${d.psicologa_crp}` : '';

  // Rodapé da clínica
  const partes = [d.clinica_nome, d.clinica_endereco, d.clinica_telefone].filter(Boolean);
  document.getElementById('at-clinica-info').textContent = partes.join(' | ');

  // Código de verificação
  const hashCurto = d.hash_verificacao ? d.hash_verificacao.substring(0, 16) : '';
  document.getElementById('at-verify').innerHTML =
    `Código de verificação: <strong>${hashCurto}…</strong><br>Verifique em: ${d.verify_url}`;

  // Exibe conteúdo
  document.getElementById('at-loading').style.display  = 'none';
  document.getElementById('at-conteudo').style.display = '';
}

document.addEventListener('DOMContentLoaded', carregarAtestado);
JS;
include __DIR__ . '/../components/layout_end.php';
?>
