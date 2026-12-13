-- migration_v6.sql
-- Adiciona cod_pais à tabela pacientes e normaliza telefones existentes.
-- Executar UMA VEZ no banco de produção.

-- 1. Adiciona coluna cod_pais com default '55'
ALTER TABLE pacientes
    ADD COLUMN cod_pais VARCHAR(5) NOT NULL DEFAULT '55'
    AFTER apelido;

-- 2. Remove o '55' do início dos telefones que já tinham o código do país
--    (ex: '553199582423' → '3199582423')
UPDATE pacientes
SET telefone_whatsapp = SUBSTRING(REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', ''), 3)
WHERE REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', '') REGEXP '^55[0-9]{10,11}$';

-- 3. Verifica resultado
SELECT id, nome_registro, cod_pais, telefone_whatsapp FROM pacientes ORDER BY id;
