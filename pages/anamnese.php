<?php
$titulo       = 'Anamnese';
$pagina_atual = 'anamnese';
include __DIR__ . '/../components/layout.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title" id="ana-titulo">Anamnese</h1>
    <p class="page-sub" id="ana-sub">Ficha de anamnese do paciente</p>
  </div>
  <div style="display:flex;gap:.5rem;align-items:center;">
    <span id="token-countdown" style="font-size:.8rem;color:var(--text-muted);display:none;"></span>
    <button class="btn btn-primary" id="btn-assinar" onclick="assinarAnamnese()" style="display:none;">
      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.4rem;"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
      Assinar Anamnese
    </button>
  </div>
</div>

<!-- Tabs -->
<div class="card" style="margin-bottom:1rem;">
  <div style="display:flex;border-bottom:1px solid var(--border);overflow-x:auto;">
    <button class="ana-tab active" data-tab="cadastral" onclick="trocarTab('cadastral')">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.35rem;"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      Cadastral
    </button>
    <button class="ana-tab" data-tab="queixa" onclick="trocarTab('queixa')">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.35rem;"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
      Queixa Inicial
    </button>
    <button class="ana-tab" data-tab="historico" onclick="trocarTab('historico')">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.35rem;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      Histórico Clínico
    </button>
    <button class="ana-tab" data-tab="rotina" onclick="trocarTab('rotina')">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.35rem;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      Rotina
    </button>
    <button class="ana-tab" data-tab="sintese" onclick="trocarTab('sintese')">
      <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.35rem;"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
      Síntese Clínica
    </button>
  </div>
</div>

