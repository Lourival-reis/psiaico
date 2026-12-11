-- PsiAiCo — Migration v2
-- SaaS multi-tenant + melhorias de cadastro
-- Execute após o schema v1 já estar criado.

-- ============================================================
-- 1. SaaS: tabela de clínicas (tenants)
-- ============================================================
CREATE TABLE IF NOT EXISTS clinicas (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome        VARCHAR(255) NOT NULL,
    slug        VARCHAR(100) NOT NULL UNIQUE COMMENT 'identificador único, ex: clinica-ana',
    plano       ENUM('basico','profissional','enterprise') NOT NULL DEFAULT 'basico',
    ativo       TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Clínica padrão (primeira instalação)
INSERT IGNORE INTO clinicas (id, nome, slug, plano) VALUES (1, 'Clínica Principal', 'principal', 'profissional');

-- ============================================================
-- 2. Adicionar clinica_id nas tabelas principais
-- ============================================================
ALTER TABLE usuarios
    ADD COLUMN clinica_id INT UNSIGNED NULL AFTER id,
    ADD CONSTRAINT fk_usr_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id);

ALTER TABLE psicologas
    ADD COLUMN clinica_id INT UNSIGNED NULL AFTER id,
    ADD CONSTRAINT fk_psi_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id);

ALTER TABLE salas
    ADD COLUMN clinica_id INT UNSIGNED NULL AFTER id,
    ADD CONSTRAINT fk_sal_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id);

ALTER TABLE tipos_atendimento
    ADD COLUMN clinica_id INT UNSIGNED NULL AFTER id,
    ADD CONSTRAINT fk_tip_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id);

ALTER TABLE convenios
    ADD COLUMN clinica_id INT UNSIGNED NULL AFTER id,
    ADD CONSTRAINT fk_con_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id);

ALTER TABLE abordagens
    ADD COLUMN clinica_id INT UNSIGNED NULL AFTER id,
    ADD CONSTRAINT fk_abor_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id);

ALTER TABLE pacientes
    ADD COLUMN clinica_id INT UNSIGNED NULL AFTER id,
    ADD CONSTRAINT fk_pac_cli FOREIGN KEY (clinica_id) REFERENCES clinicas(id);

-- Vincular registros existentes à clínica padrão
UPDATE usuarios         SET clinica_id = 1 WHERE clinica_id IS NULL;
UPDATE psicologas       SET clinica_id = 1 WHERE clinica_id IS NULL;
UPDATE salas            SET clinica_id = 1 WHERE clinica_id IS NULL;
UPDATE tipos_atendimento SET clinica_id = 1 WHERE clinica_id IS NULL;
UPDATE convenios        SET clinica_id = 1 WHERE clinica_id IS NULL;
UPDATE abordagens       SET clinica_id = 1 WHERE clinica_id IS NULL;
UPDATE pacientes        SET clinica_id = 1 WHERE clinica_id IS NULL;

-- ============================================================
-- 3. Usuário: adicionar campo nome
-- ============================================================
ALTER TABLE usuarios
    ADD COLUMN nome VARCHAR(255) NULL AFTER email;

UPDATE usuarios SET nome = 'Administrador' WHERE nome IS NULL;

-- ============================================================
-- 4. Paciente: adicionar cidade e UF
-- ============================================================
ALTER TABLE pacientes
    ADD COLUMN cidade VARCHAR(100) NULL AFTER email,
    ADD COLUMN uf     CHAR(2)      NULL AFTER cidade;

-- ============================================================
-- 5. Abordagem: adicionar campo generos
-- ============================================================
ALTER TABLE abordagens
    ADD COLUMN generos JSON NULL COMMENT 'array: masculino, feminino, nao_binario, todos'
    AFTER publicos;

-- ============================================================
-- 6. Super-admin: perfil para gestão multi-tenant
-- ============================================================
ALTER TABLE usuarios
    MODIFY COLUMN perfil ENUM('superadmin','admin','recepcao','psicologa','financeiro') NOT NULL;
