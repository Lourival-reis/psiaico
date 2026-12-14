<?php
$titulo       = 'Prontuário';
$pagina_atual = 'prontuario';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title" id="pront-titulo">Prontuário</h1>
    <p class="page-sub" id="pront-sub">Registros clínicos do paciente</p>
  </div>
  <button class="btn btn-primary" onclick="abrirModalNovo()">+ Nova entrada</button>
</div>

<div class="card">
  <div class="table-wrapper">
    <table class="table">
      <thead>
        <tr>
          <th style="width:150px;">Data/Hora</th>
          <th style="width:160px;">Profissional</th>
          <th>Registro</th>
          <th style="width:80px;"></th>
        </tr>
      </thead>
      <tbody id="tbody-pront">
        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);">Carregando…</td></tr>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal nova entrada / edição -->
<div class="modal-overlay" id="modal-pront">
  <div class="modal" style="max-width:640px;">
    <div class="modal-header">
      <h2 class="modal-title" id="modal-pront-title">Nova Entrada</h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-pront')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="pront-id">

      <!-- Área de áudio -->
      <div class="card" style="margin-bottom:1rem;background:var(--bg-secondary);">
        <div class="card-header" style="border-bottom:0;padding-bottom:.5rem;">
          <span class="card-title" style="font-size:.9rem;">Transcrição por áudio</span>
        </div>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;padding:0 1rem 1rem;">
          <!-- Upload de arquivo -->
          <label class="btn btn-outline" style="cursor:pointer;font-size:.85rem;" title="Enviar arquivo de áudio (MP3, MP4, WAV, OGG, WebM)">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.4rem;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
            Enviar arquivo
            <input type="file" id="audio-file" accept=".mp3,.mp4,.m4a,.wav,.webm,.ogg,.opus" style="display:none;" onchange="transceverArquivo(this)">
          </label>

          <!-- Gravar no navegador -->
          <button type="button" class="btn btn-outline" id="btn-gravar" onclick="toggleGravacao()" style="font-size:.85rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.4rem;"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="3" fill="currentColor"/></svg>
            Gravar
          </button>

          <span id="audio-status" style="font-size:.82rem;color:var(--text-secondary);"></span>
        </div>
      </div>

      <!-- Profissional (só admin) -->
      <div class="form-group" id="grp-psicologa" style="display:none;">
        <label class="form-label">Profissional</label>
        <select class="form-control" id="pront-psicologa_id">
          <option value="">— Selecione —</option>
        </select>
      </div>

      <!-- Texto transcrito / digitado -->
      <div class="form-group">
        <label class="form-label">Registro <span style="color:var(--text-muted);font-weight:400;">(edite após transcrição ou escreva diretamente)</span></label>
        <textarea class="form-control" id="pront-texto" rows="10"
                  style="resize:vertical;font-size:.88rem;line-height:1.6;"
                  placeholder="O texto transcrito aparecerá aqui. Você pode editar antes de salvar."></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-ghost" onclick="closeModal('modal-pront')">Cancelar</button>
      <button type="button" class="btn btn-primary" id="btn-salvar-pront" onclick="salvarPront()">Salvar</button>
    </div>
  </div>
</div>

<!-- Modal visualizar -->
<div class="modal-overlay" id="modal-ver-pront">
  <div class="modal" style="max-width:680px;">
    <div class="modal-header">
      <div>
        <h2 class="modal-title">Registro</h2>
        <small id="ver-pront-meta" style="color:var(--text-muted);font-size:.78rem;"></small>
      </div>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-ver-pront')">✕</button>
    </div>
    <div class="modal-body">
      <p id="ver-pront-texto" style="white-space:pre-wrap;line-height:1.75;font-size:.9rem;"></p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" id="btn-editar-pront" onclick="editarPront()">Editar</button>
      <button type="button" class="btn btn-ghost" onclick="closeModal('modal-ver-pront')">Fechar</button>
    </div>
  </div>
</div>

<?php
$inline_js = <<<'JS'
// ---- Estado ----
const params         = new URLSearchParams(location.search);
const pacienteId     = parseInt(params.get('paciente_id') || '0');
const pacNome        = decodeURIComponent(params.get('nome') || 'Paciente');
const psiVinculadoId = parseInt(params.get('psicologa_id') || '0'); // passado na URL
let   registros      = [];
let   verAtual       = null;
let   mediaRec       = null;
let   gravando       = false;
let   chunksAudio    = [];