<!-- Tab: Cadastral (Bloco A) -->
<div id="tab-cadastral" class="ana-tab-content">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">Bloco A — Dados Cadastrais</h2>
      <span style="font-size:.8rem;color:var(--text-muted);">Visível para toda a equipe</span>
    </div>
    <div class="card-body">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Nome de Registro *</label>
          <input type="text" class="form-control ana-a" id="a-nome_registro" data-field="nome_registro">
        </div>
        <div class="form-group">
          <label class="form-label">Nome Social</label>
          <input type="text" class="form-control ana-a" id="a-nome_social" data-field="nome_social">
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Data de Nascimento</label>
          <input type="date" class="form-control ana-a" id="a-data_nascimento" data-field="data_nascimento">
        </div>
        <div class="form-group">
          <label class="form-label">CPF</label>
          <input type="text" class="form-control ana-a" id="a-cpf" data-field="cpf" placeholder="000.000.000-00">
        </div>
        <div class="form-group">
          <label class="form-label">Gênero</label>
          <select class="form-control ana-a" id="a-genero" data-field="genero">
            <option value="">— Não informado —</option>
            <option value="feminino">Feminino</option>
            <option value="masculino">Masculino</option>
            <option value="nao_binario">Não-binário</option>
            <option value="outro">Outro</option>
          </select>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Pronomes</label>
          <input type="text" class="form-control ana-a" id="a-genero_pronomes" data-field="genero_pronomes" placeholder="Ex.: ela/dela, ele/dele, elu/delu">
        </div>
        <div class="form-group">
          <label class="form-label">Estado Civil</label>
          <select class="form-control ana-a" id="a-estado_civil" data-field="estado_civil">
            <option value="">— Não informado —</option>
            <option value="solteiro">Solteiro(a)</option>
            <option value="casado">Casado(a)</option>
            <option value="uniao_estavel">União estável</option>
            <option value="divorciado">Divorciado(a)</option>
            <option value="viuvo">Viúvo(a)</option>
            <option value="outro">Outro</option>
          </select>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Escolaridade</label>
          <input type="text" class="form-control ana-a" id="a-escolaridade" data-field="escolaridade" placeholder="Ex.: Ensino Superior Completo">
        </div>
        <div class="form-group">
          <label class="form-label">Profissão / Ocupação</label>
          <input type="text" class="form-control ana-a" id="a-profissao" data-field="profissao">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Composição Familiar</label>
        <textarea class="form-control ana-a" id="a-composicao_familiar" data-field="composicao_familiar" rows="3" placeholder="Descreva quem reside com o paciente, configuração da família, etc."></textarea>
      </div>

      <hr style="border:none;border-top:1px solid var(--border);margin:1.25rem 0;">
      <h3 style="font-size:.95rem;font-weight:600;color:var(--text-secondary);margin-bottom:1rem;">Contato</h3>

      <div style="display:grid;grid-template-columns:80px 1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">País</label>
          <input type="text" class="form-control ana-a" id="a-cod_pais" data-field="cod_pais" value="55" maxlength="5">
        </div>
        <div class="form-group">
          <label class="form-label">WhatsApp</label>
          <input type="text" class="form-control ana-a" id="a-telefone_whatsapp" data-field="telefone_whatsapp" placeholder="DDD + número">
        </div>
        <div class="form-group">
          <label class="form-label">E-mail</label>
          <input type="email" class="form-control ana-a" id="a-email" data-field="email">
        </div>
      </div>

      <div style="display:grid;grid-template-columns:1fr auto;gap:1rem;align-items:end;">
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Cidade</label>
          <input type="text" class="form-control ana-a" id="a-cidade" data-field="cidade">
        </div>
        <div class="form-group" style="margin-bottom:0;min-width:90px;">
          <label class="form-label">UF</label>
          <select class="form-control ana-a" id="a-uf" data-field="uf">
            <option value="">—</option>
            <?php foreach (['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'] as $uf): ?>
            <option value="<?= $uf ?>"><?= $uf ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="form-group" style="margin-top:1rem;">
        <label class="form-label">Endereço completo (JSON opcional)</label>
        <textarea class="form-control ana-a" id="a-endereco_json" data-field="endereco_json" rows="2" placeholder='{"logradouro":"Rua X","numero":"123","bairro":"Centro","cep":"00000-000"}'></textarea>
      </div>

      <hr style="border:none;border-top:1px solid var(--border);margin:1.25rem 0;">
      <h3 style="font-size:.95rem;font-weight:600;color:var(--text-secondary);margin-bottom:1rem;">Responsável / Contato de Emergência</h3>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
        <div class="form-group">
          <label class="form-label">Responsável (nome)</label>
          <input type="text" class="form-control ana-a" id="a-responsavel_nome" data-field="responsavel_nome">
        </div>
        <div class="form-group">
          <label class="form-label">Responsável (telefone)</label>
          <input type="text" class="form-control ana-a" id="a-responsavel_telefone" data-field="responsavel_telefone">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Contato de emergência (JSON)</label>
        <textarea class="form-control ana-a" id="a-contato_emergencia_json" data-field="contato_emergencia_json" rows="2" placeholder='{"nome":"João","telefone":"11999999999","relacao":"cônjuge"}'></textarea>
      </div>

      <div style="display:flex;justify-content:flex-end;align-items:center;gap:.75rem;margin-top:.5rem;">
        <span id="a-draft-msg" style="font-size:.8rem;color:var(--text-muted);display:none;">Rascunho salvo</span>
        <button class="btn btn-primary" onclick="salvarBlocoA()">Salvar Dados Cadastrais</button>
      </div>
    </div>
  </div>
</div>

