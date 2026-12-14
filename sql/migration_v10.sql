-- Migration v10: Anamnese CFP — campos Bloco A em pacientes + tabelas clínicas

ALTER TABLE pacientes
  ADD COLUMN genero_pronomes VARCHAR(100) NULL AFTER genero,
  ADD COLUMN estado_civil ENUM('solteiro','casado','uniao_estavel','divorciado','viuvo','outro') NULL AFTER genero_pronomes,
  ADD COLUMN escolaridade VARCHAR(100) NULL AFTER estado_civil,
  ADD COLUMN profissao VARCHAR(150) NULL AFTER escolaridade,
  ADD COLUMN composicao_familiar TEXT NULL AFTER profissao,
  ADD COLUMN endereco_json TEXT NULL AFTER composicao_familiar,
  ADD COLUMN contato_emergencia_json TEXT NULL AFTER endereco_json;

CREATE TABLE prontuarios_clinicos (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    clinica_id    INT NOT NULL,
    paciente_id   INT NOT NULL,
    psicologa_id  INT NOT NULL,
    status        ENUM('ativo','encerrado','arquivado') NOT NULL DEFAULT 'ativo',
    encerrado_em  DATETIME NULL,
    retencao_ate  DATE NULL,
    criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE anamnese_entradas (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    prontuario_id  INT NOT NULL,
    psicologa_id   INT NOT NULL,
    bloco_b_crypt  MEDIUMTEXT NULL,
    bloco_c_crypt  MEDIUMTEXT NULL,
    bloco_d_crypt  MEDIUMTEXT NULL,
    bloco_e_crypt  MEDIUMTEXT NULL,
    assinado       TINYINT(1) NOT NULL DEFAULT 0,
    assinado_em    DATETIME NULL,
    crp_assinatura VARCHAR(20) NULL,
    criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em  DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
