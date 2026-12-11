# Clínica de Psicologia — Especificação

Aplicação única de gestão para uma clínica de psicologia com N psicólogas: agenda, pacientes, convênios, atendimento via WhatsApp para pacientes e potenciais clientes (CRM), agendamento, lembretes e controle financeiro.

> **Para o Claude Code:** implemente por fases (seção 9). Comece pela Fase 1 e não avance sem os testes da fase passando. Itens marcados como **[DECISÃO]** devem ser perguntados ao usuário antes de implementar.

---

## 1. Arquitetura

- **Uma aplicação**: backend com API + painel web (recepção, psicólogas, gestão).
- **Um único agente conversacional** (WhatsApp) que opera exclusivamente por meio de ferramentas da API (seção 6). O agente não acessa o banco diretamente.
- **Rotinas agendadas determinísticas** (lembretes, cobrança, repasses). O LLM, se usado, apenas redige texto.
- **Stack** **[DECISÃO]**: confirmar linguagem/framework, banco (sugestão: PostgreSQL, por suporte a constraints de exclusão de intervalos) e frontend.
3. Tecnologias:
- Utilize PHP e banco de dados MySQL, quero criar token JWT para dar mais segurança nas requisições ao servidor;
- 
### Princípios

1. Regras de negócio ficam no backend, nunca no prompt.
2. O agente recebe o mínimo de dados necessário (LGPD).
3. Toda ação que altera dados é registrada em auditoria.
4. Conteúdo clínico (prontuário, queixas, evolução) **não** existe neste sistema e **nunca** é enviado ao LLM.

---

## 2. Modelo de dados

### 2.1 Usuários e perfis

```
usuarios
  id, email, senha_hash, perfil ('admin' | 'recepcao' | 'psicologa' | 'financeiro'),
  psicologa_id (nullable), ativo, criado_em
```

### 2.2 Psicólogas e salas

```
psicologas
  id, nome_exibicao, crp, telefone_whatsapp, email,
  atende_online (bool), atende_presencial (bool),
  percentual_repasse (decimal),   -- parte da psicóloga
  ativo, criado_em

salas
  id, nome, ativo

disponibilidades            -- grade semanal recorrente da psicóloga
  id, psicologa_id, dia_semana (0-6), hora_inicio, hora_fim,
  modalidade ('presencial' | 'online' | 'ambas'), sala_id (nullable)

bloqueios                   -- férias, folgas, compromissos
  id, psicologa_id (nullable), sala_id (nullable),
  inicio (timestamptz), fim (timestamptz), motivo
```

### 2.3 Tipos de atendimento

A duração da sessão é definida pelo **tipo de atendimento**, não pela psicóloga.

```
tipos_atendimento
  id, nome, duracao_min, intervalo_apos_min,
  valor_padrao, permite_recorrencia (bool),
  exige_elegibilidade (bool), exige_confirmacao_humana (bool), ativo

psicologa_tipos             -- quais tipos cada psicóloga atende
  psicologa_id, tipo_id, valor_override (nullable)
  PK (psicologa_id, tipo_id)
```

Seed inicial:

| nome       | duracao_min | intervalo_apos_min | permite_recorrencia | exige_elegibilidade | exige_confirmacao_humana |
|------------|-------------|--------------------|---------------------|---------------------|--------------------------|
| Social     | 40          | 10                 | true                | true                | false                    |
| Particular | 50          | 10                 | true                | false               | false                    |
| TSU        | 90          | 10                 | **[DECISÃO]**       | false               | **[DECISÃO]**            |

> **[DECISÃO]** Confirmar o que é TSU na clínica (ex.: Terapia de Sessão Única). Se for sessão única: `permite_recorrencia = false` e provavelmente `exige_confirmacao_humana = true`.
> **[DECISÃO]** Confirmar o valor de `intervalo_apos_min` (folga entre sessões).

### 2.4 Pacientes

```
pacientes
  id, contato_id (origem no CRM, nullable),
  nome_registro (not null),
  nome_social (nullable),
  apelido (nullable),
  telefone_whatsapp (unique), email (nullable),
  data_nascimento (nullable), cpf (nullable),
  psicologa_id (nullable),             -- psicóloga de referência
  elegivel_social (bool, default false),
  elegivel_social_aprovado_por (usuario_id, nullable),
  elegivel_social_aprovado_em (nullable),
  responsavel_nome (nullable), responsavel_telefone (nullable),  -- menores
  consentimento_lgpd_em (nullable),
  ativo, criado_em

paciente_convenios
  id, paciente_id, convenio_id, numero_carteirinha (nullable),
  validade (nullable), principal (bool), ativo
```