<!-- Tab: Queixa Inicial (Bloco B) -->
<div id="tab-queixa" class="ana-tab-content" style="display:none;">
  <div id="overlay-queixa" class="clinical-overlay">
    <div class="clinical-lock-box">
      <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <h3>Acesso Restrito</h3>
      <p>Dados clínicos são protegidos por senha.<br>Autentique-se para visualizar ou editar.</p>
      <button class="btn btn-primary" onclick="autenticar('queixa')">Autenticar</button>
    </div>
  </div>
  <div id="form-queixa" style="display:none;">
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">Bloco B — Queixa Inicial</h2>
        <span style="font-size:.8rem;color:var(--danger);">Dados clínicos — acesso restrito</span>
      </div>
      <div class="card-body">
        <div class="form-group">
          <label class="form-label">Queixa principal <span style="font-weight:400;color:var(--text-muted);">(nas palavras do paciente)</span></label>
          <textarea class="form-control ana-b" id="b-chief_complaint" data-field="chief_complaint" rows="4" placeholder="Descreva a queixa principal conforme relatado pelo paciente..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Histórico da queixa</label>
          <textarea class="form-control ana-b" id="b-complaint_history" data-field="complaint_history" rows="5" placeholder="Quando iniciou, como evoluiu, fatores agravantes/atenuantes..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Expectativas com a terapia</label>
          <textarea class="form-control ana-b" id="b-therapy_expectations" data-field="therapy_expectations" rows="3" placeholder="O que o paciente espera alcançar com o processo terapêutico..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Encaminhamento / Forma de chegada</label>
          <select class="form-control ana-b" id="b-referral_source" data-field="referral_source" style="margin-bottom:.5rem;">
            <option value="">— Selecione —</option>
            <option value="espontanea">Busca espontânea</option>
            <option value="medico">Encaminhamento médico</option>
            <option value="escola">Encaminhamento escolar</option>
            <option value="familiar">Indicação familiar</option>
            <option value="outro">Outro</option>
          </select>
          <textarea class="form-control ana-b" id="b-referral_detail" data-field="referral_detail" rows="2" placeholder="Detalhamento do encaminhamento (opcional)..."></textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;align-items:center;gap:.75rem;">
          <span id="b-draft-msg" style="font-size:.8rem;color:var(--text-muted);display:none;">Rascunho salvo</span>
          <button class="btn btn-outline" onclick="salvarBlocosClinicos(false)">Salvar</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Tab: Histórico Clínico (Bloco C) -->
<div id="tab-historico" class="ana-tab-content" style="display:none;">
  <div id="overlay-historico" class="clinical-overlay">
    <div class="clinical-lock-box">
      <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <h3>Acesso Restrito</h3>
      <p>Dados clínicos são protegidos por senha.<br>Autentique-se para visualizar ou editar.</p>
      <button class="btn btn-primary" onclick="autenticar('historico')">Autenticar</button>
    </div>
  </div>
  <div id="form-historico" style="display:none;">
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">Bloco C — Histórico Clínico</h2>
        <span style="font-size:.8rem;color:var(--danger);">Dados clínicos — acesso restrito</span>
      </div>
      <div class="card-body">
        <div class="form-group">
          <label class="form-label">Tratamentos anteriores</label>
          <textarea class="form-control ana-c" id="c-previous_treatments" data-field="previous_treatments" rows="4" placeholder="Histórico de acompanhamentos psicológicos, psiquiátricos ou outros..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Histórico de saúde física</label>
          <textarea class="form-control ana-c" id="c-physical_health_history" data-field="physical_health_history" rows="4" placeholder="Doenças crônicas, cirurgias, internações, histórico médico relevante..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Medicamentos em uso</label>
          <textarea class="form-control ana-c" id="c-current_medications" data-field="current_medications" rows="3" placeholder="Nome, dosagem e prescritor de cada medicamento..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Histórico de saúde mental familiar</label>
          <textarea class="form-control ana-c" id="c-family_mental_health_history" data-field="family_mental_health_history" rows="4" placeholder="Transtornos psiquiátricos, suicídios, dependências na família..."></textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;align-items:center;gap:.75rem;">
          <span id="c-draft-msg" style="font-size:.8rem;color:var(--text-muted);display:none;">Rascunho salvo</span>
          <button class="btn btn-outline" onclick="salvarBlocosClinicos(false)">Salvar</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Tab: Rotina (Bloco D) -->
