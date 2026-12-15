<?php
$titulo       = 'Declaração';
$pagina_atual = 'atestado';
include __DIR__ . '/../components/layout.php';
?>

<style>
/* ── Ações ────────────────────────────────────────────────────────────── */
.decl-actions {
  display: flex;
  gap: .75rem;
  margin-bottom: 1.5rem;
  flex-wrap: wrap;
}

/* ── Folha A4 ─────────────────────────────────────────────────────────── */
#declaracao-print {
  background: #fff;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 25mm 20mm;
  max-width: 210mm;
  margin: 0 auto;
  font-family: Arial, Helvetica, sans-serif;
  font-size: 14px;
  line-height: 1.6;
  color: #1a1a1a;
  box-sizing: border-box;
}

/* Cabeçalho da clínica */
.decl-header {
  text-align: center;
  border-bottom: 1px solid #d1d5db;
  padding-bottom: 14px;
  margin-bottom: 36px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
}
.decl-header-logo img {
  min-height: 88px;   /* nunca menor que o QR code (88 × 88 px) */
  max-height: 140px;
  max-width: 220px;
  width: auto;
  height: auto;
  object-fit: contain;
}
.decl-header-text h2 {
  margin: 0;
  font-size: 16px;
  color: #2C4A52;
  text-transform: uppercase;
  letter-spacing: .5px;
}
.decl-header-text p {
  margin: 4px 0 0 0;
  font-size: 11px;
  color: #555;
}

/* Título normativo */
.decl-titulo {
  text-align: center;
  font-size: 18px;
  font-weight: bold;
  letter-spacing: 1px;
  margin: 30px 0 36px;
  text-transform: uppercase;
}

/* Corpo */
.decl-corpo {
  font-size: 14px;
  text-align: justify;
  margin-bottom: 40px;
}

/* Local e data */
.decl-local-data {
  text-align: right;
  font-size: 13px;
  margin-bottom: 50px;
}

/* Bloco de assinatura */
.decl-assinatura-wrapper {
  margin-top: 30px;
  page-break-inside: avoid;
}
.decl-assinatura-box {
  border: 1px solid #333;
  padding: 8px 12px;
  display: flex;
  gap: 12px;
  align-items: center;
  background: #fff;
  box-sizing: border-box;
}
.decl-assinatura-texto {
  flex: 1;
  min-width: 0;
}
.decl-assinatura-legal {
  margin: 0 0 6px 0;
  font-size: 9.5px;
  line-height: 1.35;
  font-style: italic;
  color: #111;
}
.decl-assinatura-meta {
  margin: 0;
  font-size: 9px;
  color: #222;
  font-family: 'Courier New', Courier, monospace;
  word-break: break-all;
}
.decl-assinatura-qr {
  flex-shrink: 0;
  width: 100px;
  text-align: center;
}
.decl-profissional {
  margin-top: 8px;
  font-size: 12px;
  font-weight: bold;
  color: #000;
  letter-spacing: .3px;
}
.decl-validacao {
  margin-top: 10px;
  font-size: 9px;
  color: #666;
  text-align: center;
}

/* ── Print ────────────────────────────────────────────────────────────── */
@media print {
  .sidebar, .topbar, .decl-actions, #toast-container { display: none !important; }
  .main { padding: 0 !important; margin: 0 !important; }
  .page-body { padding: 0 !important; }
  #declaracao-print {
    border: none;
    padding: 25mm 20mm;
    max-width: 100%;
    margin: 0;
    box-shadow: none;
    page-break-inside: avoid;
  }
  body { background: #fff; }
  .app-wrapper { display: block; }
  @page { size: A4; margin: 0; }
}
</style>

<div class="decl-actions" id="decl-actions">
  <button class="btn btn-outline" onclick="history.back()">&#8592; Voltar</button>
  <button class="btn btn-primary" onclick="window.print()">Imprimir / Salvar PDF</button>
</div>

<div id="declaracao-print">
  <div id="decl-loading" style="text-align:center;padding:3rem;color:var(--text-muted);">Carregando declaração…</div>

  <div id="decl-conteudo" style="display:none;">

    <!-- Cabeçalho da clínica -->
    <div class="decl-header">
      <div class="decl-header-logo" id="decl-logo-wrap"></div>
      <div class="decl-header-text">
        <h2 id="decl-clinica-nome"></h2>
        <p id="decl-clinica-info"></p>
      </div>
    </div>

    <!-- Título -->
    <div class="decl-titulo" id="decl-titulo-doc">DECLARAÇÃO DE COMPARECIMENTO</div>

    <!-- Corpo -->
    <div class="decl-corpo" id="decl-corpo"></div>

    <!-- Local e data -->
    <div class="decl-local-data" id="decl-local-data"></div>

    <!-- Assinatura eletrônica (Modo B — Lei 14.063/2020 + CFP 06/2019) -->
    <div class="decl-assinatura-wrapper">
      <div class="decl-assinatura-box">
        <div class="decl-assinatura-texto">
          <p class="decl-assinatura-legal">
            Documento emitido e assinado eletronicamente nos termos da
            Lei n&#186; 14.063/2020 e da Resolu&#231;&#227;o CFP n&#186; 06/2019.
          </p>
          <p class="decl-assinatura-meta" id="decl-assinatura-meta"></p>
        </div>
        <div class="decl-assinatura-qr" id="decl-qrcode"></div>
      </div>

      <div class="decl-profissional" id="decl-profissional"></div>

      <div class="decl-validacao" id="decl-validacao"></div>
    </div>

  </div><!-- /decl-conteudo -->
</div><!-- /declaracao-print -->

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

