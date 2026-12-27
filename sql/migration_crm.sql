-- =============================================================================
-- PsiAiCo — Migração: Módulo CRM de WhatsApp
-- Tabela base: whatsapp_conversas (substitui "contatos" da spec)
-- =============================================================================

-- [1] Adicionar colunas CRM em whatsapp_conversas (caso ainda não existam)
-- MySQL 8.0+: suporta ADD COLUMN IF NOT EXISTS
-- MySQL 5.7: use o bloco de stored procedure abaixo

-- Opção A — MySQL 8.0 (XAMPP local / Hostinger MySQL 8):
ALTER TABLE whatsapp_conversas
  ADD COLUMN IF NOT EXISTS crm_etapa_id      INT NULL,
  ADD COLUMN IF NOT EXISTS ia_pausada        TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS ultima_msg_direcao ENUM('entrada','saida') NULL,
  ADD COLUMN IF NOT EXISTS ultima_msg_resumo  VARCHAR(255) NULL;

ALTER TABLE whatsapp_conversas
  ADD INDEX IF NOT EXISTS idx_crm_etapa     (crm_etapa_id),
  ADD INDEX IF NOT EXISTS idx_ia_pausada    (ia_pausada);

-- [2] Tabela de etapas do funil
CREATE TABLE IF NOT EXISTS crm_etapas (
  id                      INT AUTO_INCREMENT PRIMARY KEY,
  slug                    VARCHAR(50)  NOT NULL UNIQUE,
  nome                    VARCHAR(80)  NOT NULL,
  cor                     VARCHAR(20)  NOT NULL DEFAULT '#6B7280',
  ordem                   INT          NOT NULL DEFAULT 0,
  ativo                   TINYINT(1)   NOT NULL DEFAULT 1,
  ocultar_no_kanban_padrao TINYINT(1)  NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [3] Tabela de tags
CREATE TABLE IF NOT EXISTS crm_tags (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  nome      VARCHAR(60)  NOT NULL UNIQUE,
  categoria VARCHAR(40)  NULL,
  cor       VARCHAR(20)  NOT NULL DEFAULT '#3B82F6'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [4] Vínculo contato ↔ tag
CREATE TABLE IF NOT EXISTS crm_contato_tags (
  contato_id INT      NOT NULL,
  tag_id     INT      NOT NULL,
  criado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (contato_id, tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [5] Notas e eventos do CRM
CREATE TABLE IF NOT EXISTS crm_notas_eventos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  contato_id  INT          NOT NULL,
  clinica_id  INT          NOT NULL,
  tipo        ENUM('nota_interna','mudanca_etapa','ia_pausada','ia_retomada','agendamento','sistema') NOT NULL,
  descricao   TEXT         NOT NULL,
  usuario_id  INT          NULL,
  criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_contato_data (contato_id, criado_em),
  INDEX idx_clinica      (clinica_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- [6] Seed das etapas do funil
INSERT INTO crm_etapas (slug, nome, cor, ordem, ocultar_no_kanban_padrao) VALUES
  ('novo',              'Novo Contato',          '#3B82F6', 1, 0),
  ('triagem',           'Em Triagem',             '#F59E0B', 2, 0),
  ('aguardando_horario','Aguardando Escolha',     '#8B5CF6', 3, 0),
  ('agendado',          'Agendado (1ª Consulta)', '#10B981', 4, 0),
  ('paciente_ativo',    'Paciente Ativo',         '#059669', 5, 1),
  ('inativo',           'Inativo',                '#6B7280', 6, 1)
ON DUPLICATE KEY UPDATE nome = VALUES(nome), cor = VALUES(cor), ordem = VALUES(ordem);

-- [7] Seed de tags pré-definidas
INSERT IGNORE INTO crm_tags (nome, categoria, cor) VALUES
  ('Instagram',         'Origem',    '#E1306C'),
  ('Google',            'Origem',    '#4285F4'),
  ('Site',              'Origem',    '#10B981'),
  ('Indicação',         'Origem',    '#F59E0B'),
  ('Primeira consulta', 'Tipo',      '#3B82F6'),
  ('Retorno',           'Tipo',      '#6366F1'),
  ('Recorrente',        'Tipo',      '#8B5CF6'),
  ('Particular',        'Tipo',      '#0EA5E9'),
  ('Social',            'Tipo',      '#14B8A6'),
  ('Retornar hoje',     'Prioridade','#EF4444'),
  ('Aguardando pagamento','Prioridade','#F97316'),
  ('Acolhimento urgente','Prioridade','#DC2626');