<div id="tab-rotina" class="ana-tab-content" style="display:none;">
  <div id="overlay-rotina" class="clinical-overlay">
    <div class="clinical-lock-box">
      <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <h3>Acesso Restrito</h3>
      <p>Dados clínicos são protegidos por senha.<br>Autentique-se para visualizar ou editar.</p>
      <button class="btn btn-primary" onclick="autenticar('rotina')">Autenticar</button>
    </div>
  </div>
  <div id="form-rotina" style="display:none;">
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">Bloco D — Rotina e Estilo de Vida</h2>
        <span style="font-size:.8rem;color:var(--danger);">Dados clínicos — acesso restrito</span>
      </div>
      <div class="card-body">
        <div class="form-group">
          <label class="form-label">Sono e alimentação</label>
          <textarea class="form-control ana-d" id="d-sleep_and_appetite" data-field="sleep_and_appetite" rows="4" placeholder="Qualidade do sono, horários, apetite, alimentação..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Estilo de vida e uso de substâncias</label>
          <textarea class="form-control ana-d" id="d-lifestyle_and_substances" data-field="lifestyle_and_substances" rows="4" placeholder="Atividade física, lazer, uso de álcool, tabaco ou outras substâncias..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Rede de suporte</label>
          <textarea class="form-control ana-d" id="d-support_network" data-field="support_network" rows="4" placeholder="Vínculos de apoio: família, amigos, religião, comunidade..."></textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;align-items:center;gap:.75rem;">
          <span id="d-draft-msg" style="font-size:.8rem;color:var(--text-muted);display:none;">Rascunho salvo</span>
          <button class="btn btn-outline" onclick="salvarBlocosClinicos(false)">Salvar</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Tab: Síntese Clínica (Bloco E) -->
<div id="tab-sintese" class="ana-tab-content" style="display:none;">
  <div id="overlay-sintese" class="clinical-overlay">
    <div class="clinical-lock-box">
      <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      <h3>Acesso Restrito</h3>
      <p>Dados clínicos são protegidos por senha.<br>Autentique-se para visualizar ou editar.</p>
      <button class="btn btn-primary" onclick="autenticar('sintese')">Autenticar</button>
    </div>
  </div>
  <div id="form-sintese" style="display:none;">
    <div class="card">
      <div class="card-header">
        <h2 class="card-title">Bloco E — Síntese Clínica</h2>
        <span style="font-size:.8rem;color:var(--danger);">Dados clínicos — acesso restrito</span>
      </div>
      <div class="card-body">
        <div class="form-group">
          <label class="form-label">Observações comportamentais</label>
          <textarea class="form-control ana-e" id="e-behavioral_observations" data-field="behavioral_observations" rows="4" placeholder="Comportamento observado durante as sessões de avaliação..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Hipótese diagnóstica</label>
          <textarea class="form-control ana-e" id="e-diagnostic_hypothesis" data-field="diagnostic_hypothesis" rows="4" placeholder="Hipóteses diagnósticas com base nas informações coletadas (CID-11/DSM-5)..."></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Plano terapêutico</label>
          <textarea class="form-control ana-e" id="e-therapeutic_plan" data-field="therapeutic_plan" rows="5" placeholder="Objetivos terapêuticos, abordagem, frequência de sessões, metas..."></textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;align-items:center;gap:.75rem;">
          <span id="e-draft-msg" style="font-size:.8rem;color:var(--text-muted);display:none;">Rascunho salvo</span>
          <button class="btn btn-outline" onclick="salvarBlocosClinicos(false)">Salvar</button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Modal de senha clínica -->
