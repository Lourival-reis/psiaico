-- =====================================================================
-- PsiAiCo — Migração de dados v1 → v2
-- =====================================================================
-- Estratégia:
--   · Lê de psiaico_v1_test (banco com schema v1 + dados)
--   · Grava em psiaico_v2_test (banco com schema v2 já criado via schema_v2.sql)
--   · Referenciais cruzados: psiaico_v1_test.tabela → psiaico_v2_test.tabela
--   · UTC: todas as datas somam 3 h (Brasil sem horário de verão desde 2019)
--   · INSERT IGNORE / ON DUPLICATE KEY onde a operação é idempotente
--   · Tabelas de-para temporárias: migr_tipo, migr_serie (criadas no v2_test)
-- =====================================================================
-- ATENÇÃO — pontos que precisam de revisão manual (marcados com TODO):
--   [T1]  Classificação de tipos_atendimento (serviço vs. condição)
--   [T2]  CPF: hoje em texto aberto; v2 exige cpf_crypt + cpf_hash (PHP)
--   [T3]  Anamneses e evoluções: precisam ser recifradas na aplicação (PHP)
--   [T4]  Tokens Google (access_token, refresh_token): texto aberto → GCM
--   [T5]  wa_access_token de configuracoes: texto aberto → GCM
--   [T6]  whatsapp_contas.access_token: CBC → GCM (recifrar na aplicação)
--   [T7]  historico de whatsapp_conversas: descartado (decisão LGPD)
--   [T8]  psicologa_abordagens via JSON especialidades: lógica simplificada
-- =====================================================================

USE psiaico_v2_test;

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================================
-- 0. TABELAS DE-PARA TEMPORÁRIAS
-- =====================================================================

DROP TABLE IF EXISTS migr_tipo;
CREATE TABLE migr_tipo (
  v1_tipo_id    INT UNSIGNED NOT NULL,
  v2_servico_id INT UNSIGNED NULL COMMENT 'NULL se o tipo virou só condição',
  v2_condicao_id INT UNSIGNED NULL COMMENT 'NULL se o tipo virou só serviço',
  v2_formato_id  INT UNSIGNED NULL,
  PRIMARY KEY (v1_tipo_id)
) ENGINE=InnoDB;

DROP TABLE IF EXISTS migr_serie;
CREATE TABLE migr_serie (
  v1_serie_id    INT UNSIGNED NOT NULL,
  v2_contrato_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (v1_serie_id)
) ENGINE=InnoDB;

DROP TABLE IF EXISTS migr_convenio;
CREATE TABLE migr_convenio (
  v1_convenio_id INT UNSIGNED NOT NULL,
  v2_condicao_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (v1_convenio_id)
) ENGINE=InnoDB;

DROP TABLE IF EXISTS migr_contato;
CREATE TABLE migr_contato (
  v1_paciente_id INT UNSIGNED NOT NULL,
  v2_contato_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (v1_paciente_id)
) ENGINE=InnoDB;

DROP TABLE IF EXISTS migr_sessao_contrato;
CREATE TABLE migr_sessao_contrato (
  v1_sessao_id   INT UNSIGNED NOT NULL,
  v2_contrato_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (v1_sessao_id)
) ENGINE=InnoDB;

-- =====================================================================
-- 1. CLINICAS
-- =====================================================================

INSERT INTO psiaico_v2_test.clinicas
  (id, nome, slug, tipo, fuso_horario, plano, logo_path, wa_link_token, ativo, criado_em)
