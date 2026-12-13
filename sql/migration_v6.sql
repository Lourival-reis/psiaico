-- migration_v6.sql
-- Normaliza telefone_whatsapp dos pacientes para formato internacional (55 + DDD + número).
-- Executar UMA VEZ no banco de produção.

-- Visualiza antes de executar (opcional):
-- SELECT id, nome_registro, telefone_whatsapp FROM pacientes WHERE ativo = 1;

-- Adiciona 55 em frente a números com 10 ou 11 dígitos (sem código de país)
UPDATE pacientes
SET telefone_whatsapp = CONCAT('55', REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', ''))
WHERE REGEXP_REPLACE(telefone_whatsapp, '[^0-9]', '') REGEXP '^[0-9]{10,11}$';

-- Verifica resultado
SELECT id, nome_registro, telefone_whatsapp
FROM pacientes
WHERE ativo = 1
ORDER BY id;