<div class="modal-overlay" id="modal-senha-clinica">
  <div class="modal" style="max-width:420px;">
    <div class="modal-header">
      <h2 class="modal-title">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:.4rem;vertical-align:middle;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        Acesso a Dados Clínicos
      </h2>
      <button class="btn btn-icon btn-ghost" onclick="closeModal('modal-senha-clinica')">✕</button>
    </div>
    <div class="modal-body">
      <p style="color:var(--text-secondary);margin-bottom:1.25rem;font-size:.9rem;">
        Confirme sua senha para acessar ou editar registros clínicos deste paciente.
        O acesso expira automaticamente em 30 minutos.
      </p>
      <div class="form-group">
        <label class="form-label">Senha</label>
        <input type="password" class="form-control" id="input-senha-clinica" placeholder="Digite sua senha" autocomplete="current-password">
        <span id="erro-senha-clinica" style="font-size:.8rem;color:var(--danger);display:none;margin-top:.25rem;"></span>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-ghost" onclick="closeModal('modal-senha-clinica')">Cancelar</button>
      <button class="btn btn-primary" id="btn-confirmar-senha" onclick="confirmarSenha()">Confirmar</button>
    </div>
  </div>
</div>

<style>
.ana-tab {
  padding: .75rem 1.25rem;
  border: none;
  background: none;
  cursor: pointer;
  font-size: .875rem;
  color: var(--text-secondary);
  border-bottom: 2px solid transparent;
  white-space: nowrap;
  display: flex;
  align-items: center;
  transition: color .15s, border-color .15s;
}
.ana-tab:hover { color: var(--text-primary); }
.ana-tab.active {
  color: var(--primary);
  border-bottom-color: var(--primary);
  font-weight: 600;
}
.ana-tab-content { animation: fadeIn .15s ease; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }

.clinical-overlay {
  position: relative;
  min-height: 280px;
  background: var(--bg-secondary);
  border: 1px solid var(--border);
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
}
.clinical-lock-box {
  text-align: center;
  padding: 2rem;
}
.clinical-lock-box h3 {
  margin: 1rem 0 .5rem;
  font-size: 1.1rem;
  color: var(--text-primary);
}
.clinical-lock-box p {
  color: var(--text-muted);
  font-size: .875rem;
  margin-bottom: 1.25rem;
  line-height: 1.6;
}
</style>

<?php
$inline_js = <<<'JS'
// === Estado global ===
let _pacienteId   = 0;
let _nomePaciente = '';
let _psicologaId  = 0;
let _tokenClinico = null;
let _tokenExp     = 0;
let _tabAtual     = 'cadastral';
let _autoSaveTimers = {};
let _pendingTab   = null;
let _blocosClinicos = { bloco_b: null, bloco_c: null, bloco_d: null, bloco_e: null };

// === Inicialização ===
(function init() {
  const params = new URLSearchParams(location.search);
  _pacienteId   = parseInt(params.get('paciente_id') || '0');
  _nomePaciente = decodeURIComponent(params.get('nome') || 'Paciente');
  _psicologaId  = parseInt(params.get('psicologa_id') || '0');

  document.getElementById('ana-titulo').textContent = 'Anamnese — ' + _nomePaciente;
  document.getElementById('ana-sub').textContent    = 'Ficha de anamnese do paciente';

  // Exibir botão Assinar apenas para psicologa/admin
  const perfil = Auth.user?.perfil;
  if (perfil === 'psicologa' || perfil === 'admin') {
    document.getElementById('btn-assinar').style.display = 'inline-flex';
  }

  carregarBlocoA();
  setInterval(verificarTokenExpirado, 30000);
})();

// === Tabs ===
function trocarTab(tab) {
  const tabs = ['cadastral','queixa','historico','rotina','sintese'];
  tabs.forEach(t => {
    document.getElementById('tab-' + t).style.display = t === tab ? '' : 'none';
    document.querySelectorAll('.ana-tab').forEach(el => {
      if (el.dataset.tab === tab) el.classList.add('active');
      else el.classList.remove('active');
    });
  });
  _tabAtual = tab;

  // Tabs clínicas: verificar autenticação
  const clinicas = ['queixa','historico','rotina','sintese'];
  if (clinicas.includes(tab)) {
    if (!_tokenClinico || Date.now() / 1000 >= _tokenExp) {
      // Exibe overlay
      mostrarOverlay(tab);
    } else {
      esconderOverlay(tab);
      // Carrega dados se ainda não carregou
      if (!_blocosClinicos._loaded) carregarBlocosClinicos();
    }
  }
}

