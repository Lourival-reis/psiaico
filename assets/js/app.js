// PsiAiCo — app.js

const API = (window.APP_BASE || '') + '/api';

// ── Token JWT ──────────────────────────────────────────────
const Auth = {
  get token() { return localStorage.getItem('psiaico_token'); },
  get user()  { return JSON.parse(localStorage.getItem('psiaico_user') || 'null'); },
  set(token, user) {
    localStorage.setItem('psiaico_token', token);
    localStorage.setItem('psiaico_user',  JSON.stringify(user));
  },
  clear() {
    localStorage.removeItem('psiaico_token');
    localStorage.removeItem('psiaico_user');
  },
  isLoggedIn() { return !!this.token; },
};

// ── HTTP helper ────────────────────────────────────────────
async function api(method, path, body = null) {
  const opts = {
    method,
    headers: { 'Content-Type': 'application/json' },
  };
  if (Auth.token) opts.headers['Authorization'] = 'Bearer ' + Auth.token;
  if (body)       opts.body = JSON.stringify(body);

  const res  = await fetch(API + path, opts);
  const data = await res.json().catch(() => ({}));

  if (res.status === 401) {
    Auth.clear();
    window.location.href = (window.APP_BASE || '') + '/pages/login.php';
    return;
  }
  return data;
}

const get    = (p)    => api('GET',    p);
const post   = (p, b) => api('POST',   p, b);
const put    = (p, b) => api('PUT',    p, b);
const del    = (p)    => api('DELETE', p);

// ── Toast ──────────────────────────────────────────────────
function toast(msg, type = 'default', duration = 3000) {
  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    document.body.appendChild(container);
  }
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = `<span>${msg}</span>`;
  container.appendChild(el);
  setTimeout(() => el.remove(), duration);
}

// ── Modal ──────────────────────────────────────────────────
function openModal(id) {
  document.getElementById(id)?.classList.add('open');
}
function closeModal(id) {
  document.getElementById(id)?.classList.remove('open');
}

// Fechar modal clicando fora
document.addEventListener('click', (e) => {
  if (e.target.classList.contains('modal-overlay')) {
    e.target.classList.remove('open');
  }
});

// Teclado: Escape fecha o modal aberto; Backspace fora de input não navega de volta
document.addEventListener('keydown', (e) => {
  const modalAberto = document.querySelector('.modal-overlay.open');
  if (!modalAberto) return;

  if (e.key === 'Escape') {
    modalAberto.classList.remove('open');
    return;
  }

  // Backspace fora de campo editável: bloqueia navegação do browser
  if (e.key === 'Backspace') {
    const tag = document.activeElement?.tagName;
    const editavel = ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)
                  || document.activeElement?.isContentEditable;
    if (!editavel) e.preventDefault();
  }
});

// ── Sidebar mobile ─────────────────────────────────────────
function toggleSidebar() {
  document.querySelector('.sidebar')?.classList.toggle('open');
}

// ── Marcar item ativo no menu ──────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const path = window.location.pathname;
  document.querySelectorAll('.nav-item[href]').forEach(el => {
    if (path.includes(el.getAttribute('href'))) {
      el.classList.add('active');
    }
  });
});

// ── Helpers de formulário ──────────────────────────────────
function getFormData(formEl) {
  const fd = new FormData(formEl);
  const obj = {};
  for (const [k, v] of fd.entries()) {
    obj[k] = v;
  }
  // checkboxes desmarcados não aparecem no FormData
  formEl.querySelectorAll('input[type=checkbox]').forEach(cb => {
    if (!fd.has(cb.name)) obj[cb.name] = false;
    else obj[cb.name] = true;
  });
  return obj;
}

function setFormErrors(errors) {
  document.querySelectorAll('.form-error').forEach(el => el.textContent = '');
  if (!errors) return;
  for (const [field, msg] of Object.entries(errors)) {
    const el = document.getElementById(`error-${field}`);
    if (el) el.textContent = msg;
  }
}

// ── Badge de status de sessão ──────────────────────────────
const STATUS_LABELS = {
  agendada:           { label: 'Agendada',           cls: 'badge-blue'   },
  confirmada:         { label: 'Confirmada',          cls: 'badge-green'  },
  realizada:          { label: 'Realizada',           cls: 'badge-green'  },
  falta:              { label: 'Falta',               cls: 'badge-red'    },
  cancelada_paciente: { label: 'Canc. Paciente',      cls: 'badge-gray'   },
  cancelada_clinica:  { label: 'Canc. Clínica',       cls: 'badge-gray'   },
  pendente_aprovacao: { label: 'Pend. Aprovação',     cls: 'badge-yellow' },
};
function badgeStatus(status) {
  const s = STATUS_LABELS[status] || { label: status, cls: 'badge-gray' };
  return `<span class="badge ${s.cls}">${s.label}</span>`;
}