#### Regras dos três nomes (implementar como funções de domínio, com testes)

| Campo           | Uso |
|-----------------|-----|
| `nome_registro` | Somente onde a lei exige: nota fiscal, recibo, convênio, documentos formais. |
| `nome_social`   | Quando preenchido, substitui o nome de registro em **toda** tela e comunicação. |
| `apelido`       | Trato informal: mensagens de WhatsApp e lembretes. |

```
nome_exibicao(p)    = p.nome_social ?? p.nome_registro
nome_tratamento(p)  = p.apelido ?? primeiro_nome(nome_exibicao(p))
nome_documento(p)   = p.nome_registro
```

Regras obrigatórias:

- Painel, agenda e listas exibem `nome_exibicao`.
- `nome_registro` só aparece numa área restrita (perfis `admin` e `financeiro`) e na emissão de documentos.
- **O agente conversacional nunca recebe `nome_registro`** quando existe `nome_social`. As ferramentas do agente devolvem apenas `nome_tratamento`.
- Mensagens automáticas (lembretes, cobrança) usam `nome_tratamento`.
- Não registrar `nome_registro` em logs de aplicação.
- `nome_social` é dado potencialmente sensível (identidade de gênero): acesso controlado por perfil.

### 2.5 Sessões e recorrência

```
series_recorrencia
  id, paciente_id, psicologa_id, tipo_id, sala_id (nullable),
  modalidade ('presencial' | 'online'),
  dia_semana, hora_inicio, frequencia ('semanal' | 'quinzenal'),
  data_inicio, data_fim (nullable), ativa

sessoes
  id, serie_id (nullable), paciente_id, psicologa_id, tipo_id, sala_id (nullable),
  modalidade,
  inicio (timestamptz), fim (timestamptz),   -- fim GRAVADO = inicio + duracao_min do tipo
  status ('agendada' | 'confirmada' | 'realizada' | 'falta' |
          'cancelada_paciente' | 'cancelada_clinica' | 'pendente_aprovacao'),
  convenio_id (nullable),                    -- null = particular
  valor_paciente (decimal),                  -- gravado no agendamento
  valor_convenio (decimal, default 0),       -- parte paga pelo convênio
  numero_autorizacao (nullable),             -- guia/senha, quando o convênio exige
  origem ('painel' | 'whatsapp'),
  cancelada_em (nullable), motivo_cancelamento (nullable),
  criado_por (usuario_id ou 'agente'), criado_em
```

Regras:

- `fim` e valores são **gravados** no momento do agendamento. Mudanças futuras no tipo ou na tabela do convênio não alteram sessões existentes.
- Valores resolvidos pela regra da seção 3.1.
- Sessão com convênio exige: psicóloga em `psicologa_convenios`, tipo presente em `convenio_valores` e, se `exige_autorizacao`, `numero_autorizacao` antes de `confirmada`.
- Respeitar `limite_sessoes_periodo` do convênio; ao atingir, informar e oferecer particular.
- Tipo com `exige_elegibilidade = true` só pode ser agendado para paciente com `elegivel_social = true`.
- Tipo com `exige_confirmacao_humana = true`, quando agendado via WhatsApp, nasce com status `pendente_aprovacao`.
- Sessões de séries são materializadas com antecedência fixa (ex.: 8 semanas) por rotina diária.
- Conflitos são impedidos no banco (ex.: `EXCLUDE USING gist` no PostgreSQL) considerando `[inicio, fim + intervalo_apos_min)` por psicóloga e por sala, ignorando sessões canceladas.

### 2.6 Lista de espera

```
lista_espera
  id, paciente_id, psicologa_id (nullable), tipo_id,
  preferencias (jsonb: dias, faixas de horário, modalidade),
  criado_em, atendido_em (nullable)
```

### 2.7 Financeiro

