-- migration_v18: cria whatsapp_conversas e whatsapp_mensagens no schema v2
-- O agente WA usa essas tabelas diretamente (sem try/catch).
-- O schema v2 tinha substituído por conversas+conversa_fatos, mas o agente
-- ainda depende das tabelas originais para histórico e deduplicação.

CREATE TABLE IF NOT EXISTS whatsapp_conversas (
  id            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  clinica_id    INT UNSIGNED    NOT NULL,
  telefone      VARCHAR(30)     NOT NULL,
  paciente_id   INT UNSIGNED    DEFAULT NULL,
  historico     LONGTEXT        DEFAULT NULL COMMENT 'array de messages {role, content} para o Claude',
  contexto      LONGTEXT        DEFAULT NULL COMMENT 'dados em andamento {paciente_id, psicologa_id}',
  criado_em     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_wa_tel_cli (telefone, clinica_id),
  KEY idx_wa_cli (clinica_id),
  KEY idx_wa_pac (paciente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS whatsapp_mensagens (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  message_id  VARCHAR(100) NOT NULL COMMENT 'ID da mensagem Meta — evita processar duplicatas',
  criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_message_id (message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
