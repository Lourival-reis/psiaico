-- Migration v9: prontuários (registros clínicos transcritos)
CREATE TABLE prontuarios (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    clinica_id   INT NOT NULL,
    paciente_id  INT NOT NULL,
    psicologa_id INT NOT NULL,
    sessao_id    INT NULL,
    texto        TEXT NOT NULL,
    criado_em    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NULL,
    FOREIGN KEY (clinica_id)  REFERENCES clinicas(id),
    FOREIGN KEY (paciente_id) REFERENCES pacientes(id),
    FOREIGN KEY (psicologa_id) REFERENCES psicologas(id),
    FOREIGN KEY (sessao_id)   REFERENCES sessoes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