function mostrarOverlay(tab) {
  const overlay = document.getElementById('overlay-' + tab);
  const form    = document.getElementById('form-' + tab);
  if (overlay) overlay.style.display = 'flex';
  if (form)    form.style.display    = 'none';
}

function esconderOverlay(tab) {
  const overlay = document.getElementById('overlay-' + tab);
  const form    = document.getElementById('form-' + tab);
  if (overlay) overlay.style.display = 'none';
  if (form)    form.style.display    = '';
}

// === Bloco A ===
async function carregarBlocoA() {
  if (!_pacienteId) return;
  const r = await get('/anamnese/bloco_a.php?paciente_id=' + _pacienteId);
  if (!r?.ok) { toast('Erro ao carregar dados cadastrais', 'error'); return; }
  const d = r.data;
  document.querySelectorAll('.ana-a').forEach(el => {
    const field = el.dataset.field;
    if (field && d[field] !== undefined && d[field] !== null) {
      el.value = d[field];
    }
  });
  configurarAutoSaveA();
}

function coletarBlocoA() {
  const data = {};
  document.querySelectorAll('.ana-a').forEach(el => {
    if (el.dataset.field) data[el.dataset.field] = el.value || null;
  });
  return data;
}

async function salvarBlocoA() {
  if (!_pacienteId) return;
  const data = coletarBlocoA();
  const r = await put('/anamnese/bloco_a.php?paciente_id=' + _pacienteId, data);
  if (r?.ok) {
    mostrarRascunho('a');
    toast('Dados cadastrais salvos!', 'success');
  } else {
    toast(r?.message || 'Erro ao salvar', 'error');
  }
}

function configurarAutoSaveA() {
  document.querySelectorAll('.ana-a').forEach(el => {
    el.addEventListener('input', () => {
      clearTimeout(_autoSaveTimers['a']);
      _autoSaveTimers['a'] = setTimeout(async () => {
        const data = coletarBlocoA();
        const r = await put('/anamnese/bloco_a.php?paciente_id=' + _pacienteId, data);
        if (r?.ok) mostrarRascunho('a');
      }, 2000);
    });
  });
}

// === Autenticação clínica ===
function autenticar(tabDestino) {
  _pendingTab = tabDestino;
  document.getElementById('input-senha-clinica').value = '';
  document.getElementById('erro-senha-clinica').style.display = 'none';
  openModal('modal-senha-clinica');
  setTimeout(() => document.getElementById('input-senha-clinica').focus(), 100);
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Enter') {
    const modal = document.getElementById('modal-senha-clinica');
    if (modal && modal.classList.contains('active')) confirmarSenha();
  }
});

async function confirmarSenha() {
  const senha = document.getElementById('input-senha-clinica').value;
  if (!senha) return;

  const btn = document.getElementById('btn-confirmar-senha');
  btn.disabled = true;
  btn.textContent = 'Verificando…';

  const r = await post('/auth/verificar_senha.php', { senha });
  btn.disabled    = false;
  btn.textContent = 'Confirmar';

  if (!r?.ok) {
    document.getElementById('erro-senha-clinica').textContent   = r?.message || 'Senha incorreta.';
    document.getElementById('erro-senha-clinica').style.display = 'block';
    return;
  }

  _tokenClinico = r.data.token_clinico;
  // Decodifica exp do JWT (payload é a parte do meio)
  try {
    const parts = _tokenClinico.split('.');
    const p     = JSON.parse(atob(parts[1].replace(/-/g, '+').replace(/_/g, '/')));
    _tokenExp   = p.exp;
  } catch(e) {
    _tokenExp = Date.now() / 1000 + 1800;
  }

  closeModal('modal-senha-clinica');
  iniciarCountdown();

  // Carrega dados clínicos e mostra a tab pendente
  await carregarBlocosClinicos();
  if (_pendingTab) {
    esconderOverlay(_pendingTab);
    _pendingTab = null;
  }
}

