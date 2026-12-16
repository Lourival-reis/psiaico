-- Migration v14 — Pronome de tratamento do profissional
-- Adiciona campo para o profissional definir como quer ser chamado (Dr., Dra., Psi., etc.)

ALTER TABLE psicologas
    ADD COLUMN pronome_tratamento VARCHAR(20) NULL DEFAULT NULL
    AFTER nome_exibicao;
