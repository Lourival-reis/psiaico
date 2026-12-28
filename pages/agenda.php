<?php
$titulo       = 'Agenda';
$pagina_atual = 'agenda';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap;">
    <h1 class="page-title" style="margin:0;">Agenda</h1>
    <select id="sel-psicologa" class="form-control" style="max-width:220px;">
      <option value="">Selecione o profissional…</option>
    </select>
  </div>
  <div style="display:flex;gap:.5rem;">
    <button class="btn btn-outline" onclick="abrirModalBloqueio()">Bloquear horário</button>
    <button class="btn btn-primary" onclick="abrirModalAgendar()">+ Agendar</button>
  </div>
</div>

<!-- Week navigation -->
<div style="display:flex;align-items:center;gap:1rem;margin-bottom:.75rem;flex-wrap:wrap;">
  <button class="btn btn-outline btn-sm" id="btn-semana-ant">&#8592; Anterior</button>
  <span id="label-semana" style="font-weight:600;min-width:220px;text-align:center;"></span>
  <button class="btn btn-outline btn-sm" id="btn-semana-prox">Próxima &#8594;</button>
</div>

<!-- Filtro de status -->
<div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:1rem;font-size:.82rem;align-items:center;">
  <span style="color:var(--text-muted);font-weight:600;">Exibir:</span>
  <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;">
    <input type="checkbox" class="filter-status" value="agendada" checked>
    <span style="width:10px;height:10px;border-radius:50%;background:#3b82f6;display:inline-block;"></span> Agendada
  </label>
  <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;">
    <input type="checkbox" class="filter-status" value="confirmada" checked>
    <span style="width:10px;height:10px;border-radius:50%;background:#22c55e;display:inline-block;"></span> Confirmada
  </label>
  <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;">
    <input type="checkbox" class="filter-status" value="pendente_aprovacao" checked>
    <span style="width:10px;height:10px;border-radius:50%;background:#f59e0b;display:inline-block;"></span> Pendente
  </label>
  <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;">
    <input type="checkbox" class="filter-status" value="realizada">
    <span style="width:10px;height:10px;border-radius:50%;background:#16a34a;display:inline-block;"></span> Realizada
  </label>
  <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;">
    <input type="checkbox" class="filter-status" value="falta">
    <span style="width:10px;height:10px;border-radius:50%;background:#ef4444;display:inline-block;"></span> Falta
  </label>
  <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;">
    <input type="checkbox" class="filter-status" value="cancelada">
    <span style="width:10px;height:10px;border-radius:50%;background:#9ca3af;display:inline-block;"></span> Cancelada
  </label>
</div>

<!-- Agenda grid -->
<div class="card">
  <div class="table-wrapper" style="overflow-x:auto;">
    <table class="table" id="tabela-agenda" style="min-width:700px;">
      <thead id="agenda-head"></thead>
      <tbody id="agenda-body"></tbody>
    </table>
  </div>
</div>

<!-- Modal detalhe de sessão -->
<div class="modal-overlay" id="modal-sessao">
  <div class="modal" style="max-width:480px;">
    <div class="modal-header">
      <h2 class="modal-title" id="ses-titulo">Sessão</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-sessao')">✕</button>
    </div>
    <div class="modal-body" id="ses-corpo"></div>
    <div class="modal-footer" id="ses-acoes"></div>
  </div>
</div>

<!-- Modal cancelar sessão -->
<div class="modal-overlay" id="modal-cancelar">
  <div class="modal" style="max-width:420px;">
    <div class="modal-header">
      <span class="modal-title">Cancelar Sessão</span>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-cancelar')">✕</button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label">Cancelado por *</label>
        <select id="cancel-tipo" class="form-control">
          <option value="cancelada_paciente">Paciente</option>
          <option value="cancelada_clinica">Clínica</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Motivo</label>
        <input type="text" id="cancel-motivo" class="form-control" placeholder="Opcional">
      </div>
      <div class="form-group" style="margin-top:.5rem;">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.88rem;">
          <input type="checkbox" id="cancel-serie">
          <span>Cancelar também todas as sessões futuras desta série</span>
        </label>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-cancelar')">Voltar</button>
      <button class="btn btn-danger" onclick="confirmarCancelamento()">Confirmar cancelamento</button>
    </div>
  </div>
</div>

<!-- Modal editar valores financeiros -->
<div class="modal-overlay" id="modal-fin-edit">
  <div class="modal" style="max-width:420px;">
    <div class="modal-header">
      <span class="modal-title">Editar Valores Financeiros</span>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-fin-edit')">✕</button>
    </div>
    <div class="modal-body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Valor Paciente (R$)</label>
          <input type="number" class="form-control" id="fe-vp" step="0.01" min="0">
        </div>
        <div class="form-group">
          <label class="form-label">Valor Convênio (R$)</label>
          <input type="number" class="form-control" id="fe-vt" step="0.01" min="0">
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:.5rem;">
        <div class="form-group">
          <label class="form-label">Data de Pagamento</label>
          <input type="date" class="form-control" id="fe-pago-em">
          <div class="form-hint">Deixe em branco se ainda não foi pago</div>
        </div>
        <div class="form-group">
          <label class="form-label">Forma de Pagamento</label>
          <select class="form-control" id="fe-forma">
            <option value="">— não definido —</option>
            <option value="pix">Pix</option>
            <option value="dinheiro">Dinheiro</option>
            <option value="cartao">Cartão</option>
            <option value="transferencia">Transferência</option>
            <option value="link">Link de Pagamento</option>
            <option value="outro">Outro</option>
          </select>
        </div>
      </div>
      <div class="form-group" id="fe-serie-grupo" style="display:none;border-top:1px solid var(--border);padding-top:.75rem;">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.88rem;">
          <input type="checkbox" id="fe-aplicar-serie">
          <span>Replicar para todas as sessões futuras da série</span>
        </label>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-fin-edit')">Cancelar</button>
      <button class="btn btn-primary" onclick="salvarFinanceiro()">Salvar</button>
    </div>
  </div>
</div>

<!-- Modal registrar sessão realizada -->
<div class="modal-overlay" id="modal-realizada">
  <div class="modal" style="max-width:460px;">
    <div class="modal-header">
      <span class="modal-title">Registrar Sessão como Realizada</span>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-realizada')">✕</button>
    </div>
    <div class="modal-body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Valor Paciente (R$)</label>
          <input type="number" class="form-control" id="real-vp" step="0.01" min="0" placeholder="0,00">
        </div>
        <div class="form-group">
          <label class="form-label">Valor Convênio (R$)</label>
          <input type="number" class="form-control" id="real-vt" step="0.01" min="0" placeholder="0,00">
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Data de Pagamento</label>
          <input type="date" class="form-control" id="real-pago-em">
          <div class="form-hint">Deixe em branco se ainda não foi pago</div>
        </div>
        <div class="form-group">
          <label class="form-label">Forma de Pagamento</label>
          <select class="form-control" id="real-forma">
            <option value="">— não definido —</option>
            <option value="pix">Pix</option>
            <option value="dinheiro">Dinheiro</option>
            <option value="cartao">Cartão</option>
            <option value="transferencia">Transferência</option>
            <option value="link">Link de Pagamento</option>
            <option value="outro">Outro</option>
          </select>
        </div>
      </div>
      <div class="form-group" id="real-serie-grupo" style="display:none;border-top:1px solid var(--border);padding-top:.75rem;margin-top:.25rem;">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.88rem;">
          <input type="checkbox" id="real-aplicar-serie">
          <span>Replicar valores para todas as sessões futuras da série</span>
        </label>
        <div class="form-hint">Atualiza o valor de todas as sessões pendentes desta série</div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-realizada')">Cancelar</button>
      <button class="btn btn-primary" onclick="confirmarRealizada()">Confirmar Realizada</button>
    </div>
  </div>