if (!pacienteId) {
  document.getElementById('tbody-pront').innerHTML =
    '<tr><td colspan="4" style="text-align:center;color:var(--danger);">Paciente não especificado.</td></tr>';
} else {
  document.getElementById('pront-titulo').textContent = 'Prontuário — ' + pacNome;
  document.getElementById('pront-sub').textContent    = 'Registros clínicos';
  carregar();
  inicializarPerfil();
}

async function inicializarPerfil() {
  const perfil = Auth.user?.perfil;
  if (perfil !== 'admin') return; // psicóloga não precisa do select

  // Carrega profissionais e mostra o select
  const r = await get('/psicologas/index.php?ativo=1');
  if (!r?.ok) return;
  const sel = document.getElementById('pront-psicologa_id');
  r.data.forEach(p => {
    sel.innerHTML += `<option value="${p.id}">${p.nome_exibicao}</option>`;
  });
  // Pré-seleciona o profissional vinculado ao paciente (vindo da URL)
  if (psiVinculadoId) sel.value = psiVinculadoId;
  document.getElementById('grp-psicologa').style.display = '';
}

// ---- Listar ----
async function carregar() {
  const r = await get('/prontuarios/index.php?paciente_id=' + pacienteId);
  if (!r?.ok) { toast('Erro ao carregar prontuário.', 'error'); return; }
  registros = r.data;
  renderTabela(registros);
}

function renderTabela(lista) {
  const tb = document.getElementById('tbody-pront');
  if (!lista.length) {
    tb.innerHTML = '<tr><td colspan="4" style="text-align:center;color:var(--text-muted);">Nenhum registro ainda.</td></tr>';
    return;
  }
  tb.innerHTML = lista.map(r => {
    const dt     = new Date(r.criado_em);
    const dtFmt  = dt.toLocaleDateString('pt-BR') + ' ' + dt.toLocaleTimeString('pt-BR', {hour:'2-digit',minute:'2-digit'});
    const trecho = r.texto.length > 120 ? r.texto.substring(0,120) + '…' : r.texto;
    return `<tr style="cursor:pointer;" onclick="verRegistro(${r.id})">
      <td style="white-space:nowrap;">${dtFmt}</td>
      <td>${r.psicologa_nome}</td>
      <td style="font-size:.85rem;color:var(--text-secondary);">${trecho}</td>
      <td>
        <button class="btn btn-sm btn-outline" onclick="event.stopPropagation();prepararEdicao(${r.id})">Editar</button>
      </td>
    </tr>`;
  }).join('');
}

// ---- Ver ----
function verRegistro(id) {
  verAtual = registros.find(r => r.id === id);
  if (!verAtual) return;
  const dt = new Date(verAtual.criado_em);
  document.getElementById('ver-pront-meta').textContent =
    dt.toLocaleDateString('pt-BR') + ' ' + dt.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'}) +
    ' — ' + verAtual.psicologa_nome;
  document.getElementById('ver-pront-texto').textContent = verAtual.texto;
  openModal('modal-ver-pront');
}

function editarPront() {
  if (!verAtual) return;
  closeModal('modal-ver-pront');
  prepararEdicao(verAtual.id);
}

// ---- Nova entrada ----
function abrirModalNovo() {
  document.getElementById('pront-id').value      = '';
  document.getElementById('pront-texto').value   = '';
  document.getElementById('audio-status').textContent = '';
  document.getElementById('modal-pront-title').textContent = 'Nova Entrada';
  if (document.getElementById('audio-file')) document.getElementById('audio-file').value = '';
  pararGravacao(false);
  openModal('modal-pront');
}

function prepararEdicao(id) {
  const reg = registros.find(r => r.id === id);
  if (!reg) return;
  document.getElementById('pront-id').value      = reg.id;
  document.getElementById('pront-texto').value   = reg.texto;
  document.getElementById('audio-status').textContent = '';
  document.getElementById('modal-pront-title').textContent = 'Editar Registro';
  pararGravacao(false);
  openModal('modal-pront');
}

