-- PsiAiCo — Schema v2 (SaaS)
-- Ordem de criação: cada tabela só referencia tabelas já criadas acima.
-- Sem ALTER TABLE ao final — todas as FKs são inline.
-- Execute: Query → Execute All (Ctrl+Shift+Enter) no Workbench.

CREATE DATABASE IF NOT EXISTS psiaico
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE psiaico;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ============================================================
-- Nível 0 — sem dependências
-- ============================================================

CREATE TABLE IF NOT EXISTS clinicas (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome      VARCHAR(255) NOT NULL,
    slug      VARCHAR(100) NOT NULL UNIQUE,
    plano     ENUM('basico','profissional','enterprise') NOT NULL DEFAULT 'profissional',
    ativo     TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Nível 1 — dependem apenas de clinicas
-- ============================================================

CREATE TABLE IF NOT EXISTS psicologas (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id         INT UNSIGNED NOT NULL,
    nome_exibicao      VARCHAR(255) NOT NULL,
    crp                VARCHAR(30)  NOT NULL,
    telefone_whatsapp  VARCHAR(20)  NULL,
    email              VARCHAR(255) NULL,
    genero             ENUM('feminino','masculino','nao_binario') NULL,
    especialidades     JSON         NULL COMMENT 'Array de strings — especialidades CFP (Res. 23/2022)',
    atende_online      TINYINT(1)   NOT NULL DEFAULT 0,
    atende_presencial  TINYINT(1)   NOT NULL DEFAULT 1,
    percentual_repasse DECIMAL(5,2) NOT NULL DEFAULT 50.00,
    ativo              TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_psi_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS salas (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id INT UNSIGNED NOT NULL,
    nome       VARCHAR(100) NOT NULL,
    ativo      TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT fk_sal_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tipos_atendimento (
    id                       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id               INT UNSIGNED NOT NULL,
    nome                     VARCHAR(100) NOT NULL,
    duracao_min              SMALLINT UNSIGNED NOT NULL,
    intervalo_apos_min       SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    valor_padrao             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    permite_recorrencia      TINYINT(1)    NOT NULL DEFAULT 1,
    exige_elegibilidade      TINYINT(1)    NOT NULL DEFAULT 0,
    exige_confirmacao_humana TINYINT(1)    NOT NULL DEFAULT 0,
    ativo                    TINYINT(1)    NOT NULL DEFAULT 1,
    CONSTRAINT fk_tip_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convenios (
    id                     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id             INT UNSIGNED NOT NULL,
    nome                   VARCHAR(255) NOT NULL,
    apelidos               JSON         NULL,
    codigo_link            VARCHAR(50)  NULL UNIQUE,
    categoria              ENUM('plano_saude','plataforma','empresa','outro') NOT NULL DEFAULT 'outro',
    forma_cobranca         ENUM('paciente_paga_clinica','convenio_paga_clinica',
                                'coparticipacao','pago_na_plataforma') NOT NULL,
    exige_autorizacao      TINYINT(1)   NOT NULL DEFAULT 0,
    limite_sessoes_periodo SMALLINT UNSIGNED NULL,
    periodo_limite         ENUM('mes','ano') NULL,
    prazo_pagamento_dias   SMALLINT UNSIGNED NULL,
    instrucoes_agente      TEXT         NULL,
    encaminhamento         ENUM('agente','humano') NOT NULL DEFAULT 'agente',
    ativo                  TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT fk_con_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS abordagens (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id        INT UNSIGNED NOT NULL,
    nome              VARCHAR(100) NOT NULL,
    descricao_publica TEXT         NULL,
    publicos          JSON         NULL COMMENT 'adulto, adolescente, infantil, casal, familia',
    generos           JSON         NULL COMMENT 'masculino, feminino, nao_binario, todos',
    ativo             TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT fk_abor_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS configuracoes (
    clinica_id INT UNSIGNED NOT NULL,
    chave      VARCHAR(100) NOT NULL,
    valor      VARCHAR(500) NOT NULL,
    descricao  VARCHAR(255) NULL,
    PRIMARY KEY (clinica_id, chave),
    CONSTRAINT fk_cfg_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auditoria (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id  INT UNSIGNED NOT NULL,
    ator        VARCHAR(50)  NOT NULL,
    acao        VARCHAR(100) NOT NULL,
    entidade    VARCHAR(100) NOT NULL,
    entidade_id VARCHAR(50)  NULL,
    antes       JSON         NULL,
    depois      JSON         NULL,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_aud_cli      (clinica_id),
    INDEX idx_aud_entidade (entidade, entidade_id),
    INDEX idx_aud_criado   (criado_em),
    CONSTRAINT fk_aud_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Nível 2 — dependem de clinicas + psicologas (usuarios vem aqui
--           para poder ter FK inline para psicologas)
-- ============================================================

CREATE TABLE IF NOT EXISTS usuarios (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id   INT UNSIGNED NULL COMMENT 'NULL = superadmin global',
    email        VARCHAR(255) NOT NULL UNIQUE,
    nome         VARCHAR(255) NOT NULL,
    senha_hash   VARCHAR(255) NOT NULL,
    perfil       ENUM('superadmin','admin','recepcao','psicologa','financeiro') NOT NULL,
    psicologa_id INT UNSIGNED NULL,
    ativo        TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usr_cli FOREIGN KEY (clinica_id)   REFERENCES clinicas(id),
    CONSTRAINT fk_usr_psi FOREIGN KEY (psicologa_id) REFERENCES psicologas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Nível 3 — dependem de psicologas + tipos/convenios/abordagens/salas
-- ============================================================

CREATE TABLE IF NOT EXISTS psicologa_tipos (
    psicologa_id   INT UNSIGNED NOT NULL,
    tipo_id        INT UNSIGNED NOT NULL,
    valor_override DECIMAL(10,2) NULL,
    PRIMARY KEY (psicologa_id, tipo_id),
    CONSTRAINT fk_pt_psi  FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_pt_tipo FOREIGN KEY (tipo_id)      REFERENCES tipos_atendimento(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS psicologa_convenios (
    psicologa_id INT UNSIGNED NOT NULL,
    convenio_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (psicologa_id, convenio_id),
    CONSTRAINT fk_pcon_psi  FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_pcon_conv FOREIGN KEY (convenio_id)  REFERENCES convenios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS psicologa_abordagens (
    psicologa_id INT UNSIGNED NOT NULL,
    abordagem_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (psicologa_id, abordagem_id),
    CONSTRAINT fk_pa_psi  FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_pa_abor FOREIGN KEY (abordagem_id) REFERENCES abordagens(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convenio_valores (
    convenio_id                  INT UNSIGNED NOT NULL,
    tipo_id                      INT UNSIGNED NOT NULL,
    valor_paciente               DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    valor_convenio               DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    percentual_repasse_psicologa DECIMAL(5,2)  NULL,
    PRIMARY KEY (convenio_id, tipo_id),
    CONSTRAINT fk_cv_conv FOREIGN KEY (convenio_id) REFERENCES convenios(id),
    CONSTRAINT fk_cv_tipo FOREIGN KEY (tipo_id)     REFERENCES tipos_atendimento(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS disponibilidades (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    psicologa_id INT UNSIGNED NOT NULL,
    dia_semana   TINYINT      NOT NULL COMMENT '0=Dom,1=Seg,...,6=Sab',
    hora_inicio  TIME         NOT NULL,
    hora_fim     TIME         NOT NULL,
    modalidade   ENUM('presencial','online','ambas') NOT NULL DEFAULT 'presencial',
    sala_id      INT UNSIGNED NULL,
    CONSTRAINT fk_disp_psi  FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_disp_sala FOREIGN KEY (sala_id)      REFERENCES salas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bloqueios (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    psicologa_id INT UNSIGNED NULL,
    sala_id      INT UNSIGNED NULL,
    inicio       DATETIME     NOT NULL,
    fim          DATETIME     NOT NULL,
    motivo       VARCHAR(255) NULL,
    CONSTRAINT fk_bloq_psi  FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_bloq_sala FOREIGN KEY (sala_id)      REFERENCES salas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Nível 4 — dependem de usuarios + psicologas + clinicas
-- ============================================================

CREATE TABLE IF NOT EXISTS pacientes (
    id                           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id                   INT UNSIGNED NOT NULL,
    contato_id                   INT UNSIGNED NULL,
    nome_registro                VARCHAR(255) NOT NULL,
    nome_social                  VARCHAR(255) NULL,
    apelido                      VARCHAR(100) NULL,
    telefone_whatsapp            VARCHAR(20)  NOT NULL,
    email                        VARCHAR(255) NULL,
    cidade                       VARCHAR(100) NULL,
    uf                           CHAR(2)      NULL,
    data_nascimento              DATE         NULL,
    cpf                          VARCHAR(14)  NULL,
    psicologa_id                 INT UNSIGNED NULL,
    elegivel_social              TINYINT(1)   NOT NULL DEFAULT 0,
    elegivel_social_aprovado_por INT UNSIGNED NULL,
    elegivel_social_aprovado_em  DATETIME     NULL,
    responsavel_nome             VARCHAR(255) NULL,
    responsavel_telefone         VARCHAR(20)  NULL,
    consentimento_lgpd_em        DATETIME     NULL,
    ativo                        TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em                    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_pac_tel_cli (telefone_whatsapp, clinica_id),
    CONSTRAINT fk_pac_cli       FOREIGN KEY (clinica_id)                   REFERENCES clinicas(id),
    CONSTRAINT fk_pac_psi       FOREIGN KEY (psicologa_id)                 REFERENCES psicologas(id),
    CONSTRAINT fk_pac_aprovador FOREIGN KEY (elegivel_social_aprovado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Nível 5 — dependem de pacientes + convenios
-- ============================================================

CREATE TABLE IF NOT EXISTS paciente_convenios (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    paciente_id        INT UNSIGNED NOT NULL,
    convenio_id        INT UNSIGNED NOT NULL,
    numero_carteirinha VARCHAR(50)  NULL,
    validade           DATE         NULL,
    principal          TINYINT(1)   NOT NULL DEFAULT 0,
    ativo              TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT fk_pc_pac FOREIGN KEY (paciente_id) REFERENCES pacientes(id),
    CONSTRAINT fk_pc_con FOREIGN KEY (convenio_id) REFERENCES convenios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Nível 6 — dependem de pacientes + psicologas + tipos + salas
-- ============================================================

CREATE TABLE IF NOT EXISTS series_recorrencia (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    paciente_id  INT UNSIGNED NOT NULL,
    psicologa_id INT UNSIGNED NOT NULL,
    tipo_id      INT UNSIGNED NOT NULL,
    sala_id      INT UNSIGNED NULL,
    modalidade   ENUM('presencial','online') NOT NULL,
    dia_semana   TINYINT      NOT NULL,
    hora_inicio  TIME         NOT NULL,
    frequencia   ENUM('semanal','quinzenal') NOT NULL DEFAULT 'semanal',
    data_inicio  DATE         NOT NULL,
    data_fim     DATE         NULL,
    ativa        TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT fk_sr_pac  FOREIGN KEY (paciente_id)  REFERENCES pacientes(id),
    CONSTRAINT fk_sr_psi  FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_sr_tipo FOREIGN KEY (tipo_id)      REFERENCES tipos_atendimento(id),
    CONSTRAINT fk_sr_sala FOREIGN KEY (sala_id)      REFERENCES salas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS lista_espera (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    paciente_id  INT UNSIGNED NOT NULL,
    psicologa_id INT UNSIGNED NULL,
    tipo_id      INT UNSIGNED NOT NULL,
    preferencias JSON         NULL,
    criado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atendido_em  DATETIME     NULL,
    CONSTRAINT fk_le_pac  FOREIGN KEY (paciente_id)  REFERENCES pacientes(id),
    CONSTRAINT fk_le_psi  FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_le_tipo FOREIGN KEY (tipo_id)      REFERENCES tipos_atendimento(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Nível 7 — sessoes (depende de tudo acima)
-- ============================================================

CREATE TABLE IF NOT EXISTS sessoes (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    serie_id             INT UNSIGNED NULL,
    paciente_id          INT UNSIGNED NOT NULL,
    psicologa_id         INT UNSIGNED NOT NULL,
    tipo_id              INT UNSIGNED NOT NULL,
    sala_id              INT UNSIGNED NULL,
    modalidade           ENUM('presencial','online') NOT NULL,
    inicio               DATETIME      NOT NULL,
    fim                  DATETIME      NOT NULL,
    status               ENUM('agendada','confirmada','realizada','falta',
                              'cancelada_paciente','cancelada_clinica','pendente_aprovacao')
                         NOT NULL DEFAULT 'agendada',
    convenio_id          INT UNSIGNED NULL,
    valor_paciente       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    valor_convenio       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    numero_autorizacao   VARCHAR(50)   NULL,
    origem               ENUM('painel','whatsapp') NOT NULL DEFAULT 'painel',
    cancelada_em         DATETIME      NULL,
    motivo_cancelamento  TEXT          NULL,
    criado_por           VARCHAR(50)   NOT NULL,
    criado_em            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ses_serie FOREIGN KEY (serie_id)    REFERENCES series_recorrencia(id),
    CONSTRAINT fk_ses_pac   FOREIGN KEY (paciente_id)  REFERENCES pacientes(id),
    CONSTRAINT fk_ses_psi   FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    CONSTRAINT fk_ses_tipo  FOREIGN KEY (tipo_id)      REFERENCES tipos_atendimento(id),
    CONSTRAINT fk_ses_sala  FOREIGN KEY (sala_id)      REFERENCES salas(id),
    CONSTRAINT fk_ses_conv  FOREIGN KEY (convenio_id)  REFERENCES convenios(id),
    INDEX idx_ses_psi_inicio  (psicologa_id, inicio, fim),
    INDEX idx_ses_sala_inicio (sala_id, inicio, fim),
    INDEX idx_ses_pac         (paciente_id),
    INDEX idx_ses_status      (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- Migrações incrementais (execute apenas se o banco já existia)
-- ============================================================

-- v2.1 — campo gênero em psicologas (profissionais)
ALTER TABLE psicologas
    ADD COLUMN IF NOT EXISTS genero ENUM('feminino','masculino','nao_binario') NULL
    AFTER email;

-- v2.2 — especialidades CFP (Resolução 23/2022) em psicologas
ALTER TABLE psicologas
    ADD COLUMN IF NOT EXISTS especialidades JSON NULL
    AFTER genero;

-- v2.4 — agente WhatsApp: conversas e deduplicação de mensagens
CREATE TABLE IF NOT EXISTS whatsapp_conversas (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id    INT UNSIGNED NOT NULL,
    telefone      VARCHAR(30)  NOT NULL,
    paciente_id   INT UNSIGNED NULL,
    historico     JSON         NULL COMMENT 'array de messages {role, content} para o Claude',
    contexto      JSON         NULL COMMENT 'dados em andamento {paciente_id, psicologa_id, tipo_id}',
    criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_tel_cli (telefone, clinica_id),
    CONSTRAINT fk_wa_cli FOREIGN KEY (clinica_id)  REFERENCES clinicas(id),
    CONSTRAINT fk_wa_pac FOREIGN KEY (paciente_id) REFERENCES pacientes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS whatsapp_mensagens (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id VARCHAR(100) NOT NULL UNIQUE COMMENT 'ID da mensagem Meta — evita processar duplicatas',
    criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2.3 — público e gêneros atendidos migrados de abordagens para psicologas
ALTER TABLE psicologas
    ADD COLUMN IF NOT EXISTS publicos JSON NULL
    COMMENT 'adulto, adolescente, infantil, casal, familia'
    AFTER especialidades;

ALTER TABLE psicologas
    ADD COLUMN IF NOT EXISTS generos_atendidos JSON NULL
    COMMENT 'masculino, feminino, nao_binario, todos'
    AFTER publicos;

