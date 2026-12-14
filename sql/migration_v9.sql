-- Migration v9: prontuários (registros clínicos transcritos)
CREATE TABLE prontuarios (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    clinica_id    INT NOT NULL,
    paciente_id   INT NOT NULL,
    psicologa_id  INT NOT NULL,
    sessao_id     INT NULL,
    texto         TEXT NOT NULL,
    criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