// ---- Salvar ----
async function salvarPront() {
  const id    = document.getElementById('pront-id').value;
  const texto = document.getElementById('pront-texto').value.trim();
  if (!texto) { toast('O texto não pode estar vazio.', 'error'); return; }

  const btn = document.getElementById('btn-salvar-pront');
  btn.disabled = true;

  const body = { paciente_id: pacienteId, texto };
  const selPsi = document.getElementById('pront-psicologa_id');
  if (selPsi && selPsi.value) body.psicologa_id = parseInt(selPsi.value);

  const r = id
    ? await put('/prontuarios/item.php?id=' + id, { texto })
    : await post('/prontuarios/index.php', body);

  btn.disabled = false;
  if (r?.ok) {
    toast(id ? 'Registro atualizado.' : 'Registro salvo.', 'success');
    closeModal('modal-pront');
    carregar();
  } else {
    toast(r?.message || 'Erro ao salvar.', 'error');
  }
}

// ---- Transcrição: upload de arquivo ----
async function transceverArquivo(input) {
  const file = input.files[0];
  if (!file) return;
  setAudioStatus('Transcrevendo… ⏳', false);

  const fd = new FormData();
  fd.append('audio', file);

  try {
    const r = await fetch(window.APP_BASE + '/api/prontuarios/transcrever.php', {
      method: 'POST',
      headers: { Authorization: 'Bearer ' + Auth.token },
      body: fd,
    });
    const data = await r.json();
    if (data.ok) {
      const atual = document.getElementById('pront-texto').value.trim();
      document.getElementById('pront-texto').value = atual ? atual + '\n\n' + data.data.texto : data.data.texto;
      setAudioStatus('Transcrição concluída ✓', false);
    } else {
      setAudioStatus('Erro: ' + (data.message || 'falha na transcrição'), true);
    }
  } catch(e) {
    setAudioStatus('Erro de conexão.', true);
  }
  input.value = '';
}

// ---- Transcrição: gravação no navegador ----
async function toggleGravacao() {
  if (gravando) {
    pararGravacao(true);
  } else {
    iniciarGravacao();
  }
}

async function iniciarGravacao() {
  try {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    chunksAudio  = [];
    mediaRec     = new MediaRecorder(stream);
    mediaRec.ondataavailable = e => { if (e.data.size > 0) chunksAudio.push(e.data); };
    mediaRec.onstop = async () => {
      stream.getTracks().forEach(t => t.stop());
      await _transcreverBlob(new Blob(chunksAudio, { type: 'audio/webm' }), 'gravacao.webm');
    };
    mediaRec.start();
    gravando = true;
    const btn = document.getElementById('btn-gravar');
    btn.style.background   = 'var(--danger)';
    btn.style.color        = '#fff';
    btn.style.borderColor  = 'var(--danger)';
    btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" stroke="none" style="margin-right:.4rem;"><rect x="6" y="6" width="12" height="12" rx="2"/></svg> Parar';
    setAudioStatus('Gravando… 🔴', false);
  } catch(e) {
    toast('Não foi possível acessar o microfone.', 'error');
  }
}

function pararGravacao(transcrever = true) {
  if (mediaRec && gravando) {
    if (transcrever) mediaRec.stop();
    else { mediaRec.stream?.getTracks().forEach(t => t.stop()); }
  }
  gravando = false;
  mediaRec = null;
  const btn = document.getElementById('btn-gravar');
  btn.style.background  = '';
  btn.style.color       = '';
  btn.style.borderColor = '';
  btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.4rem;"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="3" fill="currentColor"/></svg> Gravar';
  if (!transcrever) setAudioStatus('', false);
}

async function _transcreverBlob(blob, nomeArquivo) {
  setAudioStatus('Transcrevendo… ⏳', false);
  const fd = new FormData();
  fd.append('audio', blob, nomeArquivo);
  try {
    const r    = await fetch(window.APP_BASE + '/api/prontuarios/transcrever.php', {
      method: 'POST',
      headers: { Authorization: 'Bearer ' + Auth.token },
      body: fd,
    });
    const data = await r.json();
    if (data.ok) {
      const atual = document.getElementById('pront-texto').value.trim();
      document.getElementById('pront-texto').value = atual ? atual + '\n\n' + data.data.texto : data.data.texto;
      setAudioStatus('Transcrição concluída ✓', false);
    } else {
      setAudioStatus('Erro: ' + (data.message || 'falha na transcrição'), true);
    }
  } catch(e) {
    setAudioStatus('Erro de conexão.', true);
  }
}

function setAudioStatus(msg, erro) {
  const el = document.getElementById('audio-status');
  el.textContent = msg;
  el.style.color = erro ? 'var(--danger)' : 'var(--text-secondary)';
}
JS;
include __DIR__ . '/../components/layout_end.php';
?>
