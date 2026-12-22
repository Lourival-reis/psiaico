-- migration_v16.sql — Tabela de feriados, recessos e férias
-- Run once on both local and production

CREATE TABLE IF NOT EXISTS feriados (
  id          INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clinica_id  INT NOT NULL,
  data        DATE NOT NULL,
  nome        VARCHAR(120) NOT NULL,
  categoria   ENUM('feriado','recesso','ferias') NOT NULL DEFAULT 'feriado',
  descricao   VARCHAR(255) NULL,
  ativo       TINYINT(1) NOT NULL DEFAULT 1,
  criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_feriado_clinica_data (clinica_id, data),
  KEY idx_feriados_data (clinica_id, data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