```
cobrancas
  id, pagador ('paciente' | 'convenio'), paciente_id (nullable), convenio_id (nullable),
  sessao_id (nullable), competencia (yyyy-mm, para pacotes),
  valor, vencimento, status ('aberta' | 'paga' | 'cancelada' | 'vencida'),
  metodo ('pix' | 'link' | 'dinheiro' | 'cartao' | 'outro'),
  gateway_id (nullable), pago_em (nullable)

repasses
  id, psicologa_id, competencia, valor_bruto, valor_clinica, valor_psicologa,
  status ('calculado' | 'pago'), pago_em (nullable)

documentos_fiscais
  id, cobranca_id, tipo ('recibo' | 'nfse'), numero, emitido_em, url

faturas_convenio            -- lote de sessões cobrado de um convênio
  id, convenio_id, competencia, valor_total,
  status ('aberta' | 'enviada' | 'paga' | 'paga_parcial'),
  enviada_em, previsao_pagamento, pago_em, valor_glosado

fatura_itens
  fatura_id, sessao_id, valor, status ('ok' | 'glosado'), motivo_glosa (nullable)
```

A forma de cobrança da sessão vem de `convenios.forma_cobranca`:

| forma_cobranca | Gera cobrança ao paciente | Gera item de fatura ao convênio |
|---|---|---|
| `paciente_paga_clinica` | `valor_paciente` | não |
| `convenio_paga_clinica` | não | `valor_convenio` |
| `coparticipacao` | `valor_paciente` | `valor_convenio` |
| `pago_na_plataforma` | não (paciente paga na plataforma) | repasse da plataforma, conciliado por competência |
| particular (sem convênio) | `valor_paciente` | não |

> **[DECISÃO]** Gateway de pagamento (Pix/link) e emissão de NFS-e.
> **[DECISÃO]** Cobrança por sessão, por pacote mensal ou ambos.

### 2.8 Conversas, transferência e auditoria

```
conversas
  id, contato_id, paciente_id (nullable),
  convenio_id (nullable),            -- contexto ativo da conversa; null = particular
  estado ('bot' | 'humano' | 'encerrada'),
  atribuida_a (usuario_id, nullable), ultima_mensagem_em

mensagens
  id, conversa_id, direcao ('entrada' | 'saida'), autor ('paciente' | 'agente' | usuario_id),
  conteudo, criado_em
  -- retenção limitada [DECISÃO: prazo]

alertas_risco
  id, conversa_id, criado_em, notificado_para, atendido_em (nullable)

auditoria
  id, ator (usuario_id ou 'agente'), acao, entidade, entidade_id,
  antes (jsonb), depois (jsonb), criado_em
```

### 2.9 Convênios

Cada convênio tem suas próprias regras de valores e de cobrança. Inclui planos de saúde e plataformas que encaminham pacientes.

```
convenios
  id, nome,
  apelidos (text[]),              -- termos de detecção: nome da plataforma, variações, domínio
  codigo_link (unique, nullable), -- código no link wa.me exclusivo do convênio
  categoria ('plano_saude' | 'plataforma' | 'empresa' | 'outro'),
  forma_cobranca ('paciente_paga_clinica' | 'convenio_paga_clinica' |
                  'coparticipacao' | 'pago_na_plataforma'),
  exige_autorizacao (bool),
  limite_sessoes_periodo (nullable), periodo_limite ('mes' | 'ano', nullable),
  prazo_pagamento_dias (nullable),
  instrucoes_agente (text),       -- o que o agente informa/pede neste convênio (escrito pela clínica)
  encaminhamento ('agente' | 'humano'),
  ativo

convenio_valores                  -- tabela de valores por convênio e tipo
  convenio_id, tipo_id, valor_paciente, valor_convenio,
  percentual_repasse_psicologa (nullable),  -- sobrepõe o da psicóloga
  PK (convenio_id, tipo_id)
  -- tipo ausente = não coberto pelo convênio

psicologa_convenios               -- quais psicólogas atendem cada convênio
  psicologa_id, convenio_id, PK (psicologa_id, convenio_id)
```

### 2.10 Contatos (CRM)

Todo número que escreve no WhatsApp vira um contato, seja ou não paciente. Paciente é um contato convertido.

```
contatos
  id, telefone_whatsapp (unique), nome_informado (nullable),
  convenio_id (nullable),              -- detectado ou informado
  origem_deteccao ('link' | 'palavra_chave' | 'llm' | 'informado' | 'manual', nullable),
  interesse (jsonb: tipo_id, abordagem_id, modalidade, faixas_horario),
  estagio ('novo' | 'em_conversa' | 'agendou' | 'paciente' | 'perdido'),
  paciente_id (nullable),              -- preenchido na conversão
  criado_em, ultimo_contato_em
```

### 2.11 Terapias (abordagens e públicos)