function fmtHora(h) { return h ? h.substring(0, 5) : ''; }

function fmtDataHora(isoStr) {
  if (!isoStr) return '';
  const d = new Date(isoStr);
  const pad = n => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth()+1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())} BRT`;
}

function fmtCpf(cpf) {
  if (!cpf) return '';
  const c = cpf.replace(/\D/g, '');
  return c.length === 11
    ? c.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4')
    : cpf;
}

async function carregarDeclaracao() {
  const params = new URLSearchParams(window.location.search);
  const id = parseInt(params.get('id') || '0');
  if (!id) {
    document.getElementById('decl-loading').textContent = 'ID não informado.';
    return;
  }

  const r = await get(`/atestados/item.php?id=${id}`);
  if (!r?.ok) {
    document.getElementById('decl-loading').textContent = r?.message || 'Erro ao carregar declaração.';
    return;
  }

  const d = r.data;

  // ── Título ────────────────────────────────────────────────────────────
  const titulos = {
    comparecimento: 'DECLARAÇÃO DE COMPARECIMENTO',
    encaminhamento: 'DECLARAÇÃO DE ENCAMINHAMENTO',
    outro:          'DECLARAÇÃO',
  };
  document.getElementById('decl-titulo-doc').textContent = titulos[d.tipo] || 'DECLARAÇÃO';

  // ── Cabeçalho da clínica ──────────────────────────────────────────────
  if (d.clinica_logo_url) {
    document.getElementById('decl-logo-wrap').innerHTML =
      `<img src="${d.clinica_logo_url}" alt="Logo">`;
  }
  document.getElementById('decl-clinica-nome').textContent = d.clinica_nome || '';
  const infoPartes = [d.clinica_endereco, d.clinica_telefone ? 'Tel/WhatsApp: ' + d.clinica_telefone : ''].filter(Boolean);
  document.getElementById('decl-clinica-info').textContent = infoPartes.join(' • ');

  // ── Corpo ─────────────────────────────────────────────────────────────
  const nome       = d.paciente_nome || '';
  const cpf        = fmtCpf(d.paciente_cpf);
  const data       = dataExtenso(d.data_atendimento);
  const hIni       = fmtHora(d.hora_inicio);
  const hFim       = fmtHora(d.hora_fim);
  const finalidade = d.finalidade || 'os fins que se fizerem necessários';

  let horarioTxt = '';
  if (hIni && hFim)       horarioTxt = `, no período das <strong>${hIni}</strong> às <strong>${hFim}</strong>`;
  else if (hIni)          horarioTxt = `, às <strong>${hIni}</strong>`;

  let corpo = '';
  if (d.tipo === 'comparecimento') {
    corpo = `Declaro, para fins de <strong>${finalidade}</strong>, que
      <strong>${nome}</strong>${cpf ? `, inscrito(a) no CPF sob o n&#186; <strong>${cpf}</strong>,` : ''}
      compareceu a atendimento psicológico nesta clínica no dia <strong>${data}</strong>${horarioTxt}.`;
  } else if (d.tipo === 'encaminhamento') {
    corpo = `Declaro que <strong>${nome}</strong>${cpf ? `, inscrito(a) no CPF sob o n&#186; <strong>${cpf}</strong>,` : ''}
      está sendo encaminhado(a) para atendimento psicológico especializado,
      conforme avaliação realizada em <strong>${data}</strong>.`;
  } else {
    corpo = `Declaro, para fins de <strong>${finalidade}</strong>, que
      <strong>${nome}</strong>${cpf ? `, inscrito(a) no CPF sob o n&#186; <strong>${cpf}</strong>,` : ''}
      esteve presente nesta clínica no dia <strong>${data}</strong>${horarioTxt}.`;
  }

  document.getElementById('decl-corpo').innerHTML = `<p>${corpo}</p>`;

  // ── Local e data ─────────────────────────────────────────────────────
  const cidadeUf = d.cidade_uf || d.clinica_nome || '';
  document.getElementById('decl-local-data').textContent =
    (cidadeUf ? cidadeUf + ', ' : '') + dataExtenso(d.data_atendimento) + '.';

  // ── Assinatura ───────────────────────────────────────────────────────
  const hashCurto  = d.hash_verificacao ? d.hash_verificacao.substring(0, 16).toUpperCase() : '';
  const dataEmissao = fmtDataHora(d.gerado_em);

  document.getElementById('decl-assinatura-meta').textContent =
    `Autenticado via PsiAiCo por ${d.psicologa_nome}` +
    (hashCurto ? ` | Código: ${hashCurto}…` : '') +
    (dataEmissao ? ` | ${dataEmissao}` : '');

  // QR Code dentro da caixa de assinatura
  if (d.verify_url) {
    new QRCode(document.getElementById('decl-qrcode'), {
      text:       d.verify_url,
      width:      88,
      height:     88,
      colorDark:  '#000000',
      colorLight: '#ffffff',
    });
  }

  // CRP
  const crpTxt = d.psicologa_crp ? ` - CRP ${d.psicologa_crp}` : '';
  document.getElementById('decl-profissional').textContent = (d.psicologa_nome || '') + crpTxt;

  // Rodapé de validação
  if (d.verify_url) {
    document.getElementById('decl-validacao').innerHTML =
      `Verifique a autenticidade em <strong>${d.verify_url}</strong> informando o código <strong>${hashCurto}…</strong>`;
  }

  // Exibe
  document.getElementById('decl-loading').style.display  = 'none';
  document.getElementById('decl-conteudo').style.display = '';
}

document.addEventListener('DOMContentLoaded', carregarDeclaracao);
JS;
include __DIR__ . '/../components/layout_end.php';
?>
