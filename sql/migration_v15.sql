-- Migration v15: Sincronização Google Calendar por profissional
-- Executar uma vez em produção após deploy

-- Tokens OAuth e flag de sync na tabela de profissionais
ALTER TABLE psicologas
    ADD COLUMN google_sync_enabled   TINYINT(1)   NOT NULL DEFAULT 0            AFTER email,
    ADD COLUMN google_account_email  VARCHAR(255)  NULL     DEFAULT NULL         AFTER google_sync_enabled,
    ADD COLUMN google_access_token   TEXT          NULL     DEFAULT NULL         AFTER google_account_email,
    ADD COLUMN google_refresh_token  TEXT          NULL     DEFAULT NULL         AFTER google_access_token,
    ADD COLUMN google_token_expiry   DATETIME      NULL     DEFAULT NULL         AFTER google_refresh_token,
    ADD COLUMN google_calendar_id    VARCHAR(255)  NOT NULL DEFAULT 'primary'   AFTER google_token_expiry;

-- ID do evento criado no calendário da profissional (distinto do evento da clínica)
ALTER TABLE sessoes
    ADD COLUMN google_psi_event_id VARCHAR(255) NULL DEFAULT NULL AFTER google_event_id;

-- ID do evento no calendário da profissional para bloqueios
ALTER TABLE bloqueios
    ADD COLUMN google_event_id VARCHAR(255) NULL DEFAULT NULL;