// === Blocos Clínicos (B-E) ===
async function carregarBlocosClinicos() {
  if (!_pacienteId || !_tokenClinico) return;

  const headers = {
    'Authorization':   'Bearer ' + Auth.token,
    'Content-Type':    'application/json',
    'X-Clinical-Token': _tokenClinico,
  };

  let res;
  try {
    const response = await fetch(
      window.APP_BASE + '/api/anamnese/clinico.php?paciente_id=' + _pacienteId,
      { method: 'GET', headers }
    );
    res = await response.json();
  } catch (e) {
    toast('Erro ao carregar dados clínicos', 'error');
    return;
  }

  if (!res?.ok) { toast(res?.message || 'Erro ao carregar dados clínicos', 'error'); return; }

  const d = res.data;
  _blocosClinicos._loaded = true;

  // Bloco B
  if (d.bloco_b) preencherBloco('b', d.bloco_b);
  // Bloco C
  if (d.bloco_c) preencherBloco('c', d.bloco_c);
  // Bloco D
  if (d.bloco_d) preencherBloco('d', d.bloco_d);
  // Bloco E
  if (d.bloco_e) preencherBloco('e', d.bloco_e);

  // Se assinado, marcar campos como readonly
  if (d.assinado) {
    ['b','c','d','e'].forEach(bl => {
      document.querySelectorAll('.ana-' + bl).forEach(el => el.setAttribute('readonly', 'readonly'));
    });
  }

  configurarAutoSaveClinicos();
}

function preencherBloco(prefix, data) {
  if (!data) return;
  document.querySelectorAll('.ana-' + prefix).forEach(el => {
    const field = el.dataset.field;
    if (field && data[field] !== undefined && data[field] !== null) {
      el.value = data[field];
    }
  });
}

function coletarBloco(prefix) {
  const data = {};
  document.querySelectorAll('.ana-' + prefix).forEach(el => {
    if (el.dataset.field) data[el.dataset.field] = el.value || null;
  });
  return data;
}

async function salvarBlocosClinicos(auto = false) {
  if (!_pacienteId || !_tokenClinico) {
    toast('Autentique-se primeiro.', 'warning');
    return;
  }

  const headers = {
    'Authorization':   'Bearer ' + Auth.token,
    'Content-Type':    'application/json',
    'X-Clinical-Token': _tokenClinico,
  };

  const body = {
    bloco_b: coletarBloco('b'),
    bloco_c: coletarBloco('c'),
    bloco_d: coletarBloco('d'),
    bloco_e: coletarBloco('e'),
  };

  let res;
  try {
    const response = await fetch(
      window.APP_BASE + '/api/anamnese/clinico.php?paciente_id=' + _pacienteId,
      { method: 'POST', headers, body: JSON.stringify(body) }
    );
    res = await response.json();
  } catch (e) {
    if (!auto) toast('Erro ao salvar dados clínicos', 'error');
    return;
  }

  if (res?.ok) {
    ['b','c','d','e'].forEach(bl => mostrarRascunho(bl));
    if (!auto) toast('Dados clínicos salvos!', 'success');
  } else {
    if (!auto) toast(res?.message || 'Erro ao salvar', 'error');
  }
}

function configurarAutoSaveClinicos() {
  ['b','c','d','e'].forEach(bl => {
    document.querySelectorAll('.ana-' + bl).forEach(el => {
      el.addEventListener('input', () => {
        clearTimeout(_autoSaveTimers[bl]);
        _autoSaveTimers[bl] = setTimeout(() => salvarBlocosClinicos(true), 3000);
      });
    });
  });
}