Para responder "que tipos de terapia vocês têm?" sem o agente improvisar conteúdo clínico.

```
abordagens
  id, nome,                      -- ex.: TCC, Psicanálise, Terapia de Casal
  descricao_publica (text),      -- texto aprovado pela clínica; único conteúdo que o agente usa
  publicos (text[]),             -- ex.: adulto, adolescente, infantil, casal, família
  ativo

psicologa_abordagens
  psicologa_id, abordagem_id, PK (psicologa_id, abordagem_id)
```

> O agente filtra psicólogas pela abordagem e pelo público **que o contato escolheu**. Ele não recomenda abordagem.

---

## 3. Cálculo de disponibilidade

Não usar grade fixa de horários. Algoritmo, para uma psicóloga, um tipo e um intervalo de datas:

1. Partir das `disponibilidades` da psicóloga no período, filtrando pela modalidade pedida.
2. Subtrair `bloqueios` (da psicóloga e da sala) e sessões não canceladas (cada uma ocupando `[inicio, fim + intervalo_apos_min)`).
3. Em cada janela livre, gerar candidatos de início em passos de 10 min (configurável) onde caibam `duracao_min + intervalo_apos_min`.
4. Para presencial, exigir ao menos uma sala livre no mesmo intervalo.
5. Para série recorrente, validar o mesmo horário nas próximas N ocorrências e reportar conflitos.
6. Retornar no máximo X opções, priorizando horários próximos às preferências do paciente.

Com convênio no contexto, considerar apenas psicólogas em `psicologa_convenios` e tipos presentes em `convenio_valores`. Com abordagem/público escolhidos, filtrar também por `psicologa_abordagens`.

Cobrir com testes: durações mistas (40/50/90), bordas de janela, bloqueio parcial, conflito de sala, filtro por convênio, fuso `America/Sao_Paulo`.

### 3.1 Resolução de valores

Entrada: tipo, psicóloga, convênio (opcional).

1. **Com convênio**: buscar `convenio_valores(convenio_id, tipo_id)`.
   - Não encontrado → tipo não coberto. Informar e oferecer como particular.
   - Psicóloga fora de `psicologa_convenios` → não pode atender por esse convênio.
   - Resultado: `valor_paciente`, `valor_convenio`, forma de cobrança do convênio.
2. **Particular (sem convênio)**: `psicologa_tipos.valor_override` ?? `tipos_atendimento.valor_padrao`; `valor_convenio = 0`.
3. **Social**: somente para paciente com `elegivel_social = true`. Para contatos, o agente informa que existe a modalidade e que ela depende de avaliação da clínica **[DECISÃO: divulgar valor ou não]**.

Repasse da psicóloga: `convenio_valores.percentual_repasse_psicologa` ?? `psicologas.percentual_repasse`.

Testes obrigatórios: tipo coberto e não coberto, coparticipação, override por psicóloga, convênio inativo.

---

## 4. Painel web

- **Recepção**: agenda por psicóloga e por sala (dia/semana), cadastro de pacientes, agendar/remarcar/cancelar, fila de conversas transferidas, aprovação de sessões `pendente_aprovacao`, lista de espera.
- **Psicóloga**: própria agenda, bloqueios, confirmações do dia. Não vê dados financeiros de outras psicólogas.
- **Financeiro**: cobranças, baixa manual, repasses por competência, documentos.
- **CRM**: contatos por estágio, origem e convênio; conversas; conversão de contato em paciente; correção manual do convênio detectado.
- **Admin**: psicólogas, salas, tipos de atendimento, convênios e tabelas de valores, abordagens, usuários, políticas.

---

## 5. Políticas configuráveis

```
configuracoes
  antecedencia_minima_cancelamento_h   -- ex.: 24
  cobrar_falta (bool)
  cobrar_cancelamento_tardio (bool)
  antecedencia_lembrete_h              -- ex.: 24
  horizonte_materializacao_semanas     -- ex.: 8
  passo_slots_min                      -- ex.: 10
  horario_atendimento_humano           -- para transferências
```

---

## 6. Agente de WhatsApp

### 6.1 Canal

- API oficial do WhatsApp (Cloud API da Meta ou provedor oficial). **Não** usar bibliotecas não oficiais.
- Mensagens iniciadas pela clínica (lembretes, cobrança) usam **templates aprovados**.
- Webhook de entrada → localiza ou cria `contato` pelo telefone → detecta convênio (6.2) → se `conversas.estado = 'humano'`, não aciona o agente.
- O canal atende **pacientes e não clientes** (potenciais clientes que querem saber valores, horários e tipos de terapia).

