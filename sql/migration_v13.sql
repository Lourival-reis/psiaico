-- Migration v13: WhatsApp Embedded Signup — contas de clínicas conectadas
-- Executar uma vez em produção após deploy

CREATE TABLE whatsapp_contas (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  clinica_id           INT NULL          COMMENT 'FK para clinicas — NULL enquanto pendente de vínculo',
  business_id          VARCHAR(50)  NOT NULL,
  waba_id              VARCHAR(50)  NOT NULL,
  phone_number_id      VARCHAR(50)  NOT NULL,
  display_phone_number VARCHAR(30)  NULL,
  display_name         VARCHAR(150) NULL,
  access_token         TEXT         NOT NULL COMMENT 'AES-256-CBC + APP_KEY, base64',
  token_expiry         DATETIME     NULL,
  connection_type      ENUM('api','coexistence') NOT NULL DEFAULT 'api',
  status               ENUM('pending','connected','error','disconnected') NOT NULL DEFAULT 'pending',
  error_step           VARCHAR(80)  NULL  COMMENT 'Etapa onde ocorreu erro (para retomada)',
  link_token           VARCHAR(64)  NULL  COMMENT 'Token opaco por clínica para o link de conexão',
  connected_at         DATETIME     NULL,
  verified_at          DATETIME     NULL,
  created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_phone_number_id (phone_number_id),
  KEY idx_clinica_id   (clinica_id),
  KEY idx_link_token   (link_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
