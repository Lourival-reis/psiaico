-- PsiAiCo — Seed v2 (SaaS)

USE psiaico;

-- Clínica padrão
INSERT INTO clinicas (id, nome, slug, plano) VALUES (1, 'Clínica Principal', 'principal', 'profissional');

-- Tipos de atendimento
-- TSU = Terapia de Sessão Única: permite_recorrencia=0, exige_confirmacao_humana=1
INSERT INTO tipos_atendimento (clinica_id, nome, duracao_min, intervalo_apos_min, valor_padrao, permite_recorrencia, exige_elegibilidade, exige_confirmacao_humana)
VALUES
  (1, 'Social',     40, 10, 0.00, 1, 1, 0),
  (1, 'Particular', 50, 10, 0.00, 1, 0, 0),
  (1, 'TSU',        90, 10, 0.00, 0, 0, 1);

-- Configurações padrão da clínica
INSERT INTO configuracoes (clinica_id, chave, valor, descricao) VALUES
  (1, 'antecedencia_minima_cancelamento_h', '24',          'Horas mínimas para cancelar sem cobrança'),
  (1, 'cobrar_falta',                        'false',       'Cobrar sessão em caso de falta'),
  (1, 'cobrar_cancelamento_tardio',          'false',       'Cobrar cancelamento fora do prazo'),
  (1, 'antecedencia_lembrete_h',             '24',          'Horas antes da sessão para enviar lembrete'),
  (1, 'horizonte_materializacao_semanas',    '8',           'Semanas à frente para materializar séries'),
  (1, 'passo_slots_min',                     '10',          'Passo em minutos para sugerir horários'),
  (1, 'horario_atendimento_humano',          '08:00-18:00', 'Horário de atendimento humano');

-- Usuário admin padrão — Senha: Admin@123
INSERT INTO usuarios (clinica_id, email, nome, senha_hash, perfil, ativo)
VALUES (1, 'admin@psiaico.com.br', 'Administrador',
        '$2y$10$m/9um8E7JQInGIhlqacyXuuozyBZfuva8GpzudIdECIkuv/SPZAai',
        'admin', 1);