</div>

<!-- Modal remarcar série -->
<div class="modal-overlay" id="modal-remarcar-serie">
  <div class="modal" style="max-width:420px;">
    <div class="modal-header">
      <span class="modal-title">Remarcar Série</span>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-remarcar-serie')">✕</button>
    </div>
    <div class="modal-body">
      <p style="font-size:.87rem;color:var(--text-muted);margin-bottom:1rem;">
        Altera o horário de todas as sessões futuras desta série (incluindo a atual).
      </p>
      <div class="form-group">
        <label class="form-label">Nova hora *</label>
        <input type="time" id="rem-hora" class="form-control">
      </div>
      <div class="form-group" style="margin-top:.5rem;">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.88rem;">
          <input type="checkbox" id="rem-mover-dia" onchange="toggleRemMoverDia()">
          <span>Mover para outro dia da semana</span>
        </label>
      </div>
      <div class="form-group" id="rem-dia-grupo" style="display:none;">
        <label class="form-label">Novo dia da semana</label>
        <select id="rem-dia-semana" class="form-control">
          <option value="1">Segunda-feira</option>
          <option value="2">Terça-feira</option>
          <option value="3">Quarta-feira</option>
          <option value="4">Quinta-feira</option>
          <option value="5">Sexta-feira</option>
          <option value="6">Sábado</option>
          <option value="0">Domingo</option>
        </select>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modal-remarcar-serie')">Voltar</button>
      <button class="btn btn-primary" onclick="confirmarRemarcarSerie()">Remarcar série</button>
    </div>
  </div>
</div>

<!-- Modal agendar -->
<div class="modal-overlay" id="modal-agendar">
  <div class="modal" style="max-width:520px;">
    <div class="modal-header">
      <h2 class="modal-title">Nova Sessão</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-agendar')">✕</button>
    </div>
    <form id="form-agendar">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Profissional *</label>
          <select class="form-control" id="ag-psicologa_id" required></select>
        </div>
        <div class="form-group">
          <label class="form-label">Paciente *</label>
          <input type="text" class="form-control" id="ag-pac-search" placeholder="Digite o nome ou telefone…" autocomplete="off">
          <div id="ag-pac-results" style="border:1px solid var(--border);border-radius:var(--radius);background:#fff;max-height:160px;overflow-y:auto;display:none;"></div>
          <input type="hidden" id="ag-paciente_id">
          <span id="ag-pac-selected" style="color:var(--primary);font-size:.85rem;"></span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group">
            <label class="form-label">Tipo *</label>
            <select class="form-control" id="ag-tipo_id" required>
              <option value="">Selecione…</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Modalidade *</label>
            <select class="form-control" id="ag-modalidade" required>
              <option value="presencial">Presencial</option>
              <option value="online">Online</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Convênio</label>
          <select class="form-control" id="ag-convenio_id">
            <option value="">— Particular / sem convênio —</option>
          </select>
          <div class="form-hint" id="ag-convenio-hint" style="display:none;"></div>
        </div>
        <div class="form-group">
          <label class="form-label">Data *</label>
          <input type="date" class="form-control" id="ag-data" required>
        </div>
        <div class="form-group">
          <label class="form-label">Horários disponíveis</label>
          <div id="ag-slots" style="display:flex;flex-wrap:wrap;gap:.5rem;min-height:40px;">
            <span style="color:var(--text-muted);font-size:.85rem;">Preencha os campos acima e clique em "Buscar horários"</span>
          </div>
          <input type="hidden" id="ag-inicio">
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="buscarSlots()">Buscar horários disponíveis</button>

        <div style="margin-top:.85rem;">
          <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.88rem;">
            <input type="checkbox" id="ag-recorrente" onchange="toggleRecorrencia()">
            <span style="font-weight:500;">Agendar como série recorrente</span>
          </label>
        </div>
        <div id="ag-recorrencia-box" style="display:none;border:1px solid var(--border);border-radius:var(--radius);padding:.75rem;margin-top:.5rem;background:var(--bg-muted,#f8f9fa);">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;">
            <div class="form-group" style="margin:0;">
              <label class="form-label">Frequência</label>
              <select class="form-control" id="ag-freq" onchange="toggleSegundoDia()">
                <option value="semanal">Semanal (1× por semana)</option>
                <option value="quinzenal">Quinzenal (a cada 2 semanas)</option>
                <option value="2x_semana">2× por semana</option>
                <option value="mensal">Mensal</option>
              </select>
            </div>
            <div class="form-group" style="margin:0;">
              <label class="form-label">Encerrar em <span style="color:var(--danger)">*</span></label>
              <input type="date" class="form-control" id="ag-data-fim-recorr">
            </div>
          </div>
          <div class="form-group" id="ag-segundo-dia-box" style="display:none;margin:.5rem 0 0;">
            <label class="form-label">Segundo dia da semana</label>
            <select class="form-control" id="ag-segundo-dia">
              <option value="0">Domingo</option>
              <option value="1">Segunda-feira</option>
              <option value="2">Terça-feira</option>
              <option value="3">Quarta-feira</option>
              <option value="4">Quinta-feira</option>
              <option value="5">Sexta-feira</option>
              <option value="6">Sábado</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Seção financeira -->
      <div style="border-top:1px solid var(--border);padding-top:.85rem;margin-top:.5rem;">
        <div style="font-size:.8rem;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.6rem;">
          Financeiro <span style="font-weight:400;font-size:.75rem;">(opcional — preencha para fixar os valores)</span>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
          <div class="form-group" style="margin:0;">
            <label class="form-label">Valor Paciente (R$)</label>
            <input type="number" class="form-control" id="ag-valor-pac" step="0.01" min="0" placeholder="Usa valor do serviço">
          </div>
          <div class="form-group" style="margin:0;">
            <label class="form-label">Valor Convênio (R$)</label>
            <input type="number" class="form-control" id="ag-valor-conv" step="0.01" min="0" placeholder="0,00">
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-agendar')">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="btn-confirmar-ag" disabled>Confirmar</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal bloqueio -->
<div class="modal-overlay" id="modal-bloqueio">
  <div class="modal" style="max-width:420px;">
    <div class="modal-header">
      <h2 class="modal-title" id="bloq-titulo">Bloquear Horário</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-bloqueio')">✕</button>
    </div>
    <form id="form-bloqueio">
      <div class="modal-body">
        <input type="hidden" id="bloq-id">
        <div class="form-group">
          <label class="form-label">Profissional *</label>
          <select class="form-control" id="bloq-psicologa_id" required></select>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;">
          <div class="form-group">
            <label class="form-label">Início *</label>
            <input type="datetime-local" class="form-control" id="bloq-inicio" required>
          </div>
          <div class="form-group">
            <label class="form-label">Fim *</label>
            <input type="datetime-local" class="form-control" id="bloq-fim" required>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Motivo</label>
          <input type="text" class="form-control" id="bloq-motivo" placeholder="Ex.: Reunião, férias, indisponível…">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-danger" id="btn-excluir-bloq" style="display:none;margin-right:auto;" onclick="excluirBloqueio()">Remover bloqueio</button>
        <button type="button" class="btn btn-ghost" onclick="closeModal('modal-bloqueio')">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="btn-salvar-bloq">Salvar</button>
      </div>
    </form>
  </div>
