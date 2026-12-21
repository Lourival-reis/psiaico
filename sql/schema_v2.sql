-- =====================================================================
-- PsiAiCo — Schema proposto (reestruturação)
-- MySQL 8.0+ (local) / MariaDB 12.x (Hostinger) · InnoDB · utf8mb4_0900_ai_ci
--
-- Convenções:
--   * Todas as PKs/FKs: INT UNSIGNED (BIGINT UNSIGNED em tabelas de log).
--   * Todas as tabelas de negócio têm clinica_id (multi-tenant explícito).
--   * DATETIME sempre em UTC. O fuso de exibição vem de clinicas.fuso_horario.
--   * Telefones em E.164 sem "+": 5531999998888.
--   * Colunas *_crypt: AES-256-GCM na aplicação (nunca no banco), base64.
--   * Regras de negócio configuráveis ficam em `politicas` (seção 3),
--     nunca em código nem no prompt.
-- =====================================================================

-- =====================================================================
-- NOTA DE COMPATIBILIDADE
-- Gerado a partir de 02-schema-proposto.sql para MySQL 8.0 local.
-- · utf8mb4_uca1400_ai_ci (MariaDB) → utf8mb4_0900_ai_ci (MySQL 8.0)
-- · Em produção (Hostinger MariaDB 12.x) use 02-schema-proposto.sql.
-- · CREATE TABLE IF NOT EXISTS para idempotência.
-- =====================================================================

SET NAMES utf8mb4;
-- For MariaDB production: use utf8mb4_uca1400_ai_ci collation instead of utf8mb4_0900_ai_ci
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================================
-- 1. TENANT, USUÁRIOS E PROFISSIONAIS
-- =====================================================================