### 6.2 Identificação do convênio e encaminhamento

Potenciais clientes de convênios costumam chegar com mensagens como "Te vi na plataforma X e queria saber...". A detecção roda na primeira mensagem da conversa (ou enquanto o contato não tiver convênio definido), nesta ordem, parando no primeiro resultado:

1. **Link**: a mensagem contém o `codigo_link` de um convênio (recomendado: cada plataforma divulga um link wa.me próprio com texto pré-preenchido contendo um código discreto).
2. **Palavra-chave**: normalizar o texto (minúsculas, sem acentos) e procurar os `apelidos` dos convênios ativos.
3. **LLM**: classificar a mensagem **somente entre os convênios cadastrados**, retornando `convenio_id` ou `nenhum` com nível de confiança. Aceitar apenas acima de um limiar configurável.
4. **Nada encontrado** → seguir como **particular** (`convenio_id = null`).

Casos especiais:

- Mais de um convênio encontrado → o agente pergunta qual.
- O contato menciona um convênio depois, ou diz que não veio de convênio → o agente chama `definir_convenio` e o contexto muda.
- Registrar `origem_deteccao` no contato, para relatórios de origem e correção manual no painel.

Encaminhamento conforme o resultado:

- **Com convênio**: o contexto da conversa passa a ser o do convênio (instruções, tabela de valores, tipos cobertos, psicólogas que atendem, forma de cobrança, exigência de autorização). Se `encaminhamento = 'humano'`, o agente cumprimenta, coleta nome e interesse e transfere para a fila daquele convênio.
- **Particular**: contexto de valores particulares e de todas as psicólogas.

### 6.3 Escopo

O agente **faz**: atender não clientes (valores, horários disponíveis, tipos de atendimento, abordagens e públicos atendidos), responder dúvidas administrativas (modalidades, endereço, políticas, regras do convênio), agendar, remarcar, cancelar, confirmar presença, informar pendências financeiras, cadastrar paciente novo (dados mínimos, convertendo o contato) e transferir para humano.

O agente **não faz**: acolhimento clínico, triagem de queixa, recomendação de abordagem ou de psicóloga por critério clínico, orientação de saúde, negociação de valores, concessão de valor social, ou informação de valores de um convênio fora do contexto daquele convênio.

### 6.4 Ferramentas (endpoints internos, com validação no backend)

| Ferramenta | Entrada | Saída |
|---|---|---|
| `identificar_contato` | telefone | `{contato_id, e_paciente, nome_tratamento, convenio, estagio}` |
| `definir_convenio` | convenio_id ou `nenhum` | contexto do convênio (instruções, tipos cobertos, forma de cobrança) |
| `listar_tipos_e_abordagens` | — | tipos cobertos no contexto, durações, abordagens com `descricao_publica` |
| `consultar_valores` | tipo_id? | valores do contexto (convênio ou particular) e forma de cobrança |
| `buscar_horarios` | tipo_id, modalidade, abordagem_id?, preferências | opções filtradas pelo contexto (não exige cadastro) |
| `cadastrar_paciente` | nome, apelido?, nome_social?, carteirinha? | `paciente_id` (converte o contato) |
| `agendar` | opção escolhida, recorrente?, numero_autorizacao? | sessão(ões) criada(s) ou erro de regra (exige paciente cadastrado) |
| `listar_sessoes` | paciente_id | próximas sessões (data, hora, psicóloga, modalidade) |
| `remarcar` | sessao_id, nova opção | resultado + aviso de política |
| `cancelar` | sessao_id, motivo | resultado + aviso de cobrança, se houver |
| `confirmar_presenca` | sessao_id | ok |
| `consultar_pendencias` | paciente_id | cobranças abertas + link de pagamento |
| `transferir_para_humano` | motivo | ok (muda estado da conversa) |
| `registrar_alerta_risco` | resumo curto | ok (notifica responsável) |

Todas as ferramentas:

- operam só sobre o contato identificado pelo telefone da conversa (nunca por ID vindo do texto do usuário);
- usam o convênio do contexto da conversa para valores, tipos e psicólogas; o agente não passa valores como parâmetro;
- devolvem apenas `nome_tratamento`, jamais `nome_registro`;
- registram auditoria com ator `agente`.