// === Assinar ===
async function assinarAnamnese() {
  if (!_tokenClinico || Date.now() / 1000 >= _tokenExp) {
    _pendingTab = _tabAtual;
    autenticar(_tabAtual !== 'cadastral' ? _tabAtual : 'queixa');
    return;
  }

  const confirmar = await confirmarExclusao(
    'Assinar Anamnese',
    `<p>Você está prestes a assinar eletronicamente a ficha de anamnese de <strong>${_nomePaciente}</strong>.</p>
     <p style="color:var(--text-muted);font-size:.875rem;">Após a assinatura, os campos ficarão somente leitura. Use "Adicionar Adendo" para novos registros.</p>`
  );
  if (!confirmar) return;

  const headers = {
    'Authorization':    'Bearer ' + Auth.token,
    'Content-Type':     'application/json',
    'X-Clinical-Token': _tokenClinico,
  };

  const body = {
    bloco_b: coletarBloco('b'),
    bloco_c: coletarBloco('c'),
    bloco_d: coletarBloco('d'),
    bloco_e: coletarBloco('e'),
  };

  let res;
  try {
    const response = await fetch(
      window.APP_BASE + '/api/anamnese/clinico.php?paciente_id=' + _pacienteId + '&assinar=1',
      { method: 'POST', headers, body: JSON.stringify(body) }
    );
    res = await response.json();
  } catch (e) {
    toast('Erro ao assinar anamnese', 'error');
    return;
  }

  if (res?.ok) {
    toast('Anamnese assinada com sucesso!', 'success');
    // Marcar campos como readonly
    ['b','c','d','e'].forEach(bl => {
      document.querySelectorAll('.ana-' + bl).forEach(el => el.setAttribute('readonly', 'readonly'));
    });
    document.getElementById('btn-assinar').textContent = '✓ Assinada';
    document.getElementById('btn-assinar').disabled = true;
  } else {
    toast(res?.message || 'Erro ao assinar', 'error');
  }
}

// === Token countdown ===
function iniciarCountdown() {
  const el = document.getElementById('token-countdown');
  el.style.display = 'inline';

  function atualizar() {
    const restante = Math.max(0, Math.floor(_tokenExp - Date.now() / 1000));
    const min  = Math.floor(restante / 60);
    const seg  = restante % 60;
    el.textContent = `Sessão clínica: ${min}:${String(seg).padStart(2,'0')}`;
    el.style.color = restante < 120 ? 'var(--danger)' : 'var(--text-muted)';
  }

  atualizar();
  const iv = setInterval(() => {
    atualizar();
    if (Date.now() / 1000 >= _tokenExp) clearInterval(iv);
  }, 1000);
}

function verificarTokenExpirado() {
  if (!_tokenClinico) return;
  if (Date.now() / 1000 >= _tokenExp) {
    _tokenClinico = null;
    _tokenExp     = 0;
    _blocosClinicos._loaded = false;
    document.getElementById('token-countdown').style.display = 'none';
    // Mostra overlays em todas as tabs clínicas
    ['queixa','historico','rotina','sintese'].forEach(tab => mostrarOverlay(tab));
    if (['queixa','historico','rotina','sintese'].includes(_tabAtual)) {
      toast('Sessão clínica expirada. Autentique-se novamente.', 'warning');
    }
  }
}

// === Helpers ===
function mostrarRascunho(prefix) {
  const el = document.getElementById(prefix + '-draft-msg');
  if (!el) return;
  el.style.display = 'inline';
  clearTimeout(_autoSaveTimers['draft_' + prefix]);
  _autoSaveTimers['draft_' + prefix] = setTimeout(() => { el.style.display = 'none'; }, 3000);
}
JS;
include __DIR__ . '/../components/layout_end.php';
?>