// ── Formatação ─────────────────────────────────────────────
function fmtData(dt) {
  if (!dt) return '—';
  return new Date(dt).toLocaleDateString('pt-BR', { timeZone: 'America/Sao_Paulo' });
}
function fmtDataHora(dt) {
  if (!dt) return '—';
  return new Date(dt).toLocaleString('pt-BR', { timeZone: 'America/Sao_Paulo' });
}
function fmtMoeda(v) {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(v ?? 0);
}

// ── Diálogo de confirmação customizado ────────────────────
function confirmar(msg) {
  return window.confirm(msg);
}

/**
 * Diálogo de confirmação com título, mensagem HTML e botão vermelho.
 * Retorna Promise<boolean>.
 * Uso: if (!await confirmarExclusao('Título', 'Mensagem')) return;
 */
function confirmarExclusao(titulo, mensagemHtml) {
  return new Promise(resolve => {
    // Remove diálogo anterior se existir
    document.getElementById('dialog-exclusao')?.remove();

    // Usa uma div simples, não modal-overlay, para evitar conflito com
    // o listener global de fechar modal ao clicar fora
    const wrapper = document.createElement('div');
    wrapper.id = 'dialog-exclusao';
    wrapper.style.cssText = [
      'position:fixed', 'inset:0', 'z-index:9999',
      'display:flex', 'align-items:center', 'justify-content:center',
      'background:rgba(0,0,0,.55)',
    ].join(';');

    wrapper.innerHTML = `
      <div style="background:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow-lg);
                  width:100%;max-width:420px;overflow:hidden;">
        <div style="padding:1rem 1.5rem;border-bottom:1px solid var(--border);
                    display:flex;align-items:center;gap:.5rem;">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
               fill="none" stroke="var(--danger)" stroke-width="2" style="flex-shrink:0;">
            <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
            <path d="M10 11v6"/><path d="M14 11v6"/>
            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
          </svg>
          <span style="font-weight:600;font-size:1rem;color:var(--danger);">${titulo}</span>
        </div>
        <div style="padding:1.25rem 1.5rem;">${mensagemHtml}</div>
        <div style="padding:.75rem 1.5rem 1.25rem;display:flex;justify-content:flex-end;gap:.5rem;">
          <button class="btn btn-outline" id="dialog-nao">Cancelar</button>
          <button class="btn btn-danger" id="dialog-sim">Excluir</button>
        </div>
      </div>`;

    document.body.appendChild(wrapper);

    const fechar = (resultado) => {
      wrapper.remove();
      resolve(resultado);
    };

    wrapper.querySelector('#dialog-sim').addEventListener('click', (e) => {
      e.stopPropagation();
      fechar(true);
    });
    wrapper.querySelector('#dialog-nao').addEventListener('click', (e) => {
      e.stopPropagation();
      fechar(false);
    });
    // Clique no fundo escuro cancela
    wrapper.addEventListener('click', (e) => {
      if (e.target === wrapper) fechar(false);
    });
  });
}

/**
 * Diálogo de confirmação genérico (sem ícone de lixeira).
 * @param {string} titulo
 * @param {string} mensagemHtml
 * @param {string} textoBotao  — label do botão de confirmação (default: "Confirmar")
 * @param {string} classeBotao — classe CSS do botão (default: "btn-primary")
 * @returns {Promise<boolean>}
 */
function confirmarDialog(titulo, mensagemHtml, textoBotao = 'Confirmar', classeBotao = 'btn-primary') {
  return new Promise(resolve => {
    document.getElementById('dialog-generico')?.remove();

    const wrapper = document.createElement('div');
    wrapper.id = 'dialog-generico';
    wrapper.style.cssText = [
      'position:fixed', 'inset:0', 'z-index:9999',
      'display:flex', 'align-items:center', 'justify-content:center',
      'background:rgba(0,0,0,.55)',
    ].join(';');

    wrapper.innerHTML = `
      <div style="background:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow-lg);
                  width:100%;max-width:420px;overflow:hidden;">
        <div style="padding:1rem 1.5rem;border-bottom:1px solid var(--border);">
          <span style="font-weight:600;font-size:1rem;">${titulo}</span>
        </div>
        <div style="padding:1.25rem 1.5rem;">${mensagemHtml}</div>
        <div style="padding:.75rem 1.5rem 1.25rem;display:flex;justify-content:flex-end;gap:.5rem;">
          <button class="btn btn-outline" id="dg-nao">Cancelar</button>
          <button class="btn ${classeBotao}" id="dg-sim">${textoBotao}</button>
        </div>
      </div>`;

    document.body.appendChild(wrapper);

    const fechar = (resultado) => { wrapper.remove(); resolve(resultado); };
    wrapper.querySelector('#dg-sim').addEventListener('click', (e) => { e.stopPropagation(); fechar(true); });
    wrapper.querySelector('#dg-nao').addEventListener('click', (e) => { e.stopPropagation(); fechar(false); });
    wrapper.addEventListener('click', (e) => { if (e.target === wrapper) fechar(false); });
  });
}