</div>

<?php
$inline_js = <<<'JS'
// ---- State ----
// A partir de quinta-feira já abre na próxima semana (dia >= 4: Qui=4, Sex=5, Sáb=6)
let semanaOffset    = new Date().getDay() >= 4 ? 1 : 0;
let psiId           = '';
let sessoes         = [];
let bloqueios       = [];
let feriados        = [];
let disponibilidades = []; // janelas de atendimento do profissional
let pacSearch       = null;
let psicologasMap   = {}; // id → { atende_online, atende_presencial }

// ---- Week helpers ----
function getSegunda(offset = 0) {
  const d = new Date();
  const dia = d.getDay();
  const diff = dia === 0 ? -6 : 1 - dia;
  d.setDate(d.getDate() + diff + offset * 7);
  d.setHours(0, 0, 0, 0);
  return d;
}

// Usa data LOCAL (não UTC) — evita troca de dia em fusos negativos
function fmtISO(d) {
  const y  = d.getFullYear();
  const m  = String(d.getMonth() + 1).padStart(2, '0');
  const dy = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${dy}`;
}

// Parseia "YYYY-MM-DD HH:MM:SS" como hora LOCAL (cross-browser seguro)
function parseDT(str) {
  if (!str) return new Date(NaN);
  const [date, time = '00:00:00'] = String(str).split(' ');
  const [y, mo, d] = date.split('-').map(Number);
  const [h, mi, s] = time.split(':').map(Number);
  return new Date(y, mo - 1, d, h, mi, s);
}

function fmtDia(d) {
  return d.toLocaleDateString('pt-BR', { weekday:'short', day:'2-digit', month:'2-digit' });
}

// Formata número E.164 (sem +55) para (XX) XXXXX-XXXX ou (XX) XXXX-XXXX
function fmtTelefone(n) {
  if (!n) return '';
  const d = String(n).replace(/\D/g, '');
  if (d.length === 11) return `(${d.slice(0,2)}) ${d.slice(2,7)}-${d.slice(7)}`;
  if (d.length === 10) return `(${d.slice(0,2)}) ${d.slice(2,6)}-${d.slice(6)}`;
  return d;
}

function atualizarLabelSemana() {
  const seg = getSegunda(semanaOffset);
  const sex = new Date(seg); sex.setDate(sex.getDate() + 5);
  document.getElementById('label-semana').textContent =
    `Semana de ${seg.toLocaleDateString('pt-BR',{day:'2-digit',month:'2-digit'})} a ${sex.toLocaleDateString('pt-BR',{day:'2-digit',month:'2-digit'})}`;
}

// ---- Load sessions ----
async function carregarAgenda() {
  if (!psiId) {
    document.getElementById('agenda-head').innerHTML = '';
    document.getElementById('agenda-body').innerHTML = '<tr><td style="padding:2rem;text-align:center;color:var(--text-muted);">Selecione um profissional para ver a agenda.</td></tr>';
    return;
  }

  document.getElementById('agenda-body').innerHTML =
    '<tr><td colspan="7" style="padding:2rem;text-align:center;color:var(--text-muted);">Carregando…</td></tr>';

  const seg = getSegunda(semanaOffset);
  const sex = new Date(seg); sex.setDate(sex.getDate() + 5);

  // Feriados: busca ambos os anos se a semana cruzar virada de ano (ex: Dez→Jan)
  const anoSeg = seg.getFullYear();
  const anoSex = sex.getFullYear();
  const ferPromises = anoSeg === anoSex
    ? [get(`/feriados/index.php?ano=${anoSeg}`)]
    : [get(`/feriados/index.php?ano=${anoSeg}`), get(`/feriados/index.php?ano=${anoSex}`)];

  try {
    const [rSes, rBloq, rDisp, ...rFers] = await Promise.all([
      get(`/sessoes/index.php?psicologa_id=${psiId}&data_inicio=${fmtISO(seg)}&data_fim=${fmtISO(sex)}`),
      get(`/bloqueios/index.php?psicologa_id=${psiId}&data_inicio=${fmtISO(seg)}&data_fim=${fmtISO(sex)}`),
      get(`/disponibilidades/index.php?psicologa_id=${psiId}`),
      ...ferPromises,
    ]);
    sessoes          = rSes?.ok   ? rSes.data   : [];
    bloqueios        = rBloq?.ok  ? rBloq.data  : [];
    disponibilidades = rDisp?.ok  ? rDisp.data  : [];
    feriados         = rFers.flatMap(r => r?.ok ? r.data : []);
  } catch (e) {
    console.error('[carregarAgenda]', e);
    sessoes          = sessoes          || [];
    bloqueios        = bloqueios        || [];
    disponibilidades = disponibilidades || [];
    feriados         = feriados         || [];
  }

  renderAgenda(seg);
}

// ---- Render grid ----
// ---- Feriados helpers ----
const FER_COR  = { feriado: '#dc2626', recesso: '#ea580c', ferias: '#2563eb' };
const FER_BG   = { feriado: 'rgba(220,38,38,.07)', recesso: 'rgba(234,88,12,.07)', ferias: 'rgba(37,99,235,.07)' };
function ferHatch(cat) {
  const c = FER_BG[cat] || 'rgba(0,0,0,.05)';
  return `repeating-linear-gradient(-45deg,transparent,transparent 5px,${c} 5px,${c} 10px)`;
}

// Retorna true se o profissional atende no dia da semana (0=Dom) e hora (inteiro)
function horarioDisponivel(diaSemana, hora) {
  if (!disponibilidades.length) return true; // sem dados: tudo branco
  return disponibilidades.some(d => {
    if (parseInt(d.dia_semana) !== diaSemana) return false;
    const [hI, mI] = d.hora_inicio.split(':').map(Number);
    const [hF, mF] = d.hora_fim.split(':').map(Number);
    const minI = hI * 60 + mI;
    const minF = hF * 60 + mF;
    return hora * 60 >= minI && hora * 60 < minF;
  });
}

function renderAgenda(seg) {
  const dias = [];
  for (let i = 0; i < 6; i++) {
    const d = new Date(seg); d.setDate(d.getDate() + i);
    dias.push(d);
  }

  // Build feriados map keyed by YYYY-MM-DD
  const ferMap = {};
  feriados.forEach(f => { if (parseInt(f.ativo)) ferMap[f.data] = f; });

  // Status marcados nos checkboxes
  const statusAtivos = new Set(
    [...document.querySelectorAll('.filter-status:checked')].map(el => el.value)
  );
  const sesoesFiltradas = sessoes.filter(s => {
    const st = s.status;
    if (st === 'cancelada_paciente' || st === 'cancelada_clinica') return statusAtivos.has('cancelada');
    return statusAtivos.has(st);
  });

  // Build session map keyed by YYYY-MM-DD_HH (hora local)
  const sesMap = {};
  sesoesFiltradas.forEach(s => {
    const dt  = parseDT(s.inicio);
    const key = `${fmtISO(dt)}_${dt.getHours()}`;
    if (!sesMap[key]) sesMap[key] = [];
    sesMap[key].push({ tipo: 'sessao', data: s });
  });

  // Map bloqueios into the same grid (cover every hour they span)
  bloqueios.forEach(b => {
    const dtI = parseDT(b.inicio);
    const dtF = parseDT(b.fim);
    for (let h = dtI.getHours(); h <= Math.min(dtF.getHours(), 21); h++) {
      const key = `${fmtISO(dtI)}_${h}`;
      if (!sesMap[key]) sesMap[key] = [];
      if (!sesMap[key].some(e => e.tipo === 'bloqueio' && e.data.id === b.id)) {
        sesMap[key].push({ tipo: 'bloqueio', data: b });
      }
    }
  });

  // Header
  let head = '<tr><th style="min-width:60px;">Hora</th>';
  dias.forEach(d => {
    const hoje   = fmtISO(new Date()) === fmtISO(d);
    const ferDia = ferMap[fmtISO(d)];
    const ferLabel = ferDia
      ? `<div style="font-size:.65rem;font-weight:600;color:${FER_COR[ferDia.categoria]||'#dc2626'};
                     margin-top:.15rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:110px;"
              title="${ferDia.nome}">⚑ ${ferDia.nome}</div>`
      : '';
    const bgStyle = ferDia
      ? `background:${ferHatch(ferDia.categoria)};`
      : hoje ? 'background:var(--primary-light,#f0f4ff);' : '';
    head += `<th style="${bgStyle}">${fmtDia(d)}${ferLabel}</th>`;
  });
  head += '</tr>';
  document.getElementById('agenda-head').innerHTML = head;

  // Body: 7h – 21h
  let body = '';
  for (let h = 7; h <= 21; h++) {
    body += `<tr><td style="color:var(--text-muted);font-size:.8rem;white-space:nowrap;padding:.35rem .5rem;">${String(h).padStart(2,'0')}:00</td>`;
    dias.forEach(d => {
      const key  = `${fmtISO(d)}_${h}`;
      const itens = sesMap[key] || [];
      let cell    = '';
      itens.forEach(item => {
        if (item.tipo === 'bloqueio') {
          const b    = item.data;
          const hI   = new Date(b.inicio).toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'});
          const hF   = new Date(b.fim).toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'});
          cell += `<div style="background:#374151;color:#e5e7eb;border-radius:4px;padding:.2rem .4rem;font-size:.72rem;margin-bottom:.2rem;cursor:pointer;border-left:3px solid #9ca3af;"
                        title="Bloqueio: ${b.motivo || 'sem motivo'}"
                        onclick="verBloqueio(${b.id})">
                     ${hI}–${hF} ${b.motivo ? '· ' + b.motivo : 'Bloqueado'}
                   </div>`;
        } else {
          const s    = item.data;
          const cores = {
            agendada:           '#3b82f6',
            confirmada:         '#22c55e',
            realizada:          '#16a34a',
            falta:              '#ef4444',
            cancelada_paciente: '#9ca3af',
            cancelada_clinica:  '#9ca3af',
            pendente_aprovacao: '#f59e0b',
          };
          const cor  = cores[s.status] || '#9ca3af';
          const hora = new Date(s.inicio).toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'});
          cell += `<div style="background:${cor};color:#fff;border-radius:4px;padding:.2rem .4rem;font-size:.72rem;margin-bottom:.2rem;cursor:pointer;"
                        title="${s.paciente_nome_exibicao || ''} — ${s.tipo_nome || ''}"
                        onclick="verSessao(${s.id})">
                     ${hora} ${s.paciente_nome_tratamento || s.paciente_nome_exibicao || ''}
                   </div>`;
        }
      });
      const ferDiaCell  = ferMap[fmtISO(d)];
      const disponivel  = horarioDisponivel(d.getDay(), h);
      const dataISO     = fmtISO(d);
      // Prioridade: feriado hatch > indisponível cinza > disponível branco
      let cellBg;
      if (ferDiaCell) {
        cellBg = `background:${ferHatch(ferDiaCell.categoria)};`;
      } else if (!disponivel) {
        cellBg = 'background:#f3f4f6;';
      } else {
        cellBg = '';
      }
      const cursorStyle = disponivel && !ferDiaCell ? 'cursor:pointer;' : 'cursor:default;';
      body += `<td style="vertical-align:top;padding:.25rem;min-height:36px;${cursorStyle}${cellBg}"
                   onclick="abrirCelulaVazia(event,'${dataISO}',${h})">${cell}</td>`;
    });
    body += '</tr>';
  }
  document.getElementById('agenda-body').innerHTML = body;
}

let sessaoAtualId = null;
let sessaoAtual   = null;

async function verSessao(id) {
  const r = await get(`/sessoes/item.php?id=${id}`);
  if (!r?.ok) { toast('Erro ao carregar sessão.', 'error'); return; }
  const s = r.data;
  sessaoAtualId = s.id;
  sessaoAtual   = s;

  const dt     = new Date(s.inicio);
  const dtFim  = new Date(s.fim);
  const fmtDt  = dt.toLocaleDateString('pt-BR', {weekday:'long',day:'2-digit',month:'long',year:'numeric',timeZone:'America/Sao_Paulo'});
  const fmtH   = dt.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'});
  const fmtHF  = dtFim.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'});

  document.getElementById('ses-titulo').textContent = `${fmtDt} — ${fmtH}`;

  const pac  = s.paciente;
  const badge = badgeStatus(s.status);
  document.getElementById('ses-corpo').innerHTML = `
    <div style="display:grid;gap:.6rem;font-size:.9rem;">
      <div style="display:flex;justify-content:space-between;align-items:center;">
        <span style="color:var(--text-muted);">Status</span>
        ${badge}
      </div>
      <div style="display:flex;justify-content:space-between;">
        <span style="color:var(--text-muted);">Paciente</span>
        <strong>${pac?.nome_exibicao || '—'}</strong>
      </div>
      <div style="display:flex;justify-content:space-between;">
        <span style="color:var(--text-muted);">Profissional</span>
        <span>${s.psicologa?.nome_exibicao || '—'}</span>
      </div>
      <div style="display:flex;justify-content:space-between;">
        <span style="color:var(--text-muted);">Tipo</span>
        <span>${s.tipo?.nome || '—'}</span>
      </div>
      <div style="display:flex;justify-content:space-between;">
        <span style="color:var(--text-muted);">Horário</span>
        <span>${fmtH} – ${fmtHF}</span>
      </div>
      <div style="display:flex;justify-content:space-between;">
        <span style="color:var(--text-muted);">Modalidade</span>
        <span>${s.modalidade}</span>
      </div>
      ${s.meet_link ? `
      <div style="display:flex;justify-content:space-between;align-items:center;">
        <span style="color:var(--text-muted);">Google Meet</span>
        <a href="${s.meet_link}" target="_blank" class="btn btn-sm btn-outline" style="font-size:.78rem;padding:.25rem .6rem;">
          Abrir Meet
        </a>
      </div>` : ''}
      ${(parseFloat(s.valor_paciente) > 0 || parseFloat(s.valor_terceiro||s.valor_convenio||0) > 0) ? `
      <div style="border-top:1px solid var(--border);margin:.4rem 0;padding-top:.5rem;">
        <div style="font-size:.73rem;font-weight:600;color:var(--text-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.35rem;">Financeiro</div>
        ${parseFloat(s.valor_paciente) > 0 ? `
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--text-muted);">Paciente</span>
          <span>${fmtMoeda(s.valor_paciente)}</span>
        </div>` : ''}
        ${parseFloat(s.valor_terceiro||s.valor_convenio||0) > 0 ? `
        <div style="display:flex;justify-content:space-between;">
          <span style="color:var(--text-muted);">Convênio</span>
          <span>${fmtMoeda(s.valor_terceiro||s.valor_convenio)}</span>
        </div>` : ''}
        <div style="display:flex;justify-content:space-between;font-weight:600;margin-top:.25rem;">
          <span style="color:var(--text-muted);">Total</span>
          <span>${fmtMoeda(parseFloat(s.valor_paciente||0)+parseFloat(s.valor_terceiro||s.valor_convenio||0))}</span>
        </div>
      </div>` : ''}
      ${s.motivo_cancelamento ? `
      <div style="display:flex;justify-content:space-between;">
        <span style="color:var(--text-muted);">Motivo cancel.</span>
        <span>${s.motivo_cancelamento}</span>
      </div>` : ''}
    </div>

    ${(() => {
      // v2: origem='agente'; v1: origem='whatsapp' + criado_por='agente_whatsapp'
      const isAgente    = s.origem === 'agente' || s.criado_por === 'agente_whatsapp';
      const origemLabel = isAgente        ? 'WhatsApp (Agente)'
                        : s.origem === 'painel' ? 'Painel'
                        : (s.origem || '—');
      // v2: criado_por_nome (nome do usuário); v1: criado_por (string)
      const criadoPor   = isAgente        ? 'Agente WhatsApp'
                        : s.criado_por_nome ? s.criado_por_nome
                        : s.criado_por      ? s.criado_por
                        : '—';
      const fone        = s.paciente?.telefone_whatsapp
                        ? `+${s.paciente.cod_pais||'55'} ${s.paciente.telefone_whatsapp}` : '';
      const criadoEm    = s.criado_em
        ? new Date(s.criado_em).toLocaleString('pt-BR', {day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'})
        : '—';
      return `<div style="margin-top:.8rem;padding:.7rem;background:var(--bg-muted,#f8f9fa);border-radius:6px;font-size:.8rem;color:var(--text-muted);">
        <div style="font-weight:600;margin-bottom:.35rem;font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;">Registro de agendamento</div>
        <div style="display:grid;grid-template-columns:auto 1fr;gap:.2rem .6rem;align-items:start;">
          <span>Via</span><span style="color:var(--text);">${origemLabel}${isAgente && fone ? ` — ${fone}` : ''}</span>
          <span>Por</span><span style="color:var(--text);">${criadoPor}</span>
          <span>Em</span><span style="color:var(--text);">${criadoEm}</span>
        </div>
      </div>`;
    })()}`;

  // Botões de ação por status
  const acoes = document.getElementById('ses-acoes');
  const isCancelada = ['cancelada_paciente','cancelada_clinica'].includes(s.status);
  const isEncerrada = ['realizada','falta'].includes(s.status) || isCancelada;

  if (isEncerrada) {
    acoes.innerHTML = `<button class="btn btn-outline" onclick="closeModal('modal-sessao')">Fechar</button>`;
  } else {
    // Linha 1: ações principais  |  Linha 2 (se houver): Cancelar à esquerda + Fechar à direita
    if (['agendada','confirmada'].includes(s.status)) {
      acoes.innerHTML = `
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;width:100%;justify-content:space-between;align-items:center;">
          <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:center;">
            <button class="btn btn-danger" onclick="abrirCancelamento()">Cancelar</button>
            ${s.contrato_id ? `<button class="btn btn-outline" onclick="abrirRemarcarSerie()" style="font-size:.82rem;">Remarcar série</button>` : ''}
          </div>
          <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
            ${s.status === 'agendada' ? `<button class="btn btn-outline" onclick="mudarStatus('confirmada')">Confirmar</button>` : ''}
            <button class="btn btn-outline btn-sm" onclick="abrirFinEdit()" title="Editar valores financeiros" style="font-size:.8rem;">R$ Editar</button>
            <button class="btn btn-primary" onclick="abrirModalRealizada()">Realizada</button>
            <button class="btn btn-outline" onclick="mudarStatus('falta')">Falta</button>
            <button class="btn btn-outline" onclick="closeModal('modal-sessao')">Fechar</button>
          </div>
        </div>`;
    } else {
      acoes.innerHTML = `<button class="btn btn-outline" onclick="closeModal('modal-sessao')">Fechar</button>`;
    }
  }

  openModal('modal-sessao');
}

async function mudarStatus(novoStatus) {
  const r = await put(`/sessoes/item.php?id=${sessaoAtualId}`, { status: novoStatus });
  if (r?.ok) {
    toast('Status atualizado.', 'success');
    closeModal('modal-sessao');
    carregarAgenda();
  } else {
    toast(r?.message || 'Erro.', 'error');
  }
}

function abrirFinEdit() {
  const s = sessaoAtual;
  document.getElementById('fe-vp').value = parseFloat(s?.valor_paciente || 0) > 0
    ? parseFloat(s.valor_paciente).toFixed(2) : '';
  document.getElementById('fe-vt').value = parseFloat(s?.valor_terceiro || s?.valor_convenio || 0) > 0
    ? parseFloat(s.valor_terceiro || s.valor_convenio).toFixed(2) : '';
  document.getElementById('fe-pago-em').value = '';
  document.getElementById('fe-forma').value   = '';
  document.getElementById('fe-aplicar-serie').checked = false;
  const temSerie = !!(s?.contrato_id || s?.serie_id);
  document.getElementById('fe-serie-grupo').style.display = temSerie ? '' : 'none';
  closeModal('modal-sessao');
  openModal('modal-fin-edit');
}

async function salvarFinanceiro() {
  const vp    = document.getElementById('fe-vp').value;
  const vt    = document.getElementById('fe-vt').value;
  const pagoEm = document.getElementById('fe-pago-em').value;
  const forma  = document.getElementById('fe-forma').value;
  const serie  = document.getElementById('fe-aplicar-serie').checked;
  if (vp === '' && vt === '') { toast('Informe ao menos um valor.', 'error'); return; }
  const body = {};
  if (vp !== '')  body.valor_paciente = parseFloat(vp);
  if (vt !== '')  body.valor_terceiro  = parseFloat(vt);
  if (pagoEm)     body.pago_em         = pagoEm;
  if (forma)      body.forma_pagamento = forma;
  if (serie)      body.aplicar_serie   = true;
  const r = await put(`/sessoes/item.php?id=${sessaoAtualId}`, body);
  if (r?.ok) {
    toast('Valores atualizados.' + (serie ? ' Série atualizada.' : ''), 'success');
    closeModal('modal-fin-edit');
    carregarAgenda();
  } else {
    toast(r?.message || 'Erro.', 'error');
  }
}

function abrirModalRealizada() {
  const s = sessaoAtual;
  // Pré-preenche com valores já cadastrados na sessão
  document.getElementById('real-vp').value        = parseFloat(s?.valor_paciente || 0) > 0 ? parseFloat(s.valor_paciente).toFixed(2) : '';
  document.getElementById('real-vt').value        = parseFloat(s?.valor_terceiro || s?.valor_convenio || 0) > 0
    ? parseFloat(s.valor_terceiro || s.valor_convenio).toFixed(2) : '';
  document.getElementById('real-pago-em').value   = new Date().toISOString().slice(0, 10);
  document.getElementById('real-forma').value     = '';
  document.getElementById('real-aplicar-serie').checked = false;

  // Exibe opção de série somente se a sessão pertence a uma série
  const temSerie = !!(s?.contrato_id || s?.serie_id);
  document.getElementById('real-serie-grupo').style.display = temSerie ? '' : 'none';

  closeModal('modal-sessao');
  openModal('modal-realizada');
}

async function confirmarRealizada() {
  const vp    = document.getElementById('real-vp').value;
  const vt    = document.getElementById('real-vt').value;
  const pagoEm = document.getElementById('real-pago-em').value;
  const forma  = document.getElementById('real-forma').value;
  const serie  = document.getElementById('real-aplicar-serie').checked;

  const body = { status: 'realizada' };
  if (vp !== '')    body.valor_paciente = parseFloat(vp);
  if (vt !== '')    body.valor_terceiro = parseFloat(vt);
  if (pagoEm)       body.pago_em = pagoEm;
  if (forma)        body.forma_pagamento = forma;
  if (serie)        body.aplicar_serie = true;

  const r = await put(`/sessoes/item.php?id=${sessaoAtualId}`, body);
  if (r?.ok) {
    toast('Sessão registrada como realizada.' + (serie ? ' Valores replicados na série.' : ''), 'success');
    closeModal('modal-realizada');
    carregarAgenda();
  } else {
    toast(r?.message || 'Erro ao registrar.', 'error');
  }
}

function abrirCancelamento() {
  closeModal('modal-sessao');
  document.getElementById('cancel-motivo').value = '';
  document.getElementById('cancel-serie').checked = false;
  openModal('modal-cancelar');
}

async function confirmarCancelamento() {
  const tipo   = document.getElementById('cancel-tipo').value;
  const motivo = document.getElementById('cancel-motivo').value.trim();
  const serie  = document.getElementById('cancel-serie').checked;
  const body   = { status: tipo };
  if (motivo) body.motivo_cancelamento = motivo;
  if (serie)  body.cancelar_serie = true;
  const r = await put(`/sessoes/item.php?id=${sessaoAtualId}`, body);
  if (r?.ok) {
    const extra = r.data?._serie_canceladas;
    const msg = extra > 0
      ? `Sessão cancelada · mais ${extra} sessão(ões) futura(s) da série cancelada(s).`
      : 'Sessão cancelada.';
    toast(msg, 'success');
    closeModal('modal-cancelar');
    carregarAgenda();
  } else {
    toast(r?.message || 'Erro.', 'error');
  }
}

function abrirRemarcarSerie() {
  closeModal('modal-sessao');
  if (sessaoAtual?.inicio) {
    const dt = new Date(sessaoAtual.inicio);
    const hh = dt.toLocaleTimeString('pt-BR', {hour:'2-digit', minute:'2-digit', timeZone:'America/Sao_Paulo', hour12: false});
    document.getElementById('rem-hora').value = hh;
  }
  document.getElementById('rem-mover-dia').checked = false;
  document.getElementById('rem-dia-grupo').style.display = 'none';
  openModal('modal-remarcar-serie');
}

function toggleRemMoverDia() {
  document.getElementById('rem-dia-grupo').style.display =
    document.getElementById('rem-mover-dia').checked ? '' : 'none';
}

async function confirmarRemarcarSerie() {
  const hora = document.getElementById('rem-hora').value;
  if (!hora) { toast('Informe a nova hora.', 'error'); return; }
  const body = { remarcar_serie: true, nova_hora: hora };
  if (document.getElementById('rem-mover-dia').checked) {
    body.novo_dia_semana = parseInt(document.getElementById('rem-dia-semana').value, 10);
  }
  const r = await put(`/sessoes/item.php?id=${sessaoAtualId}`, body);
  if (r?.ok) {
    const remarcadas = r.data?._serie_remarcadas ?? 0;
    const conflitos  = r.data?._serie_conflitos  ?? 0;
    let msg = `${remarcadas} sessão(ões) remarcada(s).`;
    if (conflitos > 0) msg += ` ${conflitos} com conflito (mantida(s) no horário original).`;
    toast(msg, 'success');
    closeModal('modal-remarcar-serie');
    carregarAgenda();
  } else {
    toast(r?.message || 'Erro.', 'error');
  }
}

// ---- Navigation ----
document.getElementById('btn-semana-ant').addEventListener('click', () => {
  semanaOffset--;
  atualizarLabelSemana();
  carregarAgenda();
});
document.getElementById('btn-semana-prox').addEventListener('click', () => {
  semanaOffset++;
  atualizarLabelSemana();
  carregarAgenda();
});

// Filtros de status — re-renderiza sem nova chamada à API
document.querySelectorAll('.filter-status').forEach(el =>
  el.addEventListener('change', () => renderAgenda(getSegunda(semanaOffset)))
);

// ---- Select psicóloga ----
function atualizarModalidades(id) {
  const psi = psicologasMap[String(id)];
  const sel = document.getElementById('ag-modalidade');
  if (!sel) return;
  // Sem profissional selecionado → exibe ambas
  const online     = !psi || psi.atende_online     == 1;
  const presencial = !psi || psi.atende_presencial == 1;
  sel.innerHTML = '';
  if (presencial) sel.innerHTML += '<option value="presencial">Presencial</option>';
  if (online)     sel.innerHTML += '<option value="online">Online</option>';
  // Fallback: se o profissional não tiver nenhuma modalidade cadastrada, exibe ambas
  if (sel.options.length === 0) {
    sel.innerHTML = '<option value="presencial">Presencial</option><option value="online">Online</option>';
  }
  // Quando só uma modalidade disponível: desabilita o select (sem escolha a fazer)
  sel.disabled = psi && sel.options.length === 1;
}

document.getElementById('ag-psicologa_id').addEventListener('change', (e) => {
  atualizarModalidades(e.target.value);
});

// Quando tipo é selecionado com pendingHora ativo: busca slots e auto-seleciona a hora clicada
document.getElementById('ag-tipo_id').addEventListener('change', () => {
  if (pendingHora === null) return;
  if (!document.getElementById('ag-psicologa_id').value) return;
  buscarSlots(false).then(() => selecionarSlotPorHora(pendingHora));
});

async function carregarPsicologas() {
  const r = await get('/psicologas/index.php?ativo=1');
  if (!r?.ok) return;
  const sel1 = document.getElementById('sel-psicologa');
  const sel2 = document.getElementById('ag-psicologa_id');
  const sel3 = document.getElementById('bloq-psicologa_id');
  r.data.forEach(p => {
    psicologasMap[String(p.id)] = p;
    sel1.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
    sel2.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
    sel3.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
  });
  // Auto-select: perfil psicologa OU única profissional cadastrada
  const user = Auth.user;
  if (user?.perfil === 'psicologa' && user?.psicologa_id) {
    sel1.value = user.psicologa_id;
    sel2.value = user.psicologa_id;
    psiId = String(user.psicologa_id);
    carregarAgenda();
  } else if (r.data.length === 1) {
    sel1.value = r.data[0].id;
    sel2.value = r.data[0].id;
    sel3.value = r.data[0].id;
    psiId = String(r.data[0].id);
    carregarAgenda();
  }
}

document.getElementById('sel-psicologa').addEventListener('change', (e) => {
  psiId = e.target.value;
  document.getElementById('ag-psicologa_id').value = psiId;
  carregarAgenda();
});

// ---- Tipos ----
async function carregarTipos() {
  const r = await get('/tipos/index.php?ativo=1');
  if (!r?.ok) return;
  const sel = document.getElementById('ag-tipo_id');
  r.data.forEach(t => {
    sel.innerHTML += `<option value="${t.id}" data-dur="${t.duracao_min}">${t.nome} (${t.duracao_min}min)</option>`;
  });
}

// ---- Recorrência ----
function toggleRecorrencia() {
  const box = document.getElementById('ag-recorrencia-box');
  const on  = document.getElementById('ag-recorrente').checked;
  box.style.display = on ? '' : 'none';
  if (on && !document.getElementById('ag-data-fim-recorr').value) {
    const d = new Date();
    d.setMonth(d.getMonth() + 3);
    document.getElementById('ag-data-fim-recorr').value = d.toISOString().slice(0, 10);
  }
}
function toggleSegundoDia() {
  const freq = document.getElementById('ag-freq').value;
  document.getElementById('ag-segundo-dia-box').style.display =
    freq === '2x_semana' ? '' : 'none';
}

// ---- Patient search ----
let pacTimer   = null;
let pacResults = []; // guarda lista para pre-fill de convenio
document.getElementById('ag-pac-search').addEventListener('input', (e) => {
  clearTimeout(pacTimer);
  const q = e.target.value;
  if (q.length < 2) { document.getElementById('ag-pac-results').style.display = 'none'; return; }
  pacTimer = setTimeout(async () => {
    const r = await get(`/pacientes/index.php?q=${encodeURIComponent(q)}&ativo=1`);
    if (!r?.ok) return;
    pacResults = r.data;
    const div = document.getElementById('ag-pac-results');
    if (!r.data.length) { div.style.display = 'none'; return; }
    div.innerHTML = r.data.slice(0,8).map(p =>
      `<div style="padding:.4rem .75rem;cursor:pointer;" onmousedown="selecionarPac(${p.id},'${(p.nome_exibicao||'').replace(/'/g,"\\'")}')">
         ${p.nome_exibicao} — <span style="color:var(--text-muted);font-size:.88rem;">${fmtTelefone(p.telefone_whatsapp)}</span>
       </div>`
    ).join('');
    div.style.display = 'block';
  }, 250);
});

function selecionarPac(id, nome) {
  document.getElementById('ag-paciente_id').value  = id;
  document.getElementById('ag-pac-search').value   = nome;
  document.getElementById('ag-pac-selected').textContent = `Paciente: ${nome}`;
  document.getElementById('ag-pac-results').style.display = 'none';

  // Pré-preenche convênio padrão do paciente
  const pac = pacResults.find(p => p.id === id);
  const selConv = document.getElementById('ag-convenio_id');
  const hintConv = document.getElementById('ag-convenio-hint');
  if (pac?.convenio_id) {
    selConv.value = pac.convenio_id;
    hintConv.textContent = `Convênio padrão do paciente: ${pac.convenio_nome || pac.convenio_id}`;
    hintConv.style.display = '';
  } else {
    selConv.value = '';
    hintConv.style.display = 'none';
  }
}

// ---- Buscar slots ----
async function buscarSlots(manual = true) {
  if (manual) pendingHora = null; // clique manual cancela auto-seleção
  const psi  = document.getElementById('ag-psicologa_id').value;
  const tipo = document.getElementById('ag-tipo_id').value;
  const mod  = document.getElementById('ag-modalidade').value;
  const data = document.getElementById('ag-data').value;
  if (!psi || !tipo || !mod || !data) {
    toast('Preencha profissional, tipo, modalidade e data.', 'error'); return;
  }
  const r = await get(`/disponibilidade/horarios.php?psicologa_id=${psi}&tipo_id=${tipo}&modalidade=${mod}&data_inicio=${data}&data_fim=${data}&max=200`);
  const div = document.getElementById('ag-slots');
  if (!r?.ok || !r.data.length) {
    div.innerHTML = '<span style="color:var(--text-muted);font-size:.85rem;">Nenhum horário disponível para esta data.</span>';
    return;
  }
  div.innerHTML = r.data.map(s => {
    const h = new Date(s.inicio).toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit',timeZone:'America/Sao_Paulo'});
    return `<button type="button" class="btn btn-sm btn-outline slot-btn" data-inicio="${s.inicio}">${h}</button>`;
  }).join('');
  div.querySelectorAll('.slot-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      div.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('btn-primary'));
      btn.classList.add('btn-primary');
      btn.classList.remove('btn-outline');
      document.getElementById('ag-inicio').value = btn.dataset.inicio;
      document.getElementById('btn-confirmar-ag').disabled = false;
    });
  });
}

// ---- Submit ----
async function enviarAgendamento(forcar = false) {
  const pacId  = document.getElementById('ag-paciente_id').value;
  const psi    = document.getElementById('ag-psicologa_id').value;
  const tipo   = document.getElementById('ag-tipo_id').value;
  const mod    = document.getElementById('ag-modalidade').value;
  const inicio = document.getElementById('ag-inicio').value;
  if (!pacId || !psi || !tipo || !mod || !inicio) {
    toast('Preencha todos os campos e selecione um horário.', 'error'); return;
  }

  const convId   = document.getElementById('ag-convenio_id').value;
  const agVp     = document.getElementById('ag-valor-pac').value;
  const agVt     = document.getElementById('ag-valor-conv').value;
  const body = {
    paciente_id:  parseInt(pacId),
    psicologa_id: parseInt(psi),
    tipo_id:      parseInt(tipo),
    modalidade:   mod,
    inicio,
    origem: 'painel',
  };
  if (convId) body.convenio_id = parseInt(convId);
  if (agVp !== '') body.valor_paciente = parseFloat(agVp);
  if (agVt !== '') body.valor_terceiro  = parseFloat(agVt);
  if (forcar) body.forcar = true;

  // Recorrência
  const recorrente = document.getElementById('ag-recorrente').checked;
  if (recorrente) {
    const dataFim = document.getElementById('ag-data-fim-recorr').value;
    if (!dataFim) { toast('Informe a data de encerramento da série.', 'error'); return; }
    const freq = document.getElementById('ag-freq').value;
    body.recorrencia = { tipo: freq, data_fim: dataFim };
    if (freq === '2x_semana') {
      body.recorrencia.segundo_dia = parseInt(document.getElementById('ag-segundo-dia').value);
    }
  }

  const r = await post('/sessoes/index.php', body);

  if (r?.ok) {
    const rec = r.data?._recorrencia;
    const msg = rec
      ? `${rec.total} sessão(ões) agendada(s)${rec.conflitos ? ` · ${rec.conflitos} conflito(s) ignorado(s)` : ''}${rec.feriados ? ` · ${rec.feriados} feriado(s) pulado(s)` : ''}.`
      : 'Sessão agendada com sucesso!';
    toast(msg, 'success');
    closeModal('modal-agendar');
    document.getElementById('form-agendar').reset();
    document.getElementById('ag-pac-selected').textContent = '';
    document.getElementById('ag-paciente_id').value = '';
    document.getElementById('ag-slots').innerHTML = '<span style="color:var(--text-muted);font-size:.85rem;">Preencha os campos acima e clique em "Buscar horários"</span>';
    document.getElementById('btn-confirmar-ag').disabled = true;
    psiId = psi;
    document.getElementById('sel-psicologa').value = psi;
    carregarAgenda();
    return;
  }

  // Conflito de horário — oferecer override apenas para humanos
  if (r?.status === 409 || r?.message?.includes('Conflito')) {
    const perfil = Auth.user?.perfil;
    if (!['admin', 'recepcao'].includes(perfil)) {
      toast(r.message || 'Conflito de horário.', 'error');
      return;
    }
    const confirmar = await confirmarDialog(
      'Conflito de horário',
      `<p>${r.message || 'Já existe uma sessão neste horário.'}</p>
       <p style="margin-top:.5rem;color:var(--text-muted);font-size:.875rem;">
         Deseja agendar mesmo assim? O profissional ficará com duas sessões simultâneas.
       </p>`,
      'Agendar assim mesmo',
      'btn-warning'
    );
    if (confirmar) await enviarAgendamento(true);
    return;
  }

  toast(r?.message || 'Erro ao agendar', 'error');
}

document.getElementById('form-agendar').addEventListener('submit', (e) => {
  e.preventDefault();
  enviarAgendamento();
});

// Hora pré-selecionada ao abrir o modal via clique na grade
let pendingHora = null;

// Clique em célula vazia da grade — ignora cliques em sessão/bloqueio e horários indisponíveis
function abrirCelulaVazia(e, data, hora) {
  if (e.target.closest('[onclick^="verSessao"]') || e.target.closest('[onclick^="verBloqueio"]')) return;
  const dia = new Date(data + 'T00:00:00').getDay();
  if (!horarioDisponivel(dia, hora)) return;
  abrirModalAgendar(data, hora);
}

function abrirModalAgendar(data, hora) {
  pendingHora = (hora !== undefined) ? hora : null;
  document.getElementById('form-agendar').reset();
  document.getElementById('ag-pac-selected').textContent = '';
  document.getElementById('ag-paciente_id').value = '';
  document.getElementById('ag-convenio-hint').style.display = 'none';
  document.getElementById('ag-valor-pac').value = '';
  document.getElementById('ag-valor-conv').value = '';
  document.getElementById('ag-slots').innerHTML = '<span style="color:var(--text-muted);font-size:.85rem;">Preencha os campos acima e clique em "Buscar horários"</span>';
  document.getElementById('btn-confirmar-ag').disabled = true;
  if (psiId) document.getElementById('ag-psicologa_id').value = psiId;
  atualizarModalidades(document.getElementById('ag-psicologa_id').value);
  // Data: usa a clicada ou hoje
  document.getElementById('ag-data').value = data || fmtISO(new Date());
  // Reset recorrência
  document.getElementById('ag-recorrente').checked = false;
  document.getElementById('ag-recorrencia-box').style.display = 'none';
  document.getElementById('ag-data-fim-recorr').value = '';
  document.getElementById('ag-freq').value = 'semanal';
  document.getElementById('ag-segundo-dia-box').style.display = 'none';
  openModal('modal-agendar');
}

// Seleciona automaticamente o slot que corresponde à hora clicada (se disponível)
function selecionarSlotPorHora(hora) {
  const hPad = String(hora).padStart(2, '0');
  const btns = document.querySelectorAll('#ag-slots .slot-btn');
  for (const btn of btns) {
    const ini = btn.dataset.inicio || '';
    const hSlot = new Date(ini).toLocaleTimeString('pt-BR', {hour:'2-digit', minute:'2-digit', timeZone:'America/Sao_Paulo'});
    if (hSlot.startsWith(hPad + ':')) {
      btn.click();
      break;
    }
  }
}

// ---- Bloqueios ----
function abrirModalBloqueio() {
  document.getElementById('bloq-id').value          = '';
  document.getElementById('bloq-motivo').value       = '';
  document.getElementById('bloq-titulo').textContent = 'Bloquear Horário';
  document.getElementById('btn-excluir-bloq').style.display = 'none';
  document.getElementById('btn-salvar-bloq').style.display  = 'inline-flex';

  // Default: hoje 09:00 → 10:00
  const hoje = new Date();
  const pad  = n => String(n).padStart(2,'0');
  const base = `${hoje.getFullYear()}-${pad(hoje.getMonth()+1)}-${pad(hoje.getDate())}`;
  document.getElementById('bloq-inicio').value = `${base}T09:00`;
  document.getElementById('bloq-fim').value    = `${base}T10:00`;
  if (psiId) document.getElementById('bloq-psicologa_id').value = psiId;
  openModal('modal-bloqueio');
}

async function verBloqueio(id) {
  const r = await get(`/bloqueios/item.php?id=${id}`);
  if (!r?.ok) { toast('Erro ao carregar bloqueio.', 'error'); return; }
  const b = r.data;
  document.getElementById('bloq-id').value          = b.id;
  document.getElementById('bloq-psicologa_id').value = b.psicologa_id || '';
  document.getElementById('bloq-inicio').value       = b.inicio.replace(' ','T').slice(0,16);
  document.getElementById('bloq-fim').value          = b.fim.replace(' ','T').slice(0,16);
  document.getElementById('bloq-motivo').value       = b.motivo || '';
  document.getElementById('bloq-titulo').textContent = 'Editar Bloqueio';
  document.getElementById('btn-excluir-bloq').style.display = 'inline-flex';
  document.getElementById('btn-salvar-bloq').style.display  = 'inline-flex';
  openModal('modal-bloqueio');
}

async function excluirBloqueio() {
  const id = document.getElementById('bloq-id').value;
  const ok = await confirmarExclusao('Remover Bloqueio', '<p>Deseja remover este bloqueio de horário?</p>');
  if (!ok) return;
  const r = await del(`/bloqueios/item.php?id=${id}`);
  if (r?.ok) {
    toast('Bloqueio removido.', 'success');
    closeModal('modal-bloqueio');
    carregarAgenda();
  } else {
    toast(r?.message || 'Erro ao remover.', 'error');
  }
}

document.getElementById('form-bloqueio').addEventListener('submit', async (e) => {
  e.preventDefault();
  const id      = document.getElementById('bloq-id').value;
  const psiSel  = document.getElementById('bloq-psicologa_id').value;
  const inicio  = document.getElementById('bloq-inicio').value;
  const fim     = document.getElementById('bloq-fim').value;
  const motivo  = document.getElementById('bloq-motivo').value.trim();
  if (!psiSel || !inicio || !fim) { toast('Preencha profissional, início e fim.', 'error'); return; }
  if (inicio >= fim) { toast('O fim deve ser depois do início.', 'error'); return; }

  const body = { psicologa_id: parseInt(psiSel), inicio, fim };
  if (motivo) body.motivo = motivo;

  const r = id
    ? await put(`/bloqueios/item.php?id=${id}`, body)
    : await post('/bloqueios/index.php', body);
  if (r?.ok) {
    toast(id ? 'Bloqueio atualizado.' : 'Bloqueio criado.', 'success');
    closeModal('modal-bloqueio');
    carregarAgenda();
  } else {
    toast(r?.message || 'Erro ao salvar.', 'error');
  }
});

// ---- Convênios ----
async function carregarConveniosAgenda() {
  const r = await get('/convenios/index.php?ativo=1');
  if (!r?.ok) return;
  const sel = document.getElementById('ag-convenio_id');
  r.data.forEach(c => {
    sel.innerHTML += `<option value="${c.id}">${c.nome}</option>`;
  });
}

// ---- Init ----
atualizarLabelSemana();
carregarPsicologas();
carregarTipos();
carregarConveniosAgenda();
JS;
include __DIR__ . '/../components/layout_end.php';
?>
