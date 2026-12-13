-- Migration v8: convenio padrão do paciente
ALTER TABLE pacientes
  ADD COLUMN convenio_id INT NULL AFTER psicologa_id,
  ADD CONSTRAINT fk_pacientes_convenio
      FOREIGN KEY (convenio_id) REFERENCES convenios(id) ON DELETE SET NULL;
