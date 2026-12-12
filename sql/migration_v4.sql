-- migration_v4.sql
-- Amplia configuracoes.valor de VARCHAR(500) para TEXT
-- Necessário para armazenar prompts longos (wa_prompt_clinica, etc.)

ALTER TABLE configuracoes
    MODIFY COLUMN valor TEXT NOT NULL;