### 6.5 Segurança e crise (obrigatório)

- Se a mensagem indicar risco (ideação suicida, autolesão, violência, crise aguda), o agente:
  1. responde com acolhimento breve e não clínico;
  2. informa **CVV 188** (24h) e **SAMU 192**;
  3. chama `registrar_alerta_risco` e `transferir_para_humano`;
  4. não tenta continuar o fluxo de agendamento.
- **[DECISÃO]** Quem recebe alertas de risco, por qual canal, e o que acontece fora do horário de atendimento.
- Testes de prompt com casos de risco são obrigatórios antes de ir para produção.

### 6.6 Transferência para humano

Transferir quando: o paciente pedir, houver risco, o agente falhar duas vezes na mesma tarefa, houver pedido fora de escopo (negociação, reclamação, dúvida clínica) ou tipo com `exige_confirmacao_humana`.

---

## 7. Rotinas agendadas

| Rotina | Frequência | Ação |
|---|---|---|
| Materializar séries | diária | gera sessões até o horizonte configurado |
| Lembrete/confirmação | horária | envia template às sessões que entram na janela de lembrete |
| Vaga liberada | por evento (cancelamento) | oferece horário à lista de espera compatível |
| Cobrança | diária | gera cobranças, marca vencidas, envia lembrete de pendência |
| Repasses | mensal | calcula repasse por psicóloga e competência |
| Agenda do dia | diária (manhã) | envia resumo à psicóloga |

---

## 8. LGPD e ética

- Dados de saúde e nome social são dados sensíveis: controle de acesso por perfil, criptografia em repouso para campos sensíveis, HTTPS.
- Registrar consentimento (`consentimento_lgpd_em`) no primeiro contato.
- Nada de conteúdo clínico no sistema ou no LLM.
- Logs sem `nome_registro`, CPF ou conteúdo de mensagens em texto aberto.
- Política de retenção das mensagens **[DECISÃO]**.
- Contatos que não viraram pacientes: prazo de retenção e anonimização **[DECISÃO]**.
- Aviso de privacidade na primeira resposta a qualquer contato novo.
- Validar fluxos com a responsável técnica da clínica (Código de Ética e resoluções do CFP).

---

## 9. Fases

### Fase 1 — Núcleo de agenda
- Modelo de dados das seções 2.1–2.6, 2.9 e 2.11, com seed dos tipos.
- Resolução de valores (3.1) com testes.
- Cadastro de convênios, tabelas de valores e abordagens no painel.
- Funções de nome (2.4) com testes.
- Cálculo de disponibilidade (seção 3) com testes.
- CRUD e painel da recepção: psicólogas, salas, tipos, pacientes, agenda, recorrência.
- Auditoria.

### Fase 2 — Agente de WhatsApp
- Webhook, contatos (2.10), conversas, ferramentas da seção 6.4.
- Detecção de convênio e encaminhamento (6.2), com testes por convênio cadastrado e casos sem convênio.
- Transferência para humano e filas (geral e por convênio) no painel.
- Fluxo de risco (6.5) com testes.

### Fase 3 — Lembretes e lista de espera
- Templates, rotina de lembrete/confirmação, oferta de vaga liberada.

### Fase 4 — Financeiro
- Cobranças conforme `forma_cobranca`, integração de pagamento, recibos/NFS-e, repasses.
- Faturamento de convênios, glosas e conciliação de plataformas.

### Fase 5 — Psicólogas e gestão
- Resumo diário para psicólogas, relatórios (ocupação, faltas, faturamento, inadimplência).
- Funil do CRM por origem e convênio (contatos → agendamento → paciente).

---

## 10. Decisões em aberto

- [ ] Stack (linguagem, framework, banco, frontend)
- [ ] Significado e regras do TSU
- [ ] Intervalo entre sessões
- [ ] Gateway de pagamento e emissão de NFS-e
- [ ] Cobrança por sessão, pacote mensal ou ambos
- [ ] Responsável por alertas de risco e plantão fora do horário
- [ ] Retenção das mensagens de WhatsApp
- [ ] Atendimento de menores (fluxo com responsável)
- [ ] Lista de convênios com tabela de valores, forma de cobrança, autorização e limites
- [ ] Termos de detecção e links wa.me por plataforma
- [ ] Convênios que devem ir direto para atendimento humano
- [ ] O que o agente informa sobre atendimento social a não clientes
- [ ] Retenção de dados de contatos que não viraram pacientes
