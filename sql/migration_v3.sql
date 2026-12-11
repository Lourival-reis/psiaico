-- PsiAiCo — Migration v3
-- Agente WhatsApp + campos público/gênero em psicologas
-- Execute no banco de produção via phpMyAdmin ou CLI.

-- ============================================================
-- 1. Público atendido e gêneros atendidos em psicologas
--    (migrados de abordagens para o profissional)
-- ============================================================
ALTER TABLE psicologas
    ADD COLUMN IF NOT EXISTS publicos JSON NULL
        COMMENT 'adulto, adolescente, infantil, casal, familia, idoso'
        AFTER especialidades;

ALTER TABLE psicologas
    ADD COLUMN IF NOT EXISTS generos_atendidos JSON NULL
        COMMENT 'masculino, feminino, nao_binario, todos'
        AFTER publicos;

-- ============================================================
-- 2. Gênero em pacientes
-- ============================================================
ALTER TABLE pacientes
    ADD COLUMN IF NOT EXISTS genero ENUM('feminino','masculino','nao_binario') NULL
        AFTER data_nascimento;

-- ============================================================
-- 3. Agente WhatsApp: histórico de conversas
-- ============================================================
CREATE TABLE IF NOT EXISTS whatsapp_conversas (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinica_id    INT UNSIGNED NOT NULL,
    telefone      VARCHAR(30)  NOT NULL,
    paciente_id   INT UNSIGNED NULL,
    historico     JSON         NULL COMMENT 'array de messages {role, content} para o Claude',
    contexto      JSON         NULL COMMENT 'dados em andamento {paciente_id, psicologa_id, tipo_id}',
    criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wa_tel_cli (telefone, clinica_id),
    CONSTRAINT fk_wa_cli FOREIGN KEY (clinica_id)  REFERENCES clinicas(id),
    CONSTRAINT fk_wa_pac FOREIGN KEY (paciente_id) REFERENCES pacientes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 4. Agente WhatsApp: deduplicação de mensagens
-- ============================================================
CREATE TABLE IF NOT EXISTS whatsapp_mensagens (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id VARCHAR(100) NOT NULL UNIQUE COMMENT 'ID da mensagem Meta — evita processar duplicatas',
    criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 5. Configurações do agente WhatsApp por clínica
--    (sementes para clinica_id = 1; ajuste para cada clínica)
-- ============================================================
INSERT IGNORE INTO configuracoes (clinica_id, chave, valor, descricao) VALUES
    (1, 'wa_phone_number_id', '', 'WhatsApp: Phone Number ID (Meta for Developers)'),
    (1, 'wa_access_token',    '', 'WhatsApp: Token de acesso permanente do usuário do sistema'),
    (1, 'wa_nome_agente',     'Sofia', 'WhatsApp: Nome com que o agente se apresenta'),
    (1, 'wa_ativo',           '0', 'WhatsApp: 1 = agente ativo, 0 = pausado');