CREATE TABLE IF NOT EXISTS clinicas (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome            VARCHAR(255) NOT NULL,
  slug            VARCHAR(100) NOT NULL,
  tipo            ENUM('consultorio_individual','clinica') NOT NULL DEFAULT 'clinica',
  fuso_horario    VARCHAR(64)  NOT NULL DEFAULT 'America/Sao_Paulo',
  plano           ENUM('basico','profissional','enterprise') NOT NULL DEFAULT 'profissional',
  logo_path       VARCHAR(255) NULL,
  wa_link_token   VARCHAR(64)  NULL COMMENT 'Token do link de conexão do WhatsApp (antes de existir a conta)',
  ativo           TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clinicas_slug (slug),
  UNIQUE KEY uq_clinicas_wa_link_token (wa_link_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id      INT UNSIGNED NULL COMMENT 'NULL = superadmin global',
  email           VARCHAR(255) NOT NULL,
  nome            VARCHAR(255) NOT NULL,
  senha_hash      VARCHAR(255) NOT NULL,
  perfil          ENUM('superadmin','admin','recepcao','psicologa','financeiro') NOT NULL,
  ativo           TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email),
  KEY idx_usuarios_clinica (clinica_id),
  CONSTRAINT fk_usuarios_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS psicologas (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id          INT UNSIGNED NOT NULL,
  usuario_id          INT UNSIGNED NULL,
  nome_exibicao       VARCHAR(255) NOT NULL,
  pronome_tratamento  VARCHAR(20)  NULL COMMENT 'Psi, Dra., Dr. ...',
  crp                 VARCHAR(30)  NOT NULL,
  telefone_e164       VARCHAR(20)  NULL,
  email               VARCHAR(255) NULL,
  genero              ENUM('feminino','masculino','nao_binario','outro') NULL,
  atende_online       TINYINT(1)   NOT NULL DEFAULT 0,
  atende_presencial   TINYINT(1)   NOT NULL DEFAULT 1,
  percentual_repasse  DECIMAL(5,2) NOT NULL DEFAULT 50.00,
  ativo               TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_psicologas_usuario (usuario_id),
  KEY idx_psicologas_clinica (clinica_id),
  CONSTRAINT fk_psicologas_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT fk_psicologas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Tokens de integração saem da tabela de psicólogas e ficam criptografados.
CREATE TABLE IF NOT EXISTS integracoes_google (
  psicologa_id          INT UNSIGNED NOT NULL,
  conta_email           VARCHAR(255) NOT NULL,
  access_token_crypt    TEXT         NULL,
  refresh_token_crypt   TEXT         NOT NULL,
  token_expira_em       DATETIME     NULL,
  calendar_id           VARCHAR(255) NOT NULL DEFAULT 'primary',
  sincronizacao_ativa   TINYINT(1)   NOT NULL DEFAULT 1,
  atualizado_em         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (psicologa_id),
  CONSTRAINT fk_intg_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Catálogo global de públicos (seed fixo do sistema).
CREATE TABLE IF NOT EXISTS publicos (
  codigo  VARCHAR(30)  NOT NULL,
  nome    VARCHAR(100) NOT NULL,
  ordem   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS psicologa_publicos (
  psicologa_id    INT UNSIGNED NOT NULL,
  publico_codigo  VARCHAR(30)  NOT NULL,
  PRIMARY KEY (psicologa_id, publico_codigo),
  CONSTRAINT fk_ppub_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_ppub_publico   FOREIGN KEY (publico_codigo) REFERENCES publicos (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS abordagens (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id         INT UNSIGNED NOT NULL,
  nome               VARCHAR(100) NOT NULL,
  descricao_publica  TEXT NULL COMMENT 'Texto aprovado pela clínica; único conteúdo que o agente usa',
  ativo              TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_abordagens_clinica (clinica_id),
  CONSTRAINT fk_abordagens_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS psicologa_abordagens (
  psicologa_id  INT UNSIGNED NOT NULL,
  abordagem_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (psicologa_id, abordagem_id),
  CONSTRAINT fk_pabo_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_pabo_abordagem FOREIGN KEY (abordagem_id) REFERENCES abordagens (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS salas (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id  INT UNSIGNED NOT NULL,
  nome        VARCHAR(100) NOT NULL,
  ativo       TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_salas_clinica (clinica_id),
  CONSTRAINT fk_salas_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 2. CATÁLOGO: SERVIÇO × CONDIÇÃO DE ACESSO = OFERTA
--    Serviço  = o que é feito (Encontro Inicial, Acompanhamento, TSU...)
--    Condição = como se acessa (Particular, Valor acessível, Plataforma X,
--               Convênio Y). Substitui `convenios`.
--    Formato  = duração e etapas (reaproveitável: "50 min", "40 min",
--               "TSU 20+90+20").
--    Oferta   = serviço + condição (+ psicóloga opcional) → formato e valor.
-- =====================================================================

CREATE TABLE IF NOT EXISTS servicos (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id         INT UNSIGNED NOT NULL,
  nome               VARCHAR(150) NOT NULL,
  descricao_publica  TEXT NULL COMMENT 'O que o agente pode dizer sobre o serviço',
  orientacao_agente  TEXT NULL COMMENT 'Como apresentar; nunca indicação clínica',
  porta_entrada      TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Serviço oferecido primeiro a novos pacientes',
  ordem              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ativo              TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_servicos_clinica (clinica_id),
  CONSTRAINT fk_servicos_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS servico_publicos (
  servico_id      INT UNSIGNED NOT NULL,
  publico_codigo  VARCHAR(30)  NOT NULL,
  PRIMARY KEY (servico_id, publico_codigo),
  CONSTRAINT fk_spub_servico FOREIGN KEY (servico_id) REFERENCES servicos (id),
  CONSTRAINT fk_spub_publico FOREIGN KEY (publico_codigo) REFERENCES publicos (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS condicoes_acesso (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id              INT UNSIGNED NOT NULL,
  tipo                    ENUM('particular','valor_acessivel','convenio','plataforma','empresa','outro') NOT NULL,
  nome                    VARCHAR(150) NOT NULL,
  padrao                  TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Usada quando nenhuma origem é detectada (normalmente Particular)',
  apelidos                JSON NULL COMMENT 'Termos de detecção da origem na mensagem',
  codigo_link             VARCHAR(50) NULL COMMENT 'Código no link wa.me exclusivo da condição',
  apresentacao            ENUM('sempre','quando_solicitado','somente_origem') NOT NULL DEFAULT 'quando_solicitado'
                          COMMENT 'sempre: pode oferecer; quando_solicitado: só se pedirem (ex.: valor acessível); somente_origem: só para quem veio de lá',
  ordem_apresentacao      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  forma_cobranca          ENUM('paciente_paga_clinica','terceiro_paga_clinica','coparticipacao','pago_na_plataforma') NOT NULL DEFAULT 'paciente_paga_clinica',
  exige_elegibilidade     TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Ex.: valor acessível aprovado pela profissional',
  exige_autorizacao       TINYINT(1) NOT NULL DEFAULT 0,
  limite_sessoes_periodo  SMALLINT UNSIGNED NULL,
  periodo_limite          ENUM('mes','ano') NULL,
  prazo_pagamento_dias    SMALLINT UNSIGNED NULL,
  instrucoes_agente       TEXT NULL COMMENT 'Regras específicas desta condição para o agente',
  encaminhamento          ENUM('agente','humano') NOT NULL DEFAULT 'agente',
  ativo                   TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_condicoes_codigo_link (clinica_id, codigo_link),
  KEY idx_condicoes_clinica (clinica_id, ativo),
  CONSTRAINT fk_condicoes_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT ck_condicoes_apelidos CHECK (apelidos IS NULL OR JSON_VALID(apelidos))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS formatos (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id  INT UNSIGNED NOT NULL,
  nome        VARCHAR(100) NOT NULL COMMENT 'Ex.: Sessão 50 min, TSU 20+90+20',
  PRIMARY KEY (id),
  KEY idx_formatos_clinica (clinica_id),
  CONSTRAINT fk_formatos_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Um formato tem 1..N etapas. Serviço simples = 1 etapa.
-- TSU = pré (20) + sessão (90) + pós (20), cada etapa vira uma sessão na agenda.
CREATE TABLE IF NOT EXISTS formato_etapas (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  formato_id              INT UNSIGNED NOT NULL,
  ordem                   TINYINT UNSIGNED NOT NULL,
  nome                    VARCHAR(100) NOT NULL,
  duracao_min             SMALLINT UNSIGNED NOT NULL,
  intervalo_apos_min      SMALLINT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'Folga na agenda após a etapa',
  dias_min_apos_anterior  SMALLINT UNSIGNED NULL COMMENT 'NULL na 1ª etapa; 0 = mesmo dia permitido',
  dias_max_apos_anterior  SMALLINT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_formato_etapa (formato_id, ordem),
  CONSTRAINT fk_fetapa_formato FOREIGN KEY (formato_id) REFERENCES formatos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS ofertas (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id          INT UNSIGNED NOT NULL,
  servico_id          INT UNSIGNED NOT NULL,
  condicao_id         INT UNSIGNED NOT NULL,
  psicologa_id        INT UNSIGNED NULL COMMENT 'NULL = vale para todas as psicólogas que atendem o serviço e a condição',
  formato_id          INT UNSIGNED NOT NULL,
  modalidade          ENUM('online','presencial','ambas') NOT NULL DEFAULT 'ambas',
  valor_paciente      DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Valor por unidade de cobrança (sessão ou ciclo)',
  valor_terceiro      DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Parte paga por convênio/plataforma',
  unidade_cobranca    ENUM('sessao','ciclo','pacote') NOT NULL DEFAULT 'sessao',
  sessoes_por_ciclo   TINYINT UNSIGNED NULL COMMENT 'Para mensalidade: ex. 4',
  percentual_repasse  DECIMAL(5,2) NULL COMMENT 'Sobrepõe o da psicóloga',
  vagas_max           SMALLINT UNSIGNED NULL COMMENT 'Ex.: vagas de valor acessível; NULL = sem limite',
  ativo               TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  KEY idx_ofertas_busca (clinica_id, servico_id, condicao_id, ativo),
  KEY idx_ofertas_psicologa (psicologa_id),
  CONSTRAINT fk_ofertas_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_ofertas_servico   FOREIGN KEY (servico_id)   REFERENCES servicos (id),
  CONSTRAINT fk_ofertas_condicao  FOREIGN KEY (condicao_id)  REFERENCES condicoes_acesso (id),
  CONSTRAINT fk_ofertas_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_ofertas_formato   FOREIGN KEY (formato_id)   REFERENCES formatos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS psicologa_servicos (
  psicologa_id  INT UNSIGNED NOT NULL,
  servico_id    INT UNSIGNED NOT NULL,
  PRIMARY KEY (psicologa_id, servico_id),
  CONSTRAINT fk_pser_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_pser_servico   FOREIGN KEY (servico_id)   REFERENCES servicos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS psicologa_condicoes (
  psicologa_id  INT UNSIGNED NOT NULL,
  condicao_id   INT UNSIGNED NOT NULL,
  PRIMARY KEY (psicologa_id, condicao_id),
  CONSTRAINT fk_pcon_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_pcon_condicao  FOREIGN KEY (condicao_id)  REFERENCES condicoes_acesso (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 3. POLÍTICAS (regras configuráveis com escopo e precedência)
--    Resolução: oferta > condição > serviço > psicóloga > clínica > padrão.
--    Substitui `configuracoes` e todas as regras "fixas" do agente.
-- =====================================================================

CREATE TABLE IF NOT EXISTS politica_definicoes (
  chave          VARCHAR(80)  NOT NULL,
  categoria      ENUM('agenda','pre_reserva','pagamento','cancelamento','mensalidade',
                      'comunicacao','retomada','agente','cadastro','seguranca') NOT NULL,
  tipo_valor     ENUM('inteiro','decimal','booleano','texto','enum','json') NOT NULL,
  unidade        VARCHAR(20)  NULL COMMENT 'horas, dias, minutos, ...',
  opcoes         JSON NULL COMMENT 'Valores aceitos para tipo enum',
  valor_padrao   JSON NOT NULL,
  escopos        SET('clinica','psicologa','servico','condicao','oferta') NOT NULL DEFAULT 'clinica',
  descricao      VARCHAR(500) NOT NULL,
  PRIMARY KEY (chave),
  CONSTRAINT ck_pdef_json CHECK (JSON_VALID(valor_padrao) AND (opcoes IS NULL OR JSON_VALID(opcoes)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS politicas (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id     INT UNSIGNED NOT NULL,
  escopo         ENUM('clinica','psicologa','servico','condicao','oferta') NOT NULL,
  escopo_id      INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 quando escopo = clinica',
  chave          VARCHAR(80)  NOT NULL,
  valor          JSON NOT NULL,
  vigente_desde  DATE NOT NULL DEFAULT '2000-01-01',
  vigente_ate    DATE NULL,
  atualizado_por INT UNSIGNED NULL,
  atualizado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_politica (clinica_id, escopo, escopo_id, chave, vigente_desde),
  KEY idx_politica_chave (clinica_id, chave),
  CONSTRAINT fk_politicas_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT fk_politicas_def     FOREIGN KEY (chave)      REFERENCES politica_definicoes (chave),
  CONSTRAINT ck_politicas_json    CHECK (JSON_VALID(valor))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 4. AGENTE (configuração estruturada, versionada)
-- =====================================================================

CREATE TABLE IF NOT EXISTS whatsapp_contas (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id            INT UNSIGNED NULL COMMENT 'NULL apenas enquanto status = pending',
  business_id           VARCHAR(50) NOT NULL,
  waba_id               VARCHAR(50) NOT NULL,
  phone_number_id       VARCHAR(50) NOT NULL,
  display_phone_number  VARCHAR(30) NULL,
  display_name          VARCHAR(150) NULL,
  access_token_crypt    TEXT NOT NULL COMMENT 'AES-256-GCM',
  token_expira_em       DATETIME NULL,
  connection_type       ENUM('api','coexistence') NOT NULL DEFAULT 'api',
  status                ENUM('pending','connected','error','disconnected') NOT NULL DEFAULT 'pending',
  error_step            VARCHAR(80) NULL,
  link_token            VARCHAR(64) NULL,
  connected_at          DATETIME NULL,
  verified_at           DATETIME NULL,
  criado_em             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_phone_number_id (phone_number_id),
  UNIQUE KEY uq_wa_link_token (link_token),
  KEY idx_wa_clinica (clinica_id),
  CONSTRAINT fk_wa_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS agentes (
  id                         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id                 INT UNSIGNED NOT NULL,
  whatsapp_conta_id          INT UNSIGNED NULL,
  nome                       VARCHAR(80)  NOT NULL COMMENT 'Ex.: MarIAna',
  papel_descricao            VARCHAR(255) NOT NULL COMMENT 'Ex.: recepcionista virtual do consultório da Psi X',
  mensagem_apresentacao      TEXT NULL,
  tom                        ENUM('acolhedor','profissional','acolhedor_profissional','descontraido') NOT NULL DEFAULT 'acolhedor_profissional',
  formalidade                ENUM('informal','neutro','formal') NOT NULL DEFAULT 'neutro',
  uso_emojis                 ENUM('nunca','raro','moderado') NOT NULL DEFAULT 'raro',
  tratamento                 ENUM('voce','senhor_senhora') NOT NULL DEFAULT 'voce',
  prompt_complementar        TEXT NULL COMMENT 'Ajustes finos de estilo. Subordinado às regras do sistema.',
  destino_humano             ENUM('psicologa_responsavel','recepcao','usuario_especifico') NOT NULL DEFAULT 'recepcao',
  destino_humano_usuario_id  INT UNSIGNED NULL,
  telefone_notificacao_e164  VARCHAR(20) NULL COMMENT 'Para onde avisar handoff e risco',
  modelo_conversa            VARCHAR(80) NOT NULL DEFAULT 'claude-sonnet-5-5',
  modelo_auxiliar            VARCHAR(80) NOT NULL DEFAULT 'claude-haiku-5-5' COMMENT 'Classificação, resumo, detecção de origem',
  versao_publicada_id        INT UNSIGNED NULL,
  ativo                      TINYINT(1) NOT NULL DEFAULT 1,
  criado_em                  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_agentes_wa (whatsapp_conta_id),
  KEY idx_agentes_clinica (clinica_id),
  CONSTRAINT fk_agentes_clinica FOREIGN KEY (clinica_id)        REFERENCES clinicas (id),
  CONSTRAINT fk_agentes_wa      FOREIGN KEY (whatsapp_conta_id) REFERENCES whatsapp_contas (id),
  CONSTRAINT fk_agentes_usuario FOREIGN KEY (destino_humano_usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Quais psicólogas o agente representa (consultório individual = 1).
CREATE TABLE IF NOT EXISTS agente_psicologas (
  agente_id     INT UNSIGNED NOT NULL,
  psicologa_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (agente_id, psicologa_id),
  CONSTRAINT fk_apsi_agente    FOREIGN KEY (agente_id)    REFERENCES agentes (id),
  CONSTRAINT fk_apsi_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Quais dados coletar e em que momento. Nada de cadastro antes da decisão de agendar.
CREATE TABLE IF NOT EXISTS agente_campos_cadastro (
  agente_id    INT UNSIGNED NOT NULL,
  campo        ENUM('nome_preferido','nome_completo','idade','data_nascimento','cpf','email',
                    'cidade','uf','motivo_geral','acompanhamento_anterior','disponibilidade',
                    'nome_social','responsavel') NOT NULL,
  momento      ENUM('acolhimento','agendamento') NOT NULL,
  obrigatorio  TINYINT(1) NOT NULL DEFAULT 1,
  ordem        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (agente_id, campo),
  CONSTRAINT fk_acad_agente FOREIGN KEY (agente_id) REFERENCES agentes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Snapshot da configuração (agente + políticas + catálogo) para publicar/testar/reverter.
CREATE TABLE IF NOT EXISTS agente_versoes (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agente_id    INT UNSIGNED NOT NULL,
  numero       SMALLINT UNSIGNED NOT NULL,
  snapshot     JSON NOT NULL,
  status       ENUM('rascunho','em_teste','publicada','arquivada') NOT NULL DEFAULT 'rascunho',
  criado_por   INT UNSIGNED NULL,
  criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_agente_versao (agente_id, numero),
  CONSTRAINT fk_aver_agente FOREIGN KEY (agente_id) REFERENCES agentes (id),
  CONSTRAINT ck_aver_json   CHECK (JSON_VALID(snapshot))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE agentes
  ADD CONSTRAINT fk_agentes_versao FOREIGN KEY (versao_publicada_id) REFERENCES agente_versoes (id);

-- Cenários de teste por agente (critérios de validação da clínica viram testes).
CREATE TABLE IF NOT EXISTS agente_cenarios_teste (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agente_id   INT UNSIGNED NULL COMMENT 'NULL = cenário do sistema, roda para todos',
  nome        VARCHAR(150) NOT NULL,
  roteiro     JSON NOT NULL COMMENT '[{"de":"contato","texto":"..."}, ...]',
  criterios   JSON NOT NULL COMMENT 'Asserções: ferramentas chamadas/proibidas, estado final, regex proibidas...',
  ativo       TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  CONSTRAINT fk_acen_agente FOREIGN KEY (agente_id) REFERENCES agentes (id),
  CONSTRAINT ck_acen_json   CHECK (JSON_VALID(roteiro) AND JSON_VALID(criterios))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 5. CRM E PACIENTES
--    Contato = qualquer número que escreve. Paciente = contato que decidiu agendar.
-- =====================================================================

CREATE TABLE IF NOT EXISTS pacientes (
  id                            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id                    INT UNSIGNED NOT NULL,
  nome_registro                 VARCHAR(255) NOT NULL,
  nome_social                   VARCHAR(255) NULL,
  apelido                       VARCHAR(100) NULL,
  telefone_e164                 VARCHAR(20)  NOT NULL,
  email                         VARCHAR(255) NULL,
  cidade                        VARCHAR(100) NULL,
  uf                            CHAR(2) NULL,
  data_nascimento               DATE NULL,
  cpf_crypt                     VARCHAR(255) NULL,
  cpf_hash                      CHAR(64) NULL COMMENT 'HMAC-SHA256 para busca/unicidade sem expor o CPF',
  genero                        VARCHAR(50)  NULL COMMENT 'Autodeclarado, opcional, acesso restrito',
  pronomes                      VARCHAR(50)  NULL,
  estado_civil                  ENUM('solteiro','casado','uniao_estavel','divorciado','viuvo','outro') NULL,
  escolaridade                  VARCHAR(100) NULL,
  profissao                     VARCHAR(150) NULL,
  endereco                      JSON NULL,
  contato_emergencia            JSON NULL,
  foto_path                     VARCHAR(255) NULL,
  psicologa_referencia_id       INT UNSIGNED NULL,
  responsavel_nome              VARCHAR(255) NULL,
  responsavel_telefone_e164     VARCHAR(20) NULL,
  consentimento_lgpd_em         DATETIME NULL,
  ativo                         TINYINT(1) NOT NULL DEFAULT 1,
  criado_em                     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pacientes_tel (clinica_id, telefone_e164),
  UNIQUE KEY uq_pacientes_cpf (clinica_id, cpf_hash),
  KEY idx_pacientes_psicologa (psicologa_referencia_id),
  CONSTRAINT fk_pacientes_clinica   FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT fk_pacientes_psicologa FOREIGN KEY (psicologa_referencia_id) REFERENCES psicologas (id),
  CONSTRAINT ck_pacientes_json CHECK ((endereco IS NULL OR JSON_VALID(endereco))
                                  AND (contato_emergencia IS NULL OR JSON_VALID(contato_emergencia)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Condições de acesso do paciente (substitui pacientes.convenio_id e paciente_convenios).
-- Também guarda a aprovação de valor acessível (exige_elegibilidade).
CREATE TABLE IF NOT EXISTS paciente_condicoes (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  paciente_id         INT UNSIGNED NOT NULL,
  condicao_id         INT UNSIGNED NOT NULL,
  numero_carteirinha  VARCHAR(50) NULL,
  validade            DATE NULL,
  principal           TINYINT(1) NOT NULL DEFAULT 0,
  aprovado_por        INT UNSIGNED NULL COMMENT 'Obrigatório quando a condição exige elegibilidade',
  aprovado_em         DATETIME NULL,
  ativo               TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pac_cond (paciente_id, condicao_id),
  CONSTRAINT fk_pcond_paciente FOREIGN KEY (paciente_id) REFERENCES pacientes (id),
  CONSTRAINT fk_pcond_condicao FOREIGN KEY (condicao_id) REFERENCES condicoes_acesso (id),
  CONSTRAINT fk_pcond_aprov    FOREIGN KEY (aprovado_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS contatos (
  id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id            INT UNSIGNED NOT NULL,
  telefone_e164         VARCHAR(20)  NOT NULL,
  nome_preferido        VARCHAR(100) NULL COMMENT 'Como a pessoa pediu para ser chamada',
  paciente_id           INT UNSIGNED NULL COMMENT 'Preenchido na conversão',
  condicao_origem_id    INT UNSIGNED NULL,
  origem_deteccao       ENUM('link','palavra_chave','llm','informado','manual') NULL,
  estagio               ENUM('novo','em_conversa','interessado','pre_reserva','paciente','perdido') NOT NULL DEFAULT 'novo',
  tentativas_retomada   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  proxima_retomada_em   DATETIME NULL,
  opt_out_em            DATETIME NULL COMMENT 'Pediu para não receber mensagens proativas',
  criado_em             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_contato_em     DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_contatos_tel (clinica_id, telefone_e164),
  KEY idx_contatos_retomada (clinica_id, proxima_retomada_em),
  CONSTRAINT fk_contatos_clinica  FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT fk_contatos_paciente FOREIGN KEY (paciente_id) REFERENCES pacientes (id),
  CONSTRAINT fk_contatos_condicao FOREIGN KEY (condicao_origem_id) REFERENCES condicoes_acesso (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 6. CONVERSAS (estado explícito, memória curta + resumo + fatos)
-- =====================================================================

CREATE TABLE IF NOT EXISTS conversas (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id              INT UNSIGNED NOT NULL,
  agente_id               INT UNSIGNED NOT NULL,
  contato_id              INT UNSIGNED NOT NULL,
  estado                  ENUM('novo_contato','em_acolhimento','recebendo_orientacoes','interessado_agendar',
                               'aguardando_escolha_horario','aguardando_cadastro','pre_reserva_ativa',
                               'aguardando_pagamento','agendamento_confirmado','aguardando_resposta',
                               'lista_espera','atendimento_humano','encerrado') NOT NULL DEFAULT 'novo_contato',
  estado_anterior         VARCHAR(40) NULL COMMENT 'Para retomar após atendimento humano',
  modo                    ENUM('agente','humano') NOT NULL DEFAULT 'agente',
  humano_usuario_id       INT UNSIGNED NULL,
  humano_motivo           VARCHAR(255) NULL,
  humano_desde            DATETIME NULL,
  condicao_contexto_id    INT UNSIGNED NULL COMMENT 'Condição ativa nesta conversa; NULL = padrão (particular)',
  psicologa_contexto_id   INT UNSIGNED NULL,
  resumo                  TEXT NULL COMMENT 'Resumo rolante gerado pelo modelo auxiliar',
  resumo_ate_mensagem_id  BIGINT UNSIGNED NULL,
  janela_cliente_ate      DATETIME NULL COMMENT 'Fim da janela de 24 h do WhatsApp (mensagem livre)',
  processando_desde       DATETIME NULL COMMENT 'Trava de processamento (evita respostas duplicadas)',
  ultima_mensagem_em      DATETIME NULL,
  encerrada_em            DATETIME NULL,
  criado_em               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_conversas_contato (contato_id, encerrada_em),
  KEY idx_conversas_fila (clinica_id, modo, estado),
  CONSTRAINT fk_conv_clinica   FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT fk_conv_agente    FOREIGN KEY (agente_id)  REFERENCES agentes (id),
  CONSTRAINT fk_conv_contato   FOREIGN KEY (contato_id) REFERENCES contatos (id),
  CONSTRAINT fk_conv_humano    FOREIGN KEY (humano_usuario_id) REFERENCES usuarios (id),
  CONSTRAINT fk_conv_condicao  FOREIGN KEY (condicao_contexto_id) REFERENCES condicoes_acesso (id),
  CONSTRAINT fk_conv_psicologa FOREIGN KEY (psicologa_contexto_id) REFERENCES psicologas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Fatos já coletados: o agente consulta em vez de perguntar de novo.
CREATE TABLE IF NOT EXISTS conversa_fatos (
  conversa_id    INT UNSIGNED NOT NULL,
  chave          VARCHAR(50)  NOT NULL COMMENT 'nome_preferido, para_quem, idade, servico_interesse, disponibilidade...',
  valor          VARCHAR(500) NOT NULL,
  origem         ENUM('contato','sistema','humano') NOT NULL DEFAULT 'contato',
  atualizado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (conversa_id, chave),
  CONSTRAINT fk_cfato_conversa FOREIGN KEY (conversa_id) REFERENCES conversas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS mensagens (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id      INT UNSIGNED NOT NULL,
  conversa_id     INT UNSIGNED NOT NULL,
  wa_message_id   VARCHAR(100) NULL COMMENT 'Deduplicação de webhooks da Meta',
  direcao         ENUM('entrada','saida') NOT NULL,
  autor           ENUM('contato','agente','humano','sistema') NOT NULL,
  tipo            ENUM('texto','audio','imagem','documento','botao','template','outro') NOT NULL DEFAULT 'texto',
  conteudo_crypt  MEDIUMTEXT NULL,
  lote_id         BIGINT UNSIGNED NULL COMMENT 'Agrupa mensagens consecutivas processadas numa única chamada',
  status          ENUM('recebida','pendente','processada','ignorada','enviada','entregue','lida','falhou') NOT NULL,
  criado_em       DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uq_msg_wa (wa_message_id),
  KEY idx_msg_conversa (conversa_id, id),
  KEY idx_msg_pendentes (conversa_id, status),
  CONSTRAINT fk_msg_clinica  FOREIGN KEY (clinica_id)  REFERENCES clinicas (id),
  CONSTRAINT fk_msg_conversa FOREIGN KEY (conversa_id) REFERENCES conversas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS conversa_eventos (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  conversa_id  INT UNSIGNED NOT NULL,
  tipo         ENUM('transicao_estado','handoff','devolucao','alerta_risco','ferramenta','bloqueio_regra','erro') NOT NULL,
  de           VARCHAR(60) NULL,
  para         VARCHAR(60) NULL,
  motivo       VARCHAR(255) NULL,
  ator         ENUM('agente','sistema','usuario') NOT NULL,
  usuario_id   INT UNSIGNED NULL,
  dados        JSON NULL,
  criado_em    DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_cev_conversa (conversa_id, criado_em),
  CONSTRAINT fk_cev_conversa FOREIGN KEY (conversa_id) REFERENCES conversas (id),
  CONSTRAINT ck_cev_json     CHECK (dados IS NULL OR JSON_VALID(dados))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS alertas_risco (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id       INT UNSIGNED NOT NULL,
  conversa_id      INT UNSIGNED NOT NULL,
  nivel            ENUM('atencao','risco_imediato') NOT NULL,
  detectado_por    ENUM('regra','classificador','agente','humano') NOT NULL,
  notificado_para  VARCHAR(255) NULL,
  notificado_em    DATETIME NULL,
  reconhecido_por  INT UNSIGNED NULL,
  reconhecido_em   DATETIME NULL,
  criado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_alertas_abertos (clinica_id, reconhecido_em),
  CONSTRAINT fk_alerta_clinica  FOREIGN KEY (clinica_id)  REFERENCES clinicas (id),
  CONSTRAINT fk_alerta_conversa FOREIGN KEY (conversa_id) REFERENCES conversas (id),
  CONSTRAINT fk_alerta_usuario  FOREIGN KEY (reconhecido_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Custo e telemetria de IA por clínica/agente/conversa.
CREATE TABLE IF NOT EXISTS llm_chamadas (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id            INT UNSIGNED NOT NULL,
  agente_id             INT UNSIGNED NULL,
  conversa_id           INT UNSIGNED NULL,
  finalidade            ENUM('conversa','classificacao_risco','deteccao_origem','resumo','redacao_template','teste') NOT NULL,
  modelo                VARCHAR(80) NOT NULL,
  tokens_entrada        INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_saida          INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_cache_leitura  INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_cache_escrita  INT UNSIGNED NOT NULL DEFAULT 0,
  custo_estimado_usd    DECIMAL(12,6) NOT NULL DEFAULT 0,
  latencia_ms           INT UNSIGNED NULL,
  ferramentas           JSON NULL,
  erro                  VARCHAR(255) NULL,
  criado_em             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_llm_custos (clinica_id, criado_em),
  KEY idx_llm_conversa (conversa_id),
  CONSTRAINT fk_llm_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 7. AGENDA
--    Contrato = acordo de atendimento (avulso, mensalidade, pacote).
--    Ciclo    = período de mensalidade (30 dias + janela de reposição).
--    Sessão   = cada encontro na agenda (uma por etapa do formato).
--    Substitui series_recorrencia.
-- =====================================================================

CREATE TABLE IF NOT EXISTS disponibilidades (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id    INT UNSIGNED NOT NULL,
  psicologa_id  INT UNSIGNED NOT NULL,
  dia_semana    TINYINT UNSIGNED NOT NULL COMMENT '0=Dom ... 6=Sáb',
  hora_inicio   TIME NOT NULL,
  hora_fim      TIME NOT NULL,
  modalidade    ENUM('presencial','online','ambas') NOT NULL DEFAULT 'ambas',
  sala_id       INT UNSIGNED NULL,
  servicos      JSON NULL COMMENT 'Restringe a janela a certos servico_id; NULL = todos',
  PRIMARY KEY (id),
  KEY idx_disp_psicologa (psicologa_id, dia_semana),
  CONSTRAINT fk_disp_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_disp_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_disp_sala      FOREIGN KEY (sala_id)      REFERENCES salas (id),
  CONSTRAINT ck_disp_horas     CHECK (hora_fim > hora_inicio AND dia_semana <= 6)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS bloqueios (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id       INT UNSIGNED NOT NULL,
  psicologa_id     INT UNSIGNED NULL,
  sala_id          INT UNSIGNED NULL,
  inicio           DATETIME NOT NULL,
  fim              DATETIME NOT NULL,
  motivo           VARCHAR(255) NULL,
  google_event_id  VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_bloq_psicologa (psicologa_id, inicio),
  KEY idx_bloq_sala (sala_id, inicio),
  CONSTRAINT fk_bloq_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_bloq_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_bloq_sala      FOREIGN KEY (sala_id)      REFERENCES salas (id),
  CONSTRAINT ck_bloq_periodo   CHECK (fim > inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS contratos (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id     INT UNSIGNED NOT NULL,
  paciente_id    INT UNSIGNED NOT NULL,
  psicologa_id   INT UNSIGNED NOT NULL,
  oferta_id      INT UNSIGNED NOT NULL,
  tipo           ENUM('avulso','mensalidade','pacote') NOT NULL,
  modalidade     ENUM('presencial','online') NOT NULL,
  sala_id        INT UNSIGNED NULL,
  dia_semana     TINYINT UNSIGNED NULL COMMENT 'Horário regular (mensalidade)',
  hora_inicio    TIME NULL,
  frequencia     ENUM('semanal','quinzenal') NULL,
  data_inicio    DATE NOT NULL,
  data_fim       DATE NULL,
  status         ENUM('pre_reserva','ativo','pausado','encerrado','cancelado') NOT NULL DEFAULT 'pre_reserva',
  origem         ENUM('painel','agente') NOT NULL DEFAULT 'painel',
  criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_contr_paciente (paciente_id, status),
  KEY idx_contr_psicologa (psicologa_id, status),
  CONSTRAINT fk_contr_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_contr_paciente  FOREIGN KEY (paciente_id)  REFERENCES pacientes (id),
  CONSTRAINT fk_contr_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_contr_oferta    FOREIGN KEY (oferta_id)    REFERENCES ofertas (id),
  CONSTRAINT fk_contr_sala      FOREIGN KEY (sala_id)      REFERENCES salas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS ciclos (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contrato_id        INT UNSIGNED NOT NULL,
  numero             SMALLINT UNSIGNED NOT NULL,
  inicio             DATE NOT NULL,
  fim                DATE NOT NULL COMMENT 'inicio + politica mensalidade.ciclo_dias',
  fim_reposicao      DATE NOT NULL COMMENT 'fim + politica mensalidade.janela_reposicao_dias',
  sessoes_previstas  TINYINT UNSIGNED NOT NULL,
  status             ENUM('aguardando_pagamento','aberto','em_reposicao','fechado','cancelado') NOT NULL DEFAULT 'aguardando_pagamento',
  PRIMARY KEY (id),
  UNIQUE KEY uq_ciclo (contrato_id, numero),
  CONSTRAINT fk_ciclo_contrato FOREIGN KEY (contrato_id) REFERENCES contratos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS sessoes (
  id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id              INT UNSIGNED NOT NULL,
  contrato_id             INT UNSIGNED NOT NULL,
  ciclo_id                INT UNSIGNED NULL,
  etapa_ordem             TINYINT UNSIGNED NOT NULL DEFAULT 1,
  paciente_id             INT UNSIGNED NOT NULL,
  psicologa_id            INT UNSIGNED NOT NULL,
  sala_id                 INT UNSIGNED NULL,
  modalidade              ENUM('presencial','online') NOT NULL,
  inicio                  DATETIME NOT NULL,
  fim                     DATETIME NOT NULL COMMENT 'Gravado no agendamento',
  ocupado_ate             DATETIME NOT NULL COMMENT 'fim + intervalo da etapa; usado no cálculo de conflito',
  status                  ENUM('pre_reservada','pendente_aprovacao','agendada','confirmada','realizada',
                               'falta','cancelada_paciente','cancelada_paciente_tardio','cancelada_clinica',
                               'expirada') NOT NULL DEFAULT 'pre_reservada',
  pre_reserva_expira_em   DATETIME NULL,
  conta_como_realizada    TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Falta/cancelamento tardio conforme política',
  reposicao_de_sessao_id  INT UNSIGNED NULL,
  valor_paciente          DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Congelado no agendamento (0 quando cobrado por ciclo)',
  valor_terceiro          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  numero_autorizacao      VARCHAR(50) NULL,
  meet_link               VARCHAR(500) NULL,
  google_event_id         VARCHAR(255) NULL,
  google_psi_event_id     VARCHAR(255) NULL,
  origem                  ENUM('painel','agente','automacao') NOT NULL DEFAULT 'painel',
  cancelada_em            DATETIME NULL,
  cancelada_por           ENUM('paciente','psicologa','clinica','sistema') NULL,
  motivo_cancelamento     VARCHAR(500) NULL,
  criado_por_usuario_id   INT UNSIGNED NULL COMMENT 'NULL quando criado pelo agente/sistema',
  criado_em               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ses_psicologa (psicologa_id, inicio, ocupado_ate),
  KEY idx_ses_sala (sala_id, inicio, ocupado_ate),
  KEY idx_ses_paciente (paciente_id, inicio),
  KEY idx_ses_expiracao (status, pre_reserva_expira_em),
  KEY idx_ses_contrato (contrato_id),
  KEY idx_ses_ciclo (ciclo_id),
  CONSTRAINT fk_ses_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_ses_contrato  FOREIGN KEY (contrato_id)  REFERENCES contratos (id),
  CONSTRAINT fk_ses_ciclo     FOREIGN KEY (ciclo_id)     REFERENCES ciclos (id),
  CONSTRAINT fk_ses_paciente  FOREIGN KEY (paciente_id)  REFERENCES pacientes (id),
  CONSTRAINT fk_ses_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_ses_sala      FOREIGN KEY (sala_id)      REFERENCES salas (id),
  CONSTRAINT fk_ses_reposicao FOREIGN KEY (reposicao_de_sessao_id) REFERENCES sessoes (id),
  CONSTRAINT fk_ses_usuario   FOREIGN KEY (criado_por_usuario_id) REFERENCES usuarios (id),
  CONSTRAINT ck_ses_periodo   CHECK (fim > inicio AND ocupado_ate >= fim),
  CONSTRAINT ck_ses_prereserva CHECK (status <> 'pre_reservada' OR pre_reserva_expira_em IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS lista_espera (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id    INT UNSIGNED NOT NULL,
  contato_id    INT UNSIGNED NOT NULL COMMENT 'Interessado ainda não precisa ser paciente',
  paciente_id   INT UNSIGNED NULL,
  servico_id    INT UNSIGNED NOT NULL,
  condicao_id   INT UNSIGNED NULL,
  psicologa_id  INT UNSIGNED NULL,
  preferencias  JSON NULL COMMENT '{"dias":[1,3],"faixas":[["18:00","21:00"]],"modalidade":"online"}',
  status        ENUM('aguardando','vaga_oferecida','atendido','desistiu','expirado') NOT NULL DEFAULT 'aguardando',
  oferecida_em  DATETIME NULL,
  criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_le_busca (clinica_id, status, servico_id),
  CONSTRAINT fk_le_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_le_contato   FOREIGN KEY (contato_id)   REFERENCES contatos (id),
  CONSTRAINT fk_le_paciente  FOREIGN KEY (paciente_id)  REFERENCES pacientes (id),
  CONSTRAINT fk_le_servico   FOREIGN KEY (servico_id)   REFERENCES servicos (id),
  CONSTRAINT fk_le_condicao  FOREIGN KEY (condicao_id)  REFERENCES condicoes_acesso (id),
  CONSTRAINT fk_le_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT ck_le_json      CHECK (preferencias IS NULL OR JSON_VALID(preferencias))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 8. FINANCEIRO
-- =====================================================================

CREATE TABLE IF NOT EXISTS cobrancas (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id       INT UNSIGNED NOT NULL,
  paciente_id      INT UNSIGNED NULL,
  condicao_id      INT UNSIGNED NULL,
  contrato_id      INT UNSIGNED NULL,
  ciclo_id         INT UNSIGNED NULL,
  sessao_id        INT UNSIGNED NULL,
  pagador          ENUM('paciente','terceiro') NOT NULL DEFAULT 'paciente',
  valor            DECIMAL(10,2) NOT NULL,
  vencimento       DATETIME NOT NULL COMMENT 'Para pré-reserva = expiração da reserva',
  status           ENUM('aberta','paga','vencida','cancelada','estornada') NOT NULL DEFAULT 'aberta',
  metodo           ENUM('pix','link','cartao','dinheiro','transferencia','outro') NULL,
  gateway          VARCHAR(40) NULL,
  gateway_ref      VARCHAR(120) NULL,
  link_pagamento   VARCHAR(500) NULL,
  pago_em          DATETIME NULL,
  validacao        ENUM('gateway','manual') NULL,
  validado_por     INT UNSIGNED NULL,
  comprovante_path VARCHAR(255) NULL COMMENT 'Comprovante enviado pelo paciente (validação manual)',
  criado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cob_gateway (gateway, gateway_ref),
  KEY idx_cob_status (clinica_id, status, vencimento),
  CONSTRAINT fk_cob_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_cob_paciente  FOREIGN KEY (paciente_id)  REFERENCES pacientes (id),
  CONSTRAINT fk_cob_condicao  FOREIGN KEY (condicao_id)  REFERENCES condicoes_acesso (id),
  CONSTRAINT fk_cob_contrato  FOREIGN KEY (contrato_id)  REFERENCES contratos (id),
  CONSTRAINT fk_cob_ciclo     FOREIGN KEY (ciclo_id)     REFERENCES ciclos (id),
  CONSTRAINT fk_cob_sessao    FOREIGN KEY (sessao_id)    REFERENCES sessoes (id),
  CONSTRAINT fk_cob_validador FOREIGN KEY (validado_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS repasses (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id       INT UNSIGNED NOT NULL,
  psicologa_id     INT UNSIGNED NOT NULL,
  competencia      CHAR(7) NOT NULL COMMENT 'AAAA-MM',
  valor_bruto      DECIMAL(10,2) NOT NULL,
  valor_clinica    DECIMAL(10,2) NOT NULL,
  valor_psicologa  DECIMAL(10,2) NOT NULL,
  status           ENUM('calculado','pago') NOT NULL DEFAULT 'calculado',
  pago_em          DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_repasse (psicologa_id, competencia),
  CONSTRAINT fk_rep_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_rep_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 9. AUTOMAÇÕES E MENSAGENS-MODELO (sem IA)
-- =====================================================================

CREATE TABLE IF NOT EXISTS modelos_mensagem (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id           INT UNSIGNED NOT NULL,
  agente_id            INT UNSIGNED NULL COMMENT 'NULL = vale para todos os agentes da clínica',
  chave                VARCHAR(60) NOT NULL COMMENT 'lembrete_sessao, pre_reserva_expirando, retomada_1, ...',
  wa_template_nome     VARCHAR(120) NULL COMMENT 'Template aprovado na Meta (fora da janela de 24 h)',
  wa_categoria         ENUM('utility','marketing','authentication') NULL,
  idioma               VARCHAR(10) NOT NULL DEFAULT 'pt_BR',
  corpo                TEXT NOT NULL COMMENT 'Com variáveis {{nome}}, {{data}}, {{hora}}...',
  variaveis            JSON NULL,
  ativo                TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_modelo (clinica_id, agente_id, chave),
  CONSTRAINT fk_mod_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT fk_mod_agente  FOREIGN KEY (agente_id)  REFERENCES agentes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS envios_agendados (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id          INT UNSIGNED NOT NULL,
  contato_id          INT UNSIGNED NOT NULL,
  conversa_id         INT UNSIGNED NULL,
  modelo_id           INT UNSIGNED NOT NULL,
  gatilho             ENUM('lembrete_sessao','confirmacao_semanal','pre_reserva_expirando','pre_reserva_expirada',
                           'pagamento_confirmado','retomada_interessado','vaga_liberada','ciclo_vencendo',
                           'aviso_humano','outro') NOT NULL,
  referencia_tipo     VARCHAR(30) NULL COMMENT 'sessao, ciclo, cobranca, lista_espera...',
  referencia_id       INT UNSIGNED NULL,
  variaveis           JSON NULL,
  agendado_para       DATETIME NOT NULL,
  status              ENUM('pendente','enviado','cancelado','falhou') NOT NULL DEFAULT 'pendente',
  chave_idempotencia  VARCHAR(150) NOT NULL COMMENT 'Ex.: lembrete_sessao:1234:24h — impede duplicidade',
  tentativas          TINYINT UNSIGNED NOT NULL DEFAULT 0,
  enviado_em          DATETIME NULL,
  erro                VARCHAR(255) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_envio_idem (clinica_id, chave_idempotencia),
  KEY idx_envio_fila (status, agendado_para),
  CONSTRAINT fk_env_clinica  FOREIGN KEY (clinica_id)  REFERENCES clinicas (id),
  CONSTRAINT fk_env_contato  FOREIGN KEY (contato_id)  REFERENCES contatos (id),
  CONSTRAINT fk_env_conversa FOREIGN KEY (conversa_id) REFERENCES conversas (id),
  CONSTRAINT fk_env_modelo   FOREIGN KEY (modelo_id)   REFERENCES modelos_mensagem (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 10. ÁREA CLÍNICA (isolada: nunca acessada pelo agente nem enviada ao LLM)
-- =====================================================================

CREATE TABLE IF NOT EXISTS prontuarios (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id    INT UNSIGNED NOT NULL,
  paciente_id   INT UNSIGNED NOT NULL,
  psicologa_id  INT UNSIGNED NOT NULL,
  status        ENUM('ativo','encerrado','arquivado') NOT NULL DEFAULT 'ativo',
  encerrado_em  DATETIME NULL,
  retencao_ate  DATE NULL COMMENT 'Mínimo de 5 anos após o encerramento',
  criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pront_paciente (paciente_id),
  CONSTRAINT fk_pront_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_pront_paciente  FOREIGN KEY (paciente_id)  REFERENCES pacientes (id),
  CONSTRAINT fk_pront_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS anamneses (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  prontuario_id    INT UNSIGNED NOT NULL,
  psicologa_id     INT UNSIGNED NOT NULL,
  conteudo_crypt   MEDIUMTEXT NOT NULL COMMENT 'JSON com os blocos, criptografado (inclui composição familiar)',
  assinado_em      DATETIME NULL,
  crp_assinatura   VARCHAR(30) NULL,
  criado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em    DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_anam_pront (prontuario_id),
  CONSTRAINT fk_anam_pront     FOREIGN KEY (prontuario_id) REFERENCES prontuarios (id),
  CONSTRAINT fk_anam_psicologa FOREIGN KEY (psicologa_id)  REFERENCES psicologas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS evolucoes (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  prontuario_id    INT UNSIGNED NOT NULL,
  sessao_id        INT UNSIGNED NULL,
  psicologa_id     INT UNSIGNED NOT NULL,
  texto_crypt      MEDIUMTEXT NOT NULL,
  assinado_em      DATETIME NULL,
  criado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em    DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_evo_pront (prontuario_id, criado_em),
  CONSTRAINT fk_evo_pront     FOREIGN KEY (prontuario_id) REFERENCES prontuarios (id),
  CONSTRAINT fk_evo_sessao    FOREIGN KEY (sessao_id)     REFERENCES sessoes (id),
  CONSTRAINT fk_evo_psicologa FOREIGN KEY (psicologa_id)  REFERENCES psicologas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Substitui `atestados`, com os tipos da Res. CFP 06/2019.
CREATE TABLE IF NOT EXISTS documentos_emitidos (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id        INT UNSIGNED NOT NULL,
  paciente_id       INT UNSIGNED NOT NULL,
  psicologa_id      INT UNSIGNED NOT NULL,
  sessao_id         INT UNSIGNED NULL,
  tipo              ENUM('declaracao','atestado_psicologico','relatorio','relatorio_multiprofissional','laudo','parecer',
                         'encaminhamento','outro') NOT NULL,
  finalidade        VARCHAR(200) NULL,
  data_atendimento  DATE NULL COMMENT 'Usado na página pública de verificação',
  hora_inicio       TIME NULL,
  hora_fim          TIME NULL,
  hash_verificacao  CHAR(64) NOT NULL,
  arquivo_path      VARCHAR(255) NULL,
  gerado_por        INT UNSIGNED NOT NULL,
  gerado_em         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_doc_hash (hash_verificacao),
  CONSTRAINT fk_doc_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas (id),
  CONSTRAINT fk_doc_paciente  FOREIGN KEY (paciente_id)  REFERENCES pacientes (id),
  CONSTRAINT fk_doc_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas (id),
  CONSTRAINT fk_doc_sessao    FOREIGN KEY (sessao_id)    REFERENCES sessoes (id),
  CONSTRAINT fk_doc_usuario   FOREIGN KEY (gerado_por)   REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS acessos_prontuario (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  prontuario_id  INT UNSIGNED NOT NULL,
  usuario_id     INT UNSIGNED NOT NULL,
  acao           ENUM('leitura','criacao','edicao','assinatura','exportacao') NOT NULL,
  ip             VARCHAR(45) NULL,
  criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_acp_pront (prontuario_id, criado_em),
  CONSTRAINT fk_acp_pront   FOREIGN KEY (prontuario_id) REFERENCES prontuarios (id),
  CONSTRAINT fk_acp_usuario FOREIGN KEY (usuario_id)    REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================================
-- 11. AUDITORIA
-- =====================================================================

CREATE TABLE IF NOT EXISTS auditoria (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  clinica_id   INT UNSIGNED NOT NULL,
  ator_tipo    ENUM('usuario','agente','sistema') NOT NULL,
  ator_id      INT UNSIGNED NULL,
  acao         VARCHAR(100) NOT NULL,
  entidade     VARCHAR(100) NOT NULL,
  entidade_id  VARCHAR(50)  NULL,
  antes        JSON NULL,
  depois       JSON NULL,
  criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_aud_entidade (entidade, entidade_id),
  KEY idx_aud_clinica (clinica_id, criado_em),
  CONSTRAINT fk_aud_clinica FOREIGN KEY (clinica_id) REFERENCES clinicas (id),
  CONSTRAINT ck_aud_json CHECK ((antes IS NULL OR JSON_VALID(antes)) AND (depois IS NULL OR JSON_VALID(depois)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- SEED DO SISTEMA (genérico, vale para todas as clínicas)
-- =====================================================================

INSERT INTO publicos (codigo, nome, ordem) VALUES
 ('infantil','Crianças',1),('adolescente','Adolescentes',2),('adulto','Adultos',3),
 ('idoso','Pessoas idosas',4),('casal','Casais',5),('familia','Famílias',6);

INSERT INTO politica_definicoes (chave, categoria, tipo_valor, unidade, opcoes, valor_padrao, escopos, descricao) VALUES
-- agenda
('agenda.max_horarios_oferecidos','agenda','inteiro',NULL,NULL,'3','clinica,psicologa','Máximo de opções de horário apresentadas de uma vez'),
('agenda.antecedencia_minima_agendamento_h','agenda','inteiro','horas',NULL,'12','clinica,psicologa,servico','Menor antecedência para marcar'),
('agenda.horizonte_busca_dias','agenda','inteiro','dias',NULL,'21','clinica,psicologa','Até quantos dias à frente buscar horários'),
('agenda.passo_slots_min','agenda','inteiro','minutos',NULL,'10','clinica','Granularidade dos horários candidatos'),
('agenda.exige_confirmacao_humana','agenda','booleano',NULL,NULL,'false','clinica,servico,condicao,oferta','Agendamento pelo agente nasce pendente de aprovação'),
-- pré-reserva e pagamento
('pre_reserva.ativa','pre_reserva','booleano',NULL,NULL,'true','clinica,servico,condicao,oferta','Horário fica bloqueado até a confirmação'),
('pre_reserva.validade_h','pre_reserva','inteiro','horas',NULL,'24','clinica,servico,condicao,oferta','Tempo de bloqueio antes de liberar o horário'),
('pre_reserva.aviso_antes_expirar_h','pre_reserva','inteiro','horas',NULL,'4','clinica','Aviso ao paciente antes de a pré-reserva expirar (0 = não avisa)'),
('pagamento.antecipado','pagamento','booleano',NULL,NULL,'true','clinica,servico,condicao,oferta','Confirmação só após pagamento validado'),
('pagamento.validacao','pagamento','enum',NULL,'["gateway","manual","ambos"]','"ambos"','clinica','Como o pagamento é validado'),
('pagamento.instrucoes','pagamento','texto',NULL,NULL,'""','clinica,condicao','Texto de orientação de pagamento (chave Pix, link...)'),
-- cancelamento e reposição
('cancelamento.antecedencia_minima_h','cancelamento','inteiro','horas',NULL,'24','clinica,servico,condicao,oferta','Antecedência mínima para cancelar/remarcar sem perda'),
('cancelamento.tardio_conta_como_realizada','cancelamento','booleano',NULL,NULL,'true','clinica,servico,condicao,oferta','Cancelamento tardio conta como sessão realizada'),
('cancelamento.falta_conta_como_realizada','cancelamento','booleano',NULL,NULL,'true','clinica,servico,condicao,oferta','Falta conta como sessão realizada'),
('cancelamento.reposicao_se_profissional_cancela','cancelamento','booleano',NULL,NULL,'true','clinica,psicologa','Oferecer reposição quando a profissional desmarca'),
('cancelamento.agente_pode_cancelar','cancelamento','booleano',NULL,NULL,'true','clinica,condicao','Agente executa cancelamento ou só encaminha'),
-- mensalidade
('mensalidade.ciclo_dias','mensalidade','inteiro','dias',NULL,'30','clinica,oferta','Duração do ciclo de mensalidade'),
('mensalidade.janela_reposicao_dias','mensalidade','inteiro','dias',NULL,'7','clinica,oferta','Dias extras para reposições do ciclo'),
('mensalidade.acumula_sessoes','mensalidade','booleano',NULL,NULL,'false','clinica,oferta','Sessões não usadas passam para o próximo ciclo'),
-- comunicação
('comunicacao.lembrete_antecedencia_h','comunicacao','inteiro','horas',NULL,'24','clinica,psicologa','Lembrete antes da sessão (0 = desligado)'),
('comunicacao.confirmacao_semanal','comunicacao','json',NULL,NULL,'{"ativa":false,"dia_semana":5,"hora":"10:00"}','clinica,psicologa','Confirmação semanal das sessões da semana seguinte'),
('comunicacao.horario_funcionamento','comunicacao','json',NULL,NULL,'{"24h":true}','clinica','Quando o agente responde; fora disso, mensagem de ausência'),
('comunicacao.horario_humano','comunicacao','json',NULL,NULL,'{"seg-sex":["08:00","18:00"]}','clinica','Quando há humano para receber transferências'),
('comunicacao.agrupamento_segundos','comunicacao','inteiro','segundos',NULL,'12','clinica','Espera por mensagens consecutivas antes de responder'),
-- retomada
('retomada.ativa','retomada','booleano',NULL,NULL,'true','clinica','Retomar contato de interessados que pararam de responder'),
('retomada.tentativas_h','retomada','json','horas',NULL,'[24, 168]','clinica','Momentos das tentativas após o silêncio (24 h e 7 dias)'),
-- agente
('agente.audio','agente','enum',NULL,'["transcrever","transferir_humano","pedir_texto"]','"pedir_texto"','clinica','O que fazer com áudios'),
('agente.informa_preco_sem_cadastro','agente','booleano',NULL,NULL,'true','clinica','Responde preço sem exigir dados pessoais'),
('agente.max_turnos_contexto','agente','inteiro',NULL,NULL,'12','clinica','Mensagens recentes enviadas ao modelo (o resto vai em resumo)'),
('agente.falhas_ate_transferir','agente','inteiro',NULL,NULL,'2','clinica','Falhas na mesma tarefa antes de transferir'),
-- cadastro
('cadastro.idade_minima','cadastro','inteiro','anos',NULL,'18','clinica,psicologa,servico','Idade mínima atendida sem fluxo de responsável'),
('cadastro.consentimento_obrigatorio','cadastro','booleano',NULL,NULL,'true','clinica','Exige aceite do aviso de privacidade antes do cadastro'),
-- segurança
('seguranca.contatos_emergencia','seguranca','json',NULL,NULL,'[{"nome":"CVV","telefone":"188","obs":"24 horas, ligação gratuita"},{"nome":"SAMU","telefone":"192"}]','clinica','Contatos informados em situação de risco'),
('seguranca.notificar_risco_para','seguranca','enum',NULL,'["psicologa_responsavel","destino_humano","ambos"]','"ambos"','clinica','Quem recebe o alerta de risco');
