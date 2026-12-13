-- migration_v5.sql
-- Corrige registros que ainda referenciam a psicologa_id=1 (inativa)
-- para a psicologa_id=3 (ativa, mesma profissional Mirths Amaro)
-- Executar UMA VEZ no banco de produção.

-- Atualiza pacientes vinculados à profissional inativa
UPDATE pacientes
SET psicologa_id = 3
WHERE psicologa_id = 1;

-- Atualiza sessões futuras vinculadas à profissional inativa
UPDATE sessoes
SET psicologa_id = 3
WHERE psicologa_id = 1
  AND status NOT IN ('cancelada_paciente', 'cancelada_clinica', 'realizada');

-- Verifica resultado
SELECT 'pacientes vinculados à psi 3' AS info, COUNT(*) AS total
FROM pacientes WHERE psicologa_id = 3;

SELECT 'sessões futuras vinculadas à psi 3' AS info, COUNT(*) AS total
FROM sessoes WHERE psicologa_id = 3 AND inicio >= NOW();
