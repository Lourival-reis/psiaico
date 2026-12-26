-- migration_v17: adiciona coluna pais em pacientes (default Brasil)
ALTER TABLE pacientes
  ADD COLUMN pais VARCHAR(100) NULL DEFAULT 'Brasil' AFTER uf;