SELECT
  id,
  nome,
  slug,
  'clinica'                 AS tipo,
  'America/Sao_Paulo'       AS fuso_horario,
  plano,
  NULL                      AS logo_path,
  wa_link_token,
  ativo,
  DATE_ADD(criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.clinicas
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

-- =====================================================================
-- 2. USUARIOS
-- =====================================================================

INSERT INTO psiaico_v2_test.usuarios
  (id, clinica_id, email, nome, senha_hash, perfil, ativo, criado_em)
SELECT
  id,
  clinica_id,
  email,
  nome,
  senha_hash,
  perfil,
  ativo,
  DATE_ADD(criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.usuarios
ON DUPLICATE KEY UPDATE email = VALUES(email);

-- =====================================================================
-- 3. SALAS
-- =====================================================================

INSERT INTO psiaico_v2_test.salas (id, clinica_id, nome, ativo)
SELECT id, clinica_id, nome, ativo
FROM psiaico_v1_test.salas
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

-- =====================================================================
-- 4. PSICOLOGAS  (split: core + integracoes_google + psicologa_publicos)
-- =====================================================================

-- 4a. Core (sem colunas Google e sem publicos/generos_atendidos)
INSERT INTO psiaico_v2_test.psicologas
  (id, clinica_id, nome_exibicao, pronome_tratamento, crp,
   telefone_e164, email, genero, atende_online, atende_presencial,
   percentual_repasse, ativo, criado_em)
SELECT
  id,
  clinica_id,
  nome_exibicao,
  pronome_tratamento,
  crp,
  CASE
    WHEN telefone_whatsapp IS NULL OR telefone_whatsapp = '' THEN NULL
    WHEN REGEXP_REPLACE(CONCAT(COALESCE(NULL,''), telefone_whatsapp), '[^0-9]', '') REGEXP '^55[0-9]{10,11}$'
      THEN REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', '')
    WHEN LENGTH(REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', '')) >= 10
      THEN CONCAT('55', REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', ''))
    ELSE REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', '')
  END                       AS telefone_e164,
  email,
  genero,
  atende_online,
  atende_presencial,
  percentual_repasse,
  ativo,
  DATE_ADD(criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.psicologas
ON DUPLICATE KEY UPDATE nome_exibicao = VALUES(nome_exibicao);

-- 4b. Atualizar usuario_id na psicóloga (relação invertida)
UPDATE psiaico_v2_test.psicologas p
  JOIN psiaico_v1_test.usuarios u ON u.psicologa_id = p.id
SET p.usuario_id = u.id;

-- 4c. integracoes_google (somente se havia sync ativo + token)
-- TODO [T4]: access_token e refresh_token estão em texto aberto; recifrar com GCM na aplicação
-- Nota: integracoes_google não tem clinica_id nem criado_em no v2
INSERT IGNORE INTO psiaico_v2_test.integracoes_google
  (psicologa_id, conta_email, access_token_crypt, refresh_token_crypt,
   token_expira_em, calendar_id, sincronizacao_ativa)
SELECT
  p.id,
  p.google_account_email,
  p.google_access_token,   -- TODO [T4]: cifrar com GCM
  COALESCE(p.google_refresh_token, ''),
  CASE WHEN p.google_token_expiry IS NOT NULL
    THEN DATE_ADD(p.google_token_expiry, INTERVAL 3 HOUR)
    ELSE NULL END,
  p.google_calendar_id,
  p.google_sync_enabled
FROM psiaico_v1_test.psicologas p
WHERE p.google_sync_enabled = 1
  AND p.google_access_token IS NOT NULL;

-- 4d. psicologa_publicos (expandir JSON array ["adulto","infantil",...])
INSERT IGNORE INTO psiaico_v2_test.psicologa_publicos (psicologa_id, publico_codigo)
SELECT p.id, j.publico
FROM psiaico_v1_test.psicologas p
JOIN JSON_TABLE(
  COALESCE(p.publicos, '[]'),
  '$[*]' COLUMNS (publico VARCHAR(50) PATH '$')
) AS j
WHERE p.publicos IS NOT NULL
  AND JSON_VALID(p.publicos)
  AND j.publico IN ('adulto','adolescente','infantil','casal','familia','idoso');

-- =====================================================================
-- 5. ABORDAGENS + psicologa_abordagens
-- =====================================================================

INSERT INTO psiaico_v2_test.abordagens (id, clinica_id, nome, descricao_publica, ativo)
SELECT id, clinica_id, nome, descricao_publica, ativo
FROM psiaico_v1_test.abordagens
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

INSERT IGNORE INTO psiaico_v2_test.psicologa_abordagens (psicologa_id, abordagem_id)
SELECT psicologa_id, abordagem_id FROM psiaico_v1_test.psicologa_abordagens;

-- =====================================================================
-- 6. TIPOS_ATENDIMENTO → servicos + formatos + formato_etapas
--    ESTRATÉGIA: o nome do tipo codifica "Serviço - Formato - Condição".
--    Extrai 4 serviços canônicos pelo prefixo e cria os formatos por duração.
--    A condição (sufixo) é extraída na seção 7b, após os convenios existirem.
-- =====================================================================

-- 6a. Serviços canônicos (tabela temporária para evitar duplicatas sem UNIQUE em servicos.nome)
DROP TABLE IF EXISTS _migr_srv;
CREATE TEMPORARY TABLE _migr_srv AS
SELECT DISTINCT
  clinica_id,
  CASE
    WHEN nome LIKE 'Encontro Inicial%'   THEN 'Encontro Inicial'
    WHEN nome LIKE 'Acompanhamento%'     THEN 'Acompanhamento Psicoterapêutico'
    WHEN nome LIKE 'Psicoterapia Focal%' THEN 'Psicoterapia Focal (Terapia Breve)'
    WHEN nome LIKE 'Atendimento Focal%'  THEN 'Atendimento Focal (TSU)'
    ELSE TRIM(SUBSTRING_INDEX(nome, ' - ', 1))
  END AS nome_canonico,
  CASE WHEN nome LIKE 'Encontro Inicial%' THEN 1 ELSE 0 END AS porta_entrada,
  CASE
    WHEN nome LIKE 'Encontro Inicial%'   THEN 1
    WHEN nome LIKE 'Acompanhamento%'     THEN 2
    WHEN nome LIKE 'Psicoterapia Focal%' THEN 3
    WHEN nome LIKE 'Atendimento Focal%'  THEN 4
    ELSE 5
  END AS ordem
FROM psiaico_v1_test.tipos_atendimento;

INSERT INTO psiaico_v2_test.servicos (clinica_id, nome, porta_entrada, ativo, ordem)
SELECT clinica_id, nome_canonico, porta_entrada, 1, ordem FROM _migr_srv;

-- 6b. Formatos (um por duração distinta)
INSERT IGNORE INTO psiaico_v2_test.formatos (clinica_id, nome)
SELECT DISTINCT clinica_id, CONCAT(duracao_min, ' min') AS nome
FROM psiaico_v1_test.tipos_atendimento;

-- 6c. Formato_etapas:
-- Simples (< 90 min): 1 etapa
INSERT IGNORE INTO psiaico_v2_test.formato_etapas
  (formato_id, ordem, nome, duracao_min, intervalo_apos_min)
SELECT f.id, 1, 'Sessão', ta.duracao_min, GREATEST(COALESCE(NULLIF(ta.intervalo_apos_min,0), 10), 1)
FROM psiaico_v1_test.tipos_atendimento ta
JOIN psiaico_v2_test.formatos f
  ON f.clinica_id = ta.clinica_id AND f.nome = CONCAT(ta.duracao_min, ' min')
WHERE ta.duracao_min < 90
  AND NOT EXISTS (SELECT 1 FROM psiaico_v2_test.formato_etapas fe WHERE fe.formato_id = f.id AND fe.ordem = 1);

-- TSU (90 min): 3 etapas pré(20) + sessão(90) + pós(20)
INSERT IGNORE INTO psiaico_v2_test.formato_etapas
  (formato_id, ordem, nome, duracao_min, intervalo_apos_min, dias_min_apos_anterior, dias_max_apos_anterior)
SELECT f.id, 1, 'Pré-sessão', 20, 10, NULL, NULL
FROM psiaico_v2_test.formatos f WHERE f.nome = '90 min';

INSERT IGNORE INTO psiaico_v2_test.formato_etapas
  (formato_id, ordem, nome, duracao_min, intervalo_apos_min, dias_min_apos_anterior, dias_max_apos_anterior)
SELECT f.id, 2, 'Sessão', 90, 10, 1, 14
FROM psiaico_v2_test.formatos f WHERE f.nome = '90 min';

INSERT IGNORE INTO psiaico_v2_test.formato_etapas
  (formato_id, ordem, nome, duracao_min, intervalo_apos_min, dias_min_apos_anterior, dias_max_apos_anterior)
SELECT f.id, 3, 'Pós-sessão', 20, 10, 7, 30
FROM psiaico_v2_test.formatos f WHERE f.nome = '90 min';

-- 6d. Preencher migr_tipo com servico + formato (condicao_id preenchida na seção 7b)
INSERT INTO migr_tipo (v1_tipo_id, v2_servico_id, v2_condicao_id, v2_formato_id)
SELECT
  ta.id,
  s.id   AS v2_servico_id,
  NULL   AS v2_condicao_id,
  f.id   AS v2_formato_id
FROM psiaico_v1_test.tipos_atendimento ta
JOIN psiaico_v2_test.servicos s
  ON s.clinica_id = ta.clinica_id
  AND s.nome = CASE
    WHEN ta.nome LIKE 'Encontro Inicial%'   THEN 'Encontro Inicial'
    WHEN ta.nome LIKE 'Acompanhamento%'     THEN 'Acompanhamento Psicoterapêutico'
    WHEN ta.nome LIKE 'Psicoterapia Focal%' THEN 'Psicoterapia Focal (Terapia Breve)'
    WHEN ta.nome LIKE 'Atendimento Focal%'  THEN 'Atendimento Focal (TSU)'
    ELSE TRIM(SUBSTRING_INDEX(ta.nome, ' - ', 1))
  END
JOIN psiaico_v2_test.formatos f
  ON f.clinica_id = ta.clinica_id AND f.nome = CONCAT(ta.duracao_min, ' min')
ON DUPLICATE KEY UPDATE v2_servico_id = VALUES(v2_servico_id), v2_formato_id = VALUES(v2_formato_id);

-- =====================================================================
-- 7. CONVENIOS → condicoes_acesso  +  migr_convenio
-- =====================================================================

INSERT INTO psiaico_v2_test.condicoes_acesso
  (id, clinica_id, tipo, nome, apelidos, codigo_link, forma_cobranca,
   exige_autorizacao, limite_sessoes_periodo, periodo_limite,
   prazo_pagamento_dias, instrucoes_agente, encaminhamento, ativo)
SELECT
  id,
  clinica_id,
  CASE categoria
    WHEN 'plano_saude' THEN 'convenio'
    ELSE categoria
  END                AS tipo,
  nome,
  CASE WHEN JSON_VALID(apelidos) THEN CAST(apelidos AS JSON) ELSE NULL END,
  codigo_link,
  CASE forma_cobranca
    WHEN 'convenio_paga_clinica' THEN 'terceiro_paga_clinica'
    ELSE forma_cobranca
  END                AS forma_cobranca,
  exige_autorizacao,
  limite_sessoes_periodo,
  periodo_limite,
  prazo_pagamento_dias,
  instrucoes_agente,
  encaminhamento,
  ativo
FROM psiaico_v1_test.convenios
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

-- Inserir mapeamento
INSERT INTO migr_convenio (v1_convenio_id, v2_condicao_id)
SELECT id, id FROM psiaico_v1_test.convenios
ON DUPLICATE KEY UPDATE v2_condicao_id = VALUES(v2_condicao_id);

-- Inserir condição "Particular" para cada clínica que ainda não tem uma
INSERT IGNORE INTO psiaico_v2_test.condicoes_acesso
  (clinica_id, tipo, nome, padrao, apresentacao, ordem_apresentacao,
   forma_cobranca, instrucoes_agente, ativo)
SELECT DISTINCT
  c.id,
  'particular',
  'Particular',
  1,
  'sempre',
  1,
  'paciente_paga_clinica',
  NULL,
  1
FROM psiaico_v1_test.clinicas c
WHERE NOT EXISTS (
  SELECT 1 FROM psiaico_v2_test.condicoes_acesso ca
  WHERE ca.clinica_id = c.id AND ca.tipo = 'particular'
);

-- psicologa_convenios → psicologa_condicoes
INSERT IGNORE INTO psiaico_v2_test.psicologa_condicoes (psicologa_id, condicao_id)
SELECT pc.psicologa_id, mc.v2_condicao_id
FROM psiaico_v1_test.psicologa_convenios pc
JOIN migr_convenio mc ON mc.v1_convenio_id = pc.convenio_id;

-- =====================================================================
-- 7b. CONDICOES extras (sufixo do nome do tipo) + preenche migr_tipo.v2_condicao_id
--     O nome do tipo codifica "Serviço - [Modalidade -] Condição".
--     O último segmento após ' - ' é a condição de acesso.
-- =====================================================================

-- Extrai nomes únicos de condição que ainda não existem como condicoes_acesso
DROP TABLE IF EXISTS _migr_cond;
CREATE TEMPORARY TABLE _migr_cond AS
SELECT DISTINCT
  ta.clinica_id,
  TRIM(SUBSTRING_INDEX(ta.nome, ' - ', -1)) AS condicao_nome
FROM psiaico_v1_test.tipos_atendimento ta
WHERE ta.nome LIKE '% - %';

INSERT IGNORE INTO psiaico_v2_test.condicoes_acesso
  (clinica_id, tipo, nome, forma_cobranca, ativo)
SELECT
  mc.clinica_id,
  CASE mc.condicao_nome
    WHEN 'Particular'            THEN 'particular'
    WHEN 'Atendimento Acessível' THEN 'especial'
    ELSE 'convenio'
  END  AS tipo,
  mc.condicao_nome,
  CASE mc.condicao_nome
    WHEN 'Particular'            THEN 'paciente_paga_clinica'
    WHEN 'Atendimento Acessível' THEN 'paciente_paga_clinica'
    ELSE 'terceiro_paga_clinica'
  END  AS forma_cobranca,
  1    AS ativo
FROM _migr_cond mc
WHERE NOT EXISTS (
  SELECT 1 FROM psiaico_v2_test.condicoes_acesso ca
  WHERE ca.clinica_id = mc.clinica_id AND ca.nome = mc.condicao_nome
);

-- Preenche migr_tipo.v2_condicao_id para tipos com sufixo de condição
UPDATE migr_tipo mt
  JOIN psiaico_v1_test.tipos_atendimento ta ON ta.id = mt.v1_tipo_id
  JOIN psiaico_v2_test.condicoes_acesso ca
    ON ca.clinica_id = ta.clinica_id
   AND ca.nome = TRIM(SUBSTRING_INDEX(ta.nome, ' - ', -1))
SET mt.v2_condicao_id = ca.id
WHERE ta.nome LIKE '% - %';

-- Fallback: tipos sem ' - ' no nome → condição 'Particular'
UPDATE migr_tipo mt
  JOIN psiaico_v1_test.tipos_atendimento ta ON ta.id = mt.v1_tipo_id
  JOIN psiaico_v2_test.condicoes_acesso ca
    ON ca.clinica_id = ta.clinica_id AND ca.tipo = 'particular'
SET mt.v2_condicao_id = ca.id
WHERE mt.v2_condicao_id IS NULL;

-- Adiciona psicologa_condicoes para condições extras (além dos convenios já inseridos)
INSERT IGNORE INTO psiaico_v2_test.psicologa_condicoes (psicologa_id, condicao_id)
SELECT DISTINCT ps.id, mt.v2_condicao_id
FROM psiaico_v2_test.psicologas ps
JOIN psiaico_v1_test.psicologa_tipos pt ON pt.psicologa_id = ps.id
JOIN migr_tipo mt ON mt.v1_tipo_id = pt.tipo_id
WHERE mt.v2_condicao_id IS NOT NULL;

-- =====================================================================
-- 8. TIPOS_ATENDIMENTO → ofertas  (uma oferta por tipo)
--    Oferta = serviço × condição × formato
--    valor_padrao → valor_paciente para particular/especial,
--                 → valor_terceiro para convenio
-- =====================================================================

INSERT IGNORE INTO psiaico_v2_test.ofertas
  (clinica_id, servico_id, condicao_id, formato_id, modalidade,
   valor_paciente, valor_terceiro,
   unidade_cobranca, ativo)
SELECT
  ta.clinica_id,
  mt.v2_servico_id,
  mt.v2_condicao_id,
  mt.v2_formato_id,
  'ambas'            AS modalidade,
  CASE ca.tipo
    WHEN 'particular' THEN ta.valor_padrao
    WHEN 'especial'   THEN ta.valor_padrao
    ELSE 0.00
  END                AS valor_paciente,
  CASE ca.tipo
    WHEN 'convenio'  THEN ta.valor_padrao
    ELSE NULL
  END                AS valor_terceiro,
  'sessao'           AS unidade_cobranca,
  ta.ativo
FROM psiaico_v1_test.tipos_atendimento ta
JOIN migr_tipo mt ON mt.v1_tipo_id = ta.id
JOIN psiaico_v2_test.condicoes_acesso ca ON ca.id = mt.v2_condicao_id
WHERE mt.v2_servico_id IS NOT NULL
  AND mt.v2_condicao_id IS NOT NULL;

-- psicologa_tipos → psicologa_servicos
INSERT IGNORE INTO psiaico_v2_test.psicologa_servicos (psicologa_id, servico_id)
SELECT pt.psicologa_id, mt.v2_servico_id
FROM psiaico_v1_test.psicologa_tipos pt
JOIN migr_tipo mt ON mt.v1_tipo_id = pt.tipo_id
WHERE mt.v2_servico_id IS NOT NULL;

-- =====================================================================
-- 9. CONFIGURACOES → politicas + agentes + atualização clinicas
-- =====================================================================

-- 9a. Atualizar nome_clinica e logo_path
UPDATE psiaico_v2_test.clinicas cl
  JOIN psiaico_v1_test.configuracoes cfg
    ON cfg.clinica_id = cl.id AND cfg.chave = 'nome_clinica'
SET cl.nome = cfg.valor;

UPDATE psiaico_v2_test.clinicas cl
  JOIN psiaico_v1_test.configuracoes cfg
    ON cfg.clinica_id = cl.id AND cfg.chave = 'logo_path'
SET cl.logo_path = cfg.valor;

-- 9b. Politicas (chaves conhecidas)
-- Nota: politicas.valor é JSON, então envolve os valores escalares em aspas JSON
INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'agenda.passo_slots_min',
  CAST(CONCAT(valor) AS JSON)
FROM psiaico_v1_test.configuracoes WHERE chave = 'passo_slots_min';

INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'cancelamento.antecedencia_minima_h',
  CAST(CONCAT(valor) AS JSON)
FROM psiaico_v1_test.configuracoes WHERE chave = 'antecedencia_minima_cancelamento_h';

INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'comunicacao.lembrete_antecedencia_h',
  CAST(CONCAT(valor) AS JSON)
FROM psiaico_v1_test.configuracoes WHERE chave = 'antecedencia_lembrete_h';

INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'comunicacao.horario_humano',
  JSON_QUOTE(valor)
FROM psiaico_v1_test.configuracoes WHERE chave = 'horario_atendimento_humano';

-- Chaves REVISAR: cobrar_cancelamento_tardio / cobrar_falta
INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'cancelamento.tardio_conta_como_realizada',
  CAST(IF(valor = '1', 'true', 'false') AS JSON)
FROM psiaico_v1_test.configuracoes WHERE chave = 'cobrar_cancelamento_tardio';

INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'cancelamento.falta_conta_como_realizada',
  CAST(IF(valor = '1', 'true', 'false') AS JSON)
FROM psiaico_v1_test.configuracoes WHERE chave = 'cobrar_falta';

-- horizonte_materializacao_semanas → agenda.horizonte_busca_dias (× 7)
INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'agenda.horizonte_busca_dias',
  CAST(CAST(valor AS UNSIGNED) * 7 AS JSON)
FROM psiaico_v1_test.configuracoes WHERE chave = 'horizonte_materializacao_semanas';

-- google_meet_enabled → politica
INSERT IGNORE INTO psiaico_v2_test.politicas (clinica_id, escopo, escopo_id, chave, valor)
SELECT clinica_id, 'clinica', 0,
  'agenda.google_meet_enabled',
  CAST(IF(valor = '1', 'true', 'false') AS JSON)
FROM psiaico_v1_test.configuracoes WHERE chave = 'google_meet_enabled';

-- google_calendar_id → integracoes_google.calendar_id (fallback: seção 4c já preenche pelo campo da psicóloga)
UPDATE psiaico_v2_test.integracoes_google ig
  JOIN psiaico_v2_test.psicologas ps ON ps.id = ig.psicologa_id
  JOIN psiaico_v1_test.configuracoes cfg
    ON cfg.clinica_id = ps.clinica_id AND cfg.chave = 'google_calendar_id'
SET ig.calendar_id = cfg.valor
WHERE ig.calendar_id IS NULL OR ig.calendar_id = '';

-- Chaves descartadas (não migradas para v2):
--   fone_cod_pais_padrao, fone_ddd_padrao  → E.164 é padrão; DDD/país fixo em código
--   google_client_id, google_client_secret → ficam em variáveis de ambiente / config.php

-- 9c. Agentes (a partir de wa_nome_agente, wa_ativo, wa_prompt_clinica)
-- Nota: agentes requer papel_descricao NOT NULL — usar valor padrão
INSERT IGNORE INTO psiaico_v2_test.agentes
  (clinica_id, nome, papel_descricao, ativo, prompt_complementar)
SELECT
  n.clinica_id,
  n.valor                                AS nome,
  'recepcionista virtual'                AS papel_descricao,
  COALESCE(CAST(a.valor AS UNSIGNED), 1) AS ativo,
  p.valor                                AS prompt_complementar
FROM psiaico_v1_test.configuracoes n
LEFT JOIN psiaico_v1_test.configuracoes a
  ON a.clinica_id = n.clinica_id AND a.chave = 'wa_ativo'
LEFT JOIN psiaico_v1_test.configuracoes p
  ON p.clinica_id = n.clinica_id AND p.chave = 'wa_prompt_clinica'
WHERE n.chave = 'wa_nome_agente';

-- Vincular cada agente à psicóloga da clínica
INSERT IGNORE INTO psiaico_v2_test.agente_psicologas (agente_id, psicologa_id)
SELECT ag.id, ps.id
FROM psiaico_v2_test.agentes ag
JOIN psiaico_v2_test.psicologas ps ON ps.clinica_id = ag.clinica_id;

-- TODO [T5]: wa_access_token em configuracoes está em texto aberto;
--   verificar se já existe token cifrado em whatsapp_contas.access_token_crypt
--   antes de migrar. Marcar para remoção após confirmação.

-- =====================================================================
-- 10. WHATSAPP_CONTAS
-- =====================================================================
-- TODO [T6]: access_token migrado como está (CBC); recifrar para GCM na aplicação

INSERT INTO psiaico_v2_test.whatsapp_contas
  (id, clinica_id, business_id, waba_id, phone_number_id,
   display_phone_number, display_name, access_token_crypt,
   token_expira_em, connection_type, status, error_step,
   link_token, connected_at, verified_at, criado_em)
SELECT
  id,
  clinica_id,
  business_id,
  waba_id,
  phone_number_id,
  display_phone_number,
  display_name,
  access_token,     -- TODO [T6]: recifrar CBC→GCM
  CASE WHEN token_expiry IS NOT NULL THEN DATE_ADD(token_expiry, INTERVAL 3 HOUR) ELSE NULL END,
  connection_type,
  status,
  error_step,
  link_token,
  CASE WHEN connected_at IS NOT NULL THEN DATE_ADD(connected_at, INTERVAL 3 HOUR) ELSE NULL END,
  CASE WHEN verified_at IS NOT NULL THEN DATE_ADD(verified_at, INTERVAL 3 HOUR) ELSE NULL END,
  DATE_ADD(created_at, INTERVAL 3 HOUR)
FROM psiaico_v1_test.whatsapp_contas
ON DUPLICATE KEY UPDATE display_name = VALUES(display_name);

-- =====================================================================
-- 11. PACIENTES → pacientes + contatos + paciente_condicoes
-- =====================================================================
-- Nota: pacientes.telefone_e164 é NOT NULL no v2; preencher com placeholder se vazio
-- TODO [T2]: CPF está em texto aberto; v2 exige cpf_crypt + cpf_hash gerados pela aplicação

INSERT INTO psiaico_v2_test.pacientes
  (id, clinica_id, nome_registro, nome_social, apelido,
   telefone_e164, email, cidade, uf, data_nascimento,
   genero, pronomes, estado_civil, escolaridade, profissao,
   endereco, contato_emergencia, foto_path,
   cpf_crypt, cpf_hash,
   psicologa_referencia_id,
   responsavel_nome, responsavel_telefone_e164,
   consentimento_lgpd_em, ativo, criado_em)
SELECT
  id,
  clinica_id,
  nome_registro,
  nome_social,
  apelido,
  -- Normalizar telefone E.164 (NOT NULL no v2)
  COALESCE(
    CASE
      WHEN telefone_whatsapp IS NULL OR telefone_whatsapp = '' THEN NULL
      WHEN REGEXP_REPLACE(CONCAT(COALESCE(cod_pais,'55'), REGEXP_REPLACE(telefone_whatsapp,'[^0-9]','')), '[^0-9]', '') REGEXP '^55[0-9]{10,11}$'
        THEN REGEXP_REPLACE(CONCAT(COALESCE(cod_pais,'55'), REGEXP_REPLACE(telefone_whatsapp,'[^0-9]','')), '[^0-9]', '')
      ELSE CONCAT('55', REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', ''))
    END,
    '55000000000'  -- placeholder para registros sem telefone (revisar manualmente)
  )                AS telefone_e164,
  email,
  cidade,
  uf,
  data_nascimento,
  CASE genero
    WHEN 'feminino'    THEN 'feminino'
    WHEN 'masculino'   THEN 'masculino'
    WHEN 'nao_binario' THEN 'não-binário'
    ELSE genero
  END              AS genero,
  genero_pronomes  AS pronomes,
  estado_civil,
  escolaridade,
  profissao,
  CASE WHEN JSON_VALID(endereco_json)             THEN CAST(endereco_json AS JSON)             ELSE NULL END AS endereco,
  CASE WHEN JSON_VALID(contato_emergencia_json)   THEN CAST(contato_emergencia_json AS JSON)   ELSE NULL END AS contato_emergencia,
  foto_path,
  cpf              AS cpf_crypt,  -- TODO [T2]: texto aberto; cifrar com GCM
  cpf              AS cpf_hash,   -- TODO [T2]: gerar HMAC-SHA256 na aplicação
  psicologa_id     AS psicologa_referencia_id,
  responsavel_nome,
  CASE
    WHEN responsavel_telefone IS NULL OR responsavel_telefone = '' THEN NULL
    ELSE CONCAT('55', REGEXP_REPLACE(responsavel_telefone, '[^0-9]', ''))
  END              AS responsavel_telefone_e164,
  CASE WHEN consentimento_lgpd_em IS NOT NULL THEN DATE_ADD(consentimento_lgpd_em, INTERVAL 3 HOUR) ELSE NULL END,
  ativo,
  DATE_ADD(criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.pacientes
ON DUPLICATE KEY UPDATE nome_registro = VALUES(nome_registro);

-- 11b. contatos (um por paciente)
-- Nota: contatos não tem criado_em explícito com esse nome
INSERT IGNORE INTO psiaico_v2_test.contatos
  (clinica_id, telefone_e164, paciente_id)
SELECT
  p.clinica_id,
  pv2.telefone_e164,
  p.id
FROM psiaico_v1_test.pacientes p
JOIN psiaico_v2_test.pacientes pv2 ON pv2.id = p.id
WHERE pv2.telefone_e164 IS NOT NULL
  AND pv2.telefone_e164 != '55000000000';

-- Registrar mapeamento paciente → contato
INSERT INTO migr_contato (v1_paciente_id, v2_contato_id)
SELECT p.id, c.id
FROM psiaico_v2_test.pacientes p
JOIN psiaico_v2_test.contatos c ON c.paciente_id = p.id
ON DUPLICATE KEY UPDATE v2_contato_id = VALUES(v2_contato_id);

-- 11c. paciente_convenios → paciente_condicoes
INSERT INTO psiaico_v2_test.paciente_condicoes
  (id, paciente_id, condicao_id, numero_carteirinha, validade, principal, ativo)
SELECT
  pc.id,
  pc.paciente_id,
  mc.v2_condicao_id,
  pc.numero_carteirinha,
  pc.validade,
  pc.principal,
  pc.ativo
FROM psiaico_v1_test.paciente_convenios pc
JOIN migr_convenio mc ON mc.v1_convenio_id = pc.convenio_id
ON DUPLICATE KEY UPDATE numero_carteirinha = VALUES(numero_carteirinha);

-- 11d. pacientes.convenio_id → paciente_condicoes (se não existir já)
INSERT IGNORE INTO psiaico_v2_test.paciente_condicoes
  (paciente_id, condicao_id, principal, ativo)
SELECT
  p.id,
  mc.v2_condicao_id,
  1,
  1
FROM psiaico_v1_test.pacientes p
JOIN migr_convenio mc ON mc.v1_convenio_id = p.convenio_id
WHERE p.convenio_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM psiaico_v2_test.paciente_condicoes pc2
    WHERE pc2.paciente_id = p.id AND pc2.condicao_id = mc.v2_condicao_id
  );

-- =====================================================================
-- 12. DISPONIBILIDADES
-- =====================================================================
-- intervalo_min descartado aqui (pertence ao formato); clinica_id via psicóloga

INSERT INTO psiaico_v2_test.disponibilidades
  (id, clinica_id, psicologa_id, dia_semana, hora_inicio, hora_fim, modalidade, sala_id)
SELECT
  d.id,
  p.clinica_id,
  d.psicologa_id,
  d.dia_semana,
  d.hora_inicio,
  d.hora_fim,
  d.modalidade,
  d.sala_id
FROM psiaico_v1_test.disponibilidades d
JOIN psiaico_v1_test.psicologas p ON p.id = d.psicologa_id
ON DUPLICATE KEY UPDATE hora_inicio = VALUES(hora_inicio);

-- =====================================================================
-- 13. BLOQUEIOS
-- =====================================================================

INSERT INTO psiaico_v2_test.bloqueios
  (id, clinica_id, psicologa_id, sala_id, inicio, fim, motivo, google_event_id)
SELECT
  b.id,
  COALESCE(p.clinica_id, s.clinica_id) AS clinica_id,
  b.psicologa_id,
  b.sala_id,
  DATE_ADD(b.inicio, INTERVAL 3 HOUR),
  DATE_ADD(b.fim,    INTERVAL 3 HOUR),
  b.motivo,
  b.google_event_id
FROM psiaico_v1_test.bloqueios b
LEFT JOIN psiaico_v1_test.psicologas p ON p.id = b.psicologa_id
LEFT JOIN psiaico_v1_test.salas s ON s.id = b.sala_id
ON DUPLICATE KEY UPDATE motivo = VALUES(motivo);

-- =====================================================================
-- 14. SERIES_RECORRENCIA → contratos
-- =====================================================================

INSERT INTO psiaico_v2_test.contratos
  (clinica_id, paciente_id, psicologa_id, sala_id, oferta_id,
   tipo, modalidade, dia_semana, hora_inicio, frequencia,
   data_inicio, data_fim, status)
SELECT
  p.clinica_id,
  sr.paciente_id,
  sr.psicologa_id,
  sr.sala_id,
  COALESCE(
    (SELECT o.id FROM psiaico_v2_test.ofertas o
     JOIN migr_tipo mt2 ON mt2.v2_servico_id = o.servico_id
     JOIN psiaico_v2_test.condicoes_acesso ca ON ca.id = o.condicao_id AND ca.tipo = 'particular'
     WHERE mt2.v1_tipo_id = sr.tipo_id AND o.clinica_id = p.clinica_id
     LIMIT 1),
    (SELECT o.id FROM psiaico_v2_test.ofertas o
     JOIN migr_tipo mt2 ON mt2.v2_servico_id = o.servico_id
     WHERE mt2.v1_tipo_id = sr.tipo_id AND o.clinica_id = p.clinica_id
     LIMIT 1)
  )                   AS oferta_id,
  'mensalidade'       AS tipo,
  sr.modalidade,
  sr.dia_semana,
  sr.hora_inicio,
  sr.frequencia,
  sr.data_inicio,
  sr.data_fim,
  CASE sr.ativa WHEN 1 THEN 'ativo' ELSE 'encerrado' END AS status
FROM psiaico_v1_test.series_recorrencia sr
JOIN psiaico_v1_test.psicologas p ON p.id = sr.psicologa_id;

-- Registrar mapeamento serie → contrato
-- (usa a combinação paciente+psicologa+data_inicio+mensalidade para identificar)
INSERT INTO migr_serie (v1_serie_id, v2_contrato_id)
SELECT sr.id, c.id
FROM psiaico_v1_test.series_recorrencia sr
JOIN psiaico_v2_test.contratos c
  ON c.paciente_id  = sr.paciente_id
  AND c.psicologa_id = sr.psicologa_id
  AND c.data_inicio  = sr.data_inicio
  AND c.tipo         = 'mensalidade'
ON DUPLICATE KEY UPDATE v2_contrato_id = VALUES(v2_contrato_id);

-- =====================================================================
-- 15. SESSOES → contratos (avulsos) + sessoes
-- =====================================================================

-- 15a. Criar contratos avulsos para sessões sem série
INSERT INTO psiaico_v2_test.contratos
  (clinica_id, paciente_id, psicologa_id, sala_id, oferta_id,
   tipo, modalidade, data_inicio, status)
SELECT
  p.clinica_id,
  s.paciente_id,
  s.psicologa_id,
  s.sala_id,
  COALESCE(
    (SELECT o.id FROM psiaico_v2_test.ofertas o
     JOIN migr_tipo mt2 ON mt2.v2_servico_id = o.servico_id
     JOIN psiaico_v2_test.condicoes_acesso ca ON ca.id = o.condicao_id AND ca.tipo = 'particular'
     WHERE mt2.v1_tipo_id = s.tipo_id AND o.clinica_id = p.clinica_id
     LIMIT 1),
    (SELECT o.id FROM psiaico_v2_test.ofertas o
     JOIN migr_tipo mt2 ON mt2.v2_servico_id = o.servico_id
     WHERE mt2.v1_tipo_id = s.tipo_id AND o.clinica_id = p.clinica_id
     LIMIT 1)
  )                   AS oferta_id,
  'avulso'            AS tipo,
  s.modalidade,
  DATE(s.inicio)      AS data_inicio,
  'ativo'             AS status
FROM psiaico_v1_test.sessoes s
JOIN psiaico_v1_test.psicologas p ON p.id = s.psicologa_id
WHERE s.serie_id IS NULL;

-- Registrar mapeamento sessao_sem_serie → contrato_avulso
INSERT INTO migr_sessao_contrato (v1_sessao_id, v2_contrato_id)
SELECT s.id, c.id
FROM psiaico_v1_test.sessoes s
JOIN psiaico_v2_test.contratos c
  ON c.paciente_id  = s.paciente_id
  AND c.psicologa_id = s.psicologa_id
  AND c.tipo         = 'avulso'
  AND c.data_inicio  = DATE(s.inicio)
WHERE s.serie_id IS NULL;

-- 15b. Inserir sessoes
-- Nota: sessoes v2 tem clinica_id e ocupado_ate como NOT NULL; sem campo cancelada_por no v1
INSERT INTO psiaico_v2_test.sessoes
  (id, clinica_id, contrato_id, etapa_ordem, paciente_id, psicologa_id, sala_id,
   modalidade, meet_link, google_event_id, google_psi_event_id,
   inicio, fim, ocupado_ate, status,
   valor_paciente, valor_terceiro, numero_autorizacao,
   origem, cancelada_em, cancelada_por, motivo_cancelamento,
   criado_por_usuario_id, criado_em)
SELECT
  s.id,
  p.clinica_id,
  COALESCE(msc.v2_contrato_id, ms.v2_contrato_id) AS contrato_id,
  1                   AS etapa_ordem,
  s.paciente_id,
  s.psicologa_id,
  s.sala_id,
  s.modalidade,
  s.meet_link,
  s.google_event_id,
  s.google_psi_event_id,
  DATE_ADD(s.inicio, INTERVAL 3 HOUR),
  DATE_ADD(s.fim,    INTERVAL 3 HOUR),
  DATE_ADD(s.fim,    INTERVAL 3 HOUR) AS ocupado_ate,
  CASE s.status
    WHEN 'pendente_aprovacao' THEN 'pendente_aprovacao'
    ELSE s.status
  END                 AS status,
  s.valor_paciente,
  s.valor_convenio    AS valor_terceiro,
  s.numero_autorizacao,
  CASE s.origem WHEN 'whatsapp' THEN 'agente' ELSE s.origem END AS origem,
  CASE WHEN s.cancelada_em IS NOT NULL THEN DATE_ADD(s.cancelada_em, INTERVAL 3 HOUR) ELSE NULL END,
  -- deduzir cancelada_por do status
  CASE s.status
    WHEN 'cancelada_paciente' THEN 'paciente'
    WHEN 'cancelada_clinica'  THEN 'clinica'
    ELSE NULL
  END                 AS cancelada_por,
  LEFT(COALESCE(s.motivo_cancelamento,''), 500),
  CASE
    WHEN s.criado_por REGEXP '^[0-9]+$'
      THEN (SELECT u.id FROM psiaico_v2_test.usuarios u WHERE u.id = CAST(s.criado_por AS UNSIGNED) LIMIT 1)
    ELSE NULL
  END                 AS criado_por_usuario_id,
  DATE_ADD(s.criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.sessoes s
JOIN psiaico_v1_test.psicologas p ON p.id = s.psicologa_id
LEFT JOIN migr_sessao_contrato msc ON msc.v1_sessao_id = s.id
LEFT JOIN migr_serie ms ON ms.v1_serie_id = s.serie_id
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- =====================================================================
-- 16. LISTA_ESPERA
-- =====================================================================
-- Nota: lista_espera v2 tem contato_id NOT NULL e servico_id NOT NULL

INSERT INTO psiaico_v2_test.lista_espera
  (id, clinica_id, contato_id, paciente_id, psicologa_id,
   servico_id, condicao_id, preferencias,
   status, criado_em)
SELECT
  le.id,
  p.clinica_id,
  COALESCE(mc.v2_contato_id,
    -- Se não tem contato mapeado, usar o primeiro contato do paciente
    (SELECT c.id FROM psiaico_v2_test.contatos c WHERE c.paciente_id = le.paciente_id LIMIT 1)
  )                  AS contato_id,
  le.paciente_id,
  le.psicologa_id,
  mt.v2_servico_id,
  NULL               AS condicao_id,
  CASE WHEN JSON_VALID(le.preferencias) THEN CAST(le.preferencias AS JSON) ELSE NULL END,
  CASE WHEN le.atendido_em IS NOT NULL THEN 'atendido' ELSE 'aguardando' END AS status,
  DATE_ADD(le.criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.lista_espera le
JOIN psiaico_v1_test.pacientes p ON p.id = le.paciente_id
LEFT JOIN migr_tipo mt ON mt.v1_tipo_id = le.tipo_id
LEFT JOIN migr_contato mc ON mc.v1_paciente_id = le.paciente_id
WHERE mt.v2_servico_id IS NOT NULL  -- skip se tipo não mapeado
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- =====================================================================
-- 17. PRONTUARIOS_CLINICOS → prontuarios
-- =====================================================================

INSERT INTO psiaico_v2_test.prontuarios
  (id, clinica_id, paciente_id, psicologa_id, status, encerrado_em, retencao_ate, criado_em)
SELECT
  id,
  clinica_id,
  paciente_id,
  psicologa_id,
  status,
  CASE WHEN encerrado_em IS NOT NULL THEN DATE_ADD(encerrado_em, INTERVAL 3 HOUR) ELSE NULL END,
  retencao_ate,
  DATE_ADD(criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.prontuarios_clinicos
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- =====================================================================
-- 18. ANAMNESE_ENTRADAS → anamneses
-- =====================================================================
-- TODO [T3]: bloco_b/c/d/e_crypt foram cifrados com AES-256-CBC e chave
--   padrão da clínica. O v2 usa AES-256-GCM. Recifrar na aplicação (PHP).
--   Por ora, copiamos o bloco_b_crypt como conteudo_crypt (primeiro não-nulo).

INSERT INTO psiaico_v2_test.anamneses
  (id, prontuario_id, psicologa_id, conteudo_crypt,
   assinado_em, crp_assinatura, criado_em, atualizado_em)
SELECT
  id,
  prontuario_id,
  psicologa_id,
  -- TODO [T3]: juntar os 4 blocos em JSON e recifrar; por ora usa primeiro não-nulo
  COALESCE(bloco_b_crypt, bloco_c_crypt, bloco_d_crypt, bloco_e_crypt) AS conteudo_crypt,
  CASE WHEN assinado = 1 AND assinado_em IS NOT NULL
    THEN DATE_ADD(assinado_em, INTERVAL 3 HOUR)
    ELSE NULL END AS assinado_em,
  crp_assinatura,
  DATE_ADD(criado_em, INTERVAL 3 HOUR),
  CASE WHEN atualizado_em IS NOT NULL THEN DATE_ADD(atualizado_em, INTERVAL 3 HOUR) ELSE NULL END
FROM psiaico_v1_test.anamnese_entradas
ON DUPLICATE KEY UPDATE conteudo_crypt = VALUES(conteudo_crypt);

-- =====================================================================
-- 19. PRONTUARIOS (evolucoes) → evolucoes
-- =====================================================================
-- TODO [T3]: texto está em texto ABERTO no v1. O v2 exige texto_crypt (GCM).
-- Nota: evolucoes v2 não tem clinica_id nem paciente_id — apenas prontuario_id
-- prontuario_id: busca prontuário ativo do par paciente × psicóloga.

-- 19a. Criar prontuários órfãos: evoluções cujo par paciente×psicóloga não
--      tem prontuário em psiaico_v1_test.prontuarios_clinicos (1 caso real)
INSERT IGNORE INTO psiaico_v2_test.prontuarios
  (clinica_id, paciente_id, psicologa_id, status, criado_em)
SELECT
  psi.clinica_id,
  e.paciente_id,
  e.psicologa_id,
  'ativo',
  DATE_ADD(MIN(e.criado_em), INTERVAL 3 HOUR)
FROM psiaico_v1_test.prontuarios e
JOIN psiaico_v1_test.psicologas psi ON psi.id = e.psicologa_id
WHERE NOT EXISTS (
  SELECT 1 FROM psiaico_v2_test.prontuarios pr
  WHERE pr.paciente_id = e.paciente_id AND pr.psicologa_id = e.psicologa_id
)
GROUP BY psi.clinica_id, e.paciente_id, e.psicologa_id;

INSERT INTO psiaico_v2_test.evolucoes
  (id, prontuario_id, psicologa_id, sessao_id, texto_crypt, criado_em, atualizado_em)
SELECT
  e.id,
  COALESCE(
    (SELECT pr.id FROM psiaico_v2_test.prontuarios pr
     WHERE pr.paciente_id = e.paciente_id AND pr.psicologa_id = e.psicologa_id
     AND pr.status = 'ativo' LIMIT 1),
    (SELECT pr.id FROM psiaico_v2_test.prontuarios pr
     WHERE pr.paciente_id = e.paciente_id AND pr.psicologa_id = e.psicologa_id
     LIMIT 1)
  ) AS prontuario_id,
  e.psicologa_id,
  e.sessao_id,
  e.texto      AS texto_crypt, -- TODO [T3]: cifrar com AES-256-GCM
  DATE_ADD(e.criado_em, INTERVAL 3 HOUR),
  CASE WHEN e.atualizado_em IS NOT NULL THEN DATE_ADD(e.atualizado_em, INTERVAL 3 HOUR) ELSE NULL END
FROM psiaico_v1_test.prontuarios e
ON DUPLICATE KEY UPDATE texto_crypt = VALUES(texto_crypt);

-- =====================================================================
-- 20. ATESTADOS → documentos_emitidos
-- =====================================================================
-- Nota: documentos_emitidos v2 não tem gerado_em — tem criado_em via DEFAULT
-- tipo: comparecimento → declaracao

INSERT INTO psiaico_v2_test.documentos_emitidos
  (id, clinica_id, paciente_id, psicologa_id, sessao_id,
   tipo, finalidade, hash_verificacao,
   data_atendimento, hora_inicio, hora_fim,
   gerado_por)
SELECT
  id,
  clinica_id,
  paciente_id,
  psicologa_id,
  sessao_id,
  CASE tipo
    WHEN 'comparecimento' THEN 'declaracao'
    ELSE tipo
  END                AS tipo,
  finalidade,
  hash_verificacao,
  data_atendimento,
  hora_inicio,
  hora_fim,
  gerado_por
FROM psiaico_v1_test.atestados
ON DUPLICATE KEY UPDATE hash_verificacao = VALUES(hash_verificacao);

-- =====================================================================
-- 21. WHATSAPP_CONVERSAS → contatos + conversas + conversa_fatos
-- =====================================================================

-- 21a. Criar/atualizar contatos (telefone único por clínica)
INSERT IGNORE INTO psiaico_v2_test.contatos
  (clinica_id, telefone_e164, paciente_id)
SELECT
  wc.clinica_id,
  CASE
    WHEN REGEXP_REPLACE(wc.telefone, '[^0-9]', '') REGEXP '^55[0-9]{10,11}$'
      THEN REGEXP_REPLACE(wc.telefone, '[^0-9]', '')
    WHEN LENGTH(REGEXP_REPLACE(wc.telefone, '[^0-9]', '')) >= 10
      THEN CONCAT('55', REGEXP_REPLACE(wc.telefone, '[^0-9]', ''))
    ELSE REGEXP_REPLACE(wc.telefone, '[^0-9]', '')
  END                AS telefone_e164,
  wc.paciente_id
FROM psiaico_v1_test.whatsapp_conversas wc;

-- 21b. Criar conversas (uma por whatsapp_conversa antiga, encerradas)
-- Nota: conversas.agente_id e contato_id são NOT NULL
INSERT IGNORE INTO psiaico_v2_test.conversas
  (id, clinica_id, contato_id, agente_id, estado, encerrada_em)
SELECT
  wc.id,
  wc.clinica_id,
  COALESCE(
    (SELECT ct.id FROM psiaico_v2_test.contatos ct
     WHERE ct.clinica_id = wc.clinica_id
     AND ct.telefone_e164 = CASE
       WHEN REGEXP_REPLACE(wc.telefone, '[^0-9]', '') REGEXP '^55[0-9]{10,11}$'
         THEN REGEXP_REPLACE(wc.telefone, '[^0-9]', '')
       WHEN LENGTH(REGEXP_REPLACE(wc.telefone, '[^0-9]', '')) >= 10
         THEN CONCAT('55', REGEXP_REPLACE(wc.telefone, '[^0-9]', ''))
       ELSE REGEXP_REPLACE(wc.telefone, '[^0-9]', '')
     END
     LIMIT 1)
  )                  AS contato_id,
  COALESCE(
    (SELECT ag.id FROM psiaico_v2_test.agentes ag WHERE ag.clinica_id = wc.clinica_id AND ag.ativo = 1 LIMIT 1),
    1
  )                  AS agente_id,
  'encerrado'        AS estado,
  DATE_ADD(wc.atualizado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.whatsapp_conversas wc;

-- 21c. conversa_fatos: extrair contexto JSON conhecido
-- TODO [T7]: historico descartado (decisão LGPD/minimização)
INSERT IGNORE INTO psiaico_v2_test.conversa_fatos
  (conversa_id, chave, valor)
SELECT
  wc.id,
  'psicologa_id',
  JSON_UNQUOTE(JSON_EXTRACT(wc.contexto, '$.psicologa_id'))
FROM psiaico_v1_test.whatsapp_conversas wc
WHERE JSON_VALID(wc.contexto)
  AND JSON_EXTRACT(wc.contexto, '$.psicologa_id') IS NOT NULL;

INSERT IGNORE INTO psiaico_v2_test.conversa_fatos
  (conversa_id, chave, valor)
SELECT
  wc.id,
  'tipo_id',
  JSON_UNQUOTE(JSON_EXTRACT(wc.contexto, '$.tipo_id'))
FROM psiaico_v1_test.whatsapp_conversas wc
WHERE JSON_VALID(wc.contexto)
  AND JSON_EXTRACT(wc.contexto, '$.tipo_id') IS NOT NULL;

-- =====================================================================
-- 22. AUDITORIA
-- =====================================================================

INSERT INTO psiaico_v2_test.auditoria
  (id, clinica_id, ator_tipo, ator_id, acao, entidade, entidade_id,
   antes, depois, criado_em)
SELECT
  id,
  clinica_id,
  CASE
    WHEN ator REGEXP '^[0-9]+$' THEN 'usuario'
    WHEN ator = 'agente'         THEN 'agente'
    ELSE 'sistema'
  END                AS ator_tipo,
  CASE
    WHEN ator REGEXP '^[0-9]+$' THEN CAST(ator AS UNSIGNED)
    ELSE NULL
  END                AS ator_id,
  acao,
  entidade,
  entidade_id,
  CASE WHEN JSON_VALID(antes)  THEN CAST(antes  AS JSON) ELSE NULL END,
  CASE WHEN JSON_VALID(depois) THEN CAST(depois AS JSON) ELSE NULL END,
  DATE_ADD(criado_em, INTERVAL 3 HOUR)
FROM psiaico_v1_test.auditoria
ON DUPLICATE KEY UPDATE acao = VALUES(acao);

-- =====================================================================
-- 23. LIMPEZA E VERIFICAÇÃO FINAL
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 1;

-- Contagens de verificação (comparar com v1)
SELECT 'clinicas'            AS tabela, COUNT(*) AS v2_count FROM psiaico_v2_test.clinicas
UNION ALL SELECT 'usuarios',                      COUNT(*) FROM psiaico_v2_test.usuarios
UNION ALL SELECT 'psicologas',                    COUNT(*) FROM psiaico_v2_test.psicologas
UNION ALL SELECT 'integracoes_google',            COUNT(*) FROM psiaico_v2_test.integracoes_google
UNION ALL SELECT 'servicos',                      COUNT(*) FROM psiaico_v2_test.servicos
UNION ALL SELECT 'condicoes_acesso',              COUNT(*) FROM psiaico_v2_test.condicoes_acesso
UNION ALL SELECT 'formatos',                      COUNT(*) FROM psiaico_v2_test.formatos
UNION ALL SELECT 'ofertas',                       COUNT(*) FROM psiaico_v2_test.ofertas
UNION ALL SELECT 'pacientes',                     COUNT(*) FROM psiaico_v2_test.pacientes
UNION ALL SELECT 'contatos',                      COUNT(*) FROM psiaico_v2_test.contatos
UNION ALL SELECT 'contratos',                     COUNT(*) FROM psiaico_v2_test.contratos
UNION ALL SELECT 'sessoes',                       COUNT(*) FROM psiaico_v2_test.sessoes
UNION ALL SELECT 'prontuarios',                   COUNT(*) FROM psiaico_v2_test.prontuarios
UNION ALL SELECT 'anamneses',                     COUNT(*) FROM psiaico_v2_test.anamneses
UNION ALL SELECT 'evolucoes',                     COUNT(*) FROM psiaico_v2_test.evolucoes
UNION ALL SELECT 'documentos_emitidos',           COUNT(*) FROM psiaico_v2_test.documentos_emitidos
UNION ALL SELECT 'whatsapp_contas',               COUNT(*) FROM psiaico_v2_test.whatsapp_contas
UNION ALL SELECT 'conversas',                     COUNT(*) FROM psiaico_v2_test.conversas
UNION ALL SELECT 'auditoria',                     COUNT(*) FROM psiaico_v2_test.auditoria;

-- Alertas: sessoes sem contrato_id
SELECT COUNT(*) AS sessoes_sem_contrato
FROM psiaico_v2_test.sessoes WHERE contrato_id IS NULL;

-- Alertas: evolucoes sem prontuario_id
SELECT COUNT(*) AS evolucoes_sem_prontuario
FROM psiaico_v2_test.evolucoes WHERE prontuario_id IS NULL;

-- Alertas: pacientes com telefone placeholder
SELECT COUNT(*) AS pacientes_sem_telefone_real
FROM psiaico_v2_test.pacientes WHERE telefone_e164 = '55000000000';

-- =====================================================================
-- TODOs para pós-migração (aplicação PHP):
-- [T1] Revisar migr_tipo — tipos classificados como condição devem ter
--      v2_servico_id = NULL; ajustar ofertas correspondentes manualmente.
-- [T2] Recifrar CPF: gerar cpf_crypt (AES-GCM) e cpf_hash (HMAC-SHA256).
-- [T3] Recifrar anamneses e evoluções: CBC/plaintext → AES-GCM.
-- [T4] Recifrar tokens Google: plaintext → AES-GCM em integracoes_google.
-- [T5] Remover wa_access_token de configuracoes após confirmar WA token.
-- [T6] Recifrar access_token de whatsapp_contas: CBC → AES-GCM.
-- [T7] historico de whatsapp_conversas não migrado (LGPD).
-- [T8] psicologa_abordagens via JSON especialidades: verificar abordagens.
-- =====================================================================
