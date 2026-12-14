-- Migration v11: Foto de paciente, logo da clínica e atestados de comparecimento CFP

-- Adiciona foto_path à tabela pacientes
ALTER TABLE pacientes ADD COLUMN foto_path VARCHAR(255) NULL AFTER contato_emergencia_json;

-- Tabela de atestados
CREATE TABLE atestados (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  clinica_id       INT NOT NULL,
  paciente_id      INT NOT NULL,
  psicologa_id     INT NOT NULL,
  sessao_id        INT NULL,
  tipo             ENUM('comparecimento','encaminhamento','outro') NOT NULL DEFAULT 'comparecimento',
  hash_verificacao VARCHAR(64) NOT NULL,
  data_atendimento DATE NOT NULL,
  hora_inicio      TIME NULL,
  hora_fim         TIME NULL,
  gerado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  gerado_por       INT NOT NULL,
  UNIQUE KEY uk_hash (hash_verificacao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
