-- Migration v9 FK: foreign keys da tabela prontuarios (opcional)
ALTER TABLE prontuarios
    ADD CONSTRAINT fk_pront_clinica   FOREIGN KEY (clinica_id)   REFERENCES clinicas(id),
    ADD CONSTRAINT fk_pront_paciente  FOREIGN KEY (paciente_id)  REFERENCES pacientes(id),
    ADD CONSTRAINT fk_pront_psicologa FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    ADD CONSTRAINT fk_pront_sessao    FOREIGN KEY (sessao_id)    REFERENCES sessoes(id) ON DELETE SET NULL;
