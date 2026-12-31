<?php
// includes/agent_wa.php — Agente WhatsApp com Claude (tool use)

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/disponibilidade.php';
require_once __DIR__ . '/valores.php';
require_once __DIR__ . '/alertas.php';

// ── Log de debug ─────────────────────────────────────────────────────────────
function _wa_log_agent(string $msg, mixed $data = null): void {
    $logfile = __DIR__ . '/../logs/webhook_wa.log';
    $line    = '[' . date('Y-m-d H:i:s') . '] [AGENT] ' . $msg;
    if ($data !== null) {
        $line .= ' ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    @file_put_contents($logfile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

// ── Ponto de entrada ──────────────────────────────────────────────────────────

/**
 * Processa uma mensagem recebida e retorna a resposta do agente.
 */
function agent_processar(string $telefone, string $texto, int $clinica_id): string {
    $pdo = db();

    // Normaliza para E.164 canônico (55 + DDD + 9 + 8 dígitos = 13 dígitos BR)
    // Evita divergência quando WA envia com/sem o 9 extra (ex: 553199... vs 55319...)
    $cfg_fone = clinica_config($clinica_id, ['fone_cod_pais_padrao'], ['fone_cod_pais_padrao' => '55']);
    $cod_pais = $cfg_fone['fone_cod_pais_padrao'] ?: '55';
    $telefone = $cod_pais . _wa_normalizar_fone($telefone, $cod_pais, '');

    $conversa = _wa_carregar_conversa($telefone, $clinica_id, $pdo);

    // Respeita flag ia_pausada do CRM — se atendimento humano assumiu, não responde
    if (!empty($conversa['ia_pausada'])) {
        _wa_log_agent('IA pausada — mensagem ignorada pelo agente', ['telefone' => $telefone]);
        return '';
    }

    // Vincula paciente_id cedo — se conversa não tem paciente, busca pelo telefone agora.
    // Corrige o caso de pacientes cadastrados cujas conversas têm paciente_id = NULL
    // (criadas antes do cadastro ou antes da ferramenta buscar_paciente ser chamada).
    if (empty($conversa['paciente_id'])) {
        $pac_link = _ft_buscar_paciente($telefone, $clinica_id, $pdo);
        if (!empty($pac_link['paciente_id'])) {
            $pac_link_id = (int)$pac_link['paciente_id'];
            try {
                $pdo->prepare(
                    "UPDATE whatsapp_conversas SET paciente_id = ?
                     WHERE telefone = ? AND clinica_id = ?"
                )->execute([$pac_link_id, $telefone, $clinica_id]);
            } catch (Throwable $e) {}
            $conversa['paciente_id']            = $pac_link_id;
            $conversa['contexto']['paciente_id'] = $pac_link_id;
            if (!empty($pac_link['psicologa_id'])) {
                $conversa['contexto']['psicologa_id'] = (int)$pac_link['psicologa_id'];
            }
            _wa_log_agent('vinculou_paciente_por_telefone', ['paciente_id' => $pac_link_id]);
        }
    }

    $historico_anterior = $conversa['historico'] ?? [];
    $nova_conversa      = empty($historico_anterior);

    $historico   = $historico_anterior;
    $historico[] = ['role' => 'user', 'content' => $texto];

    // Pré-executa ferramentas críticas para cancelamento / consulta de sessões.
    // Resolve o paciente pelo telefone se ainda não estiver no contexto, garantindo
    // que o pre_exec dispare mesmo na primeira mensagem onde paciente_id é null.
    $paciente_id_ctx = $conversa['contexto']['paciente_id'] ?? null;
    $texto_lower     = mb_strtolower($texto, 'UTF-8');
    $intent_cancelar = (bool) preg_match('/cancel|desmark|desmarca|remarc|alter\w*|troc.*hor/u', $texto_lower);
    $intent_sessoes  = (bool) preg_match('/horário|horario|agendad|sessão|sessao|consulta|próxim|proxim|marcad/u', $texto_lower);

    if (($intent_cancelar || $intent_sessoes)) {
        // Se paciente ainda não está no contexto, resolve pelo telefone agora
        if (!$paciente_id_ctx) {
            $pac_fast = _ft_buscar_paciente($telefone, $clinica_id, $pdo);
            if (!empty($pac_fast['paciente_id'])) {
                $paciente_id_ctx = (int)$pac_fast['paciente_id'];
                // Atualiza contexto in-memory para o loop e para pre_exec
                $conversa['contexto']['paciente_id'] = $paciente_id_ctx;
                if (!empty($pac_fast['psicologa_id'])) {
                    $conversa['contexto']['psicologa_id'] = (int)$pac_fast['psicologa_id'];
                }
                _wa_log_agent('pre_exec resolveu_paciente', ['paciente_id' => $paciente_id_ctx]);
            }
        }

        if ($paciente_id_ctx) {
            $res_sessoes = _ft_buscar_sessoes($paciente_id_ctx, $clinica_id, $pdo);
            $tool_id = 'pre_' . bin2hex(random_bytes(8));
            $historico[] = [
                'role'    => 'assistant',
                'content' => [[
                    'type'  => 'tool_use',
                    'id'    => $tool_id,
                    'name'  => 'buscar_sessoes_paciente',
                    'input' => new stdClass(),
                ]],
            ];
            $historico[] = [
                'role'    => 'user',
                'content' => [[
                    'type'        => 'tool_result',
                    'tool_use_id' => $tool_id,
                    'content'     => json_encode($res_sessoes, JSON_UNESCAPED_UNICODE),
                ]],
            ];
            _wa_log_agent('pre_exec buscar_sessoes', ['total' => count($res_sessoes['sessoes'] ?? [])]);
        }
    }

    $system = _wa_system_prompt($conversa['contexto'] ?? [], $clinica_id, $telefone, $nova_conversa);

    ['texto' => $resposta, 'contexto' => $novo_ctx, 'paciente_id' => $pac_id, 'messages' => $full_messages] =
        _wa_claude_loop($historico, $system, $conversa['contexto'] ?? [], $clinica_id, $pdo, $telefone);

    // Salva histórico completo (incluindo tool_use/tool_result) para que Claude
    // tenha acesso a sessao_id e outros dados nas próximas rodadas.
    // Limita e sanitiza para não enviar tool_result órfão na próxima chamada.
    $historico_salvar = _wa_sanitizar_historico(array_slice($full_messages, -30));

    // Atualiza campos de CRM: direção da última mensagem e resumo
    $ultima_direcao = $resposta ? 'saida' : 'entrada';
    $ultima_resumo  = mb_substr($resposta ?: $texto, 0, 200);

    _wa_salvar_conversa($telefone, $clinica_id, $historico_salvar, $novo_ctx, $pac_id, $pdo,
                        $ultima_direcao, $ultima_resumo);

    // ── Alerta de emergência ──────────────────────────────────────────────────
    // Detecta pedidos de socorro no texto do paciente
    if (_wa_detectar_sos($texto)) {
        // Salva alerta interno (confiável, independe da janela WA de 24h)
        alerta_salvar($clinica_id, 'sos', $telefone,
            "🚨 Pedido de socorro de +{$telefone}: \"{$texto}\"");

        // Tenta também notificar via WA
        // (funciona se o número tiver conversado nas últimas 24h;
        //  caso contrário o alerta interno garante a notificação)
        $cfg_em  = clinica_config($clinica_id, ['fone_emergencia'], ['fone_emergencia' => '']);
        $fone_em = preg_replace('/\D/', '', $cfg_em['fone_emergencia'] ?? '');
        if ($fone_em) {
            $ok_em = wa_send_text($fone_em,
                "🚨 *ALERTA DE EMERGÊNCIA*\n\nMensagem recebida de: +{$telefone}\n\n\"{$texto}\"",
                $clinica_id);
            _wa_log_agent('sos_emergencia', ['telefone' => $telefone, 'fone_em' => $fone_em, 'wa_ok' => $ok_em]);
        }
    }

    return $resposta;
}

// ── Detecção de SOS ───────────────────────────────────────────────────────────

/**
 * Retorna true se o texto contém sinais de pedido de socorro ou crise.
 */
function _wa_detectar_sos(string $texto): bool {
    $t = mb_strtolower($texto, 'UTF-8');
    return (bool) preg_match(
        '/socorro|me\s*mat(ar|ando|ei)|suicid|me\s*machucar|n[aã]o\s*(quero|consigo)\s*(mais\s*)?(viver|continuar)|crise|ajuda\s*urgente|emerg[eê]ncia|911|190|192|193|samu/u',
        $t
    );
}

// ── Loop de raciocínio com ferramentas ────────────────────────────────────────

function _wa_claude_loop(
    array  $messages,
    string $system,
    array  $contexto,
    int    $clinica_id,
    PDO    $pdo,
    string $telefone = ''
): array {
    $ferramentas    = _wa_ferramentas();
    $contexto_atual = $contexto;
    $paciente_id    = $contexto['paciente_id'] ?? null;

    for ($rodada = 0; $rodada < 8; $rodada++) {
        $resp = _wa_chamar_claude($messages, $system, $ferramentas);

        if (!$resp) {
            return [
                'texto'       => 'Desculpe, estou com dificuldades técnicas no momento. Por favor, tente novamente em alguns instantes. 🙏',
                'contexto'    => $contexto_atual,
                'paciente_id' => $paciente_id,
                'messages'    => $messages,
            ];
        }

        $stop = $resp['stop_reason'] ?? 'end_turn';

        // Resposta final em texto
        if ($stop === 'end_turn') {
            $texto = '';
            foreach (($resp['content'] ?? []) as $bloco) {
                if (($bloco['type'] ?? '') === 'text') $texto .= $bloco['text'];
            }
            $texto = trim($texto) ?: 'Como posso ajudar?';

            // Adiciona a resposta final ao messages para ser salva no histórico
            $messages[] = ['role' => 'assistant', 'content' => $resp['content']];

            _wa_log_agent('loop fim', ['rodada' => $rodada]);
            return [
                'texto'       => $texto,
                'contexto'    => $contexto_atual,
                'paciente_id' => $paciente_id,
                'messages'    => $messages,
            ];
        }

        // Uso de ferramentas
        if ($stop === 'tool_use') {
            $messages[] = ['role' => 'assistant', 'content' => $resp['content']];
            $resultados = [];

            foreach ($resp['content'] as $bloco) {
                if (($bloco['type'] ?? '') !== 'tool_use') continue;

                $resultado = _wa_executar_ferramenta(
                    $bloco['name'],
                    $bloco['input'] ?? [],
                    $clinica_id,
                    $pdo,
                    $contexto_atual,
                    $telefone
                );

                // Propaga atualizações de contexto vindas da ferramenta
                if (isset($resultado['_contexto'])) {
                    $contexto_atual = array_merge($contexto_atual, $resultado['_contexto']);
                    if (isset($contexto_atual['paciente_id'])) {
                        $paciente_id = (int)$contexto_atual['paciente_id'];
                    }
                    unset($resultado['_contexto']);
                }

                // ── Progressão automática de etapa CRM ───────────────────────
                switch ($bloco['name']) {
                    case 'buscar_paciente_por_telefone':
                        // Paciente identificado → Em Triagem
                        if (!empty($resultado['encontrado'])) {
                            _wa_avancar_etapa($telefone, $clinica_id, 'triagem', $pdo);
                        }
                        break;
                    case 'registrar_paciente':
                        // Novo paciente cadastrado → Em Triagem
                        if (!empty($resultado['paciente_id'])) {
                            _wa_avancar_etapa($telefone, $clinica_id, 'triagem', $pdo);
                        }
                        break;
                    case 'buscar_horarios_disponiveis':
                        // Horários apresentados ao paciente → Aguardando Escolha
                        if (!empty($resultado['horarios'])) {
                            _wa_avancar_etapa($telefone, $clinica_id, 'aguardando_horario', $pdo);
                        }
                        break;
                    case 'criar_agendamento':
                        // Agendamento criado com sucesso → Agendado (1ª Consulta)
                        if (!empty($resultado['sessao_id'])) {
                            _wa_avancar_etapa($telefone, $clinica_id, 'agendado', $pdo);
                        }
                        break;
                }

                $resultados[] = [
                    'type'        => 'tool_result',
                    'tool_use_id' => $bloco['id'],
                    'content'     => json_encode($resultado, JSON_UNESCAPED_UNICODE),
                ];
            }

            $messages[] = ['role' => 'user', 'content' => $resultados];
            continue;
        }

        break;
    }

    return [
        'texto'       => 'Desculpe, não consegui processar sua solicitação. Tente novamente.',
        'contexto'    => $contexto_atual,
        'paciente_id' => $paciente_id,
        'messages'    => $messages,
    ];
}

// ── Chamada à API do Claude ───────────────────────────────────────────────────

/**
 * Garante que todo tool_use.input no array de mensagens é um objeto JSON ({})
 * e nunca um array PHP vazio ([]) que json_encode converte em [].
 * PHP decodifica {} como [] ao usar json_decode com assoc=true.
 */
function _wa_sanitizar_messages(array $messages): array {
    foreach ($messages as &$msg) {
        if (!isset($msg['content']) || !is_array($msg['content'])) continue;
        foreach ($msg['content'] as &$bloco) {
            if (($bloco['type'] ?? '') !== 'tool_use') continue;
            if (!isset($bloco['input'])) {
                $bloco['input'] = new stdClass();
            } elseif (is_array($bloco['input'])) {
                // array vazio [] → objeto vazio {}
                // array associativo ['k'=>'v'] → permanece como associativo (json_encode já gera objeto)
                if (empty($bloco['input'])) {
                    $bloco['input'] = new stdClass();
                }
                // array com chaves numéricas sequenciais seria inválido para input de tool_use
                // — converte para objeto para garantir
                elseif (array_keys($bloco['input']) === range(0, count($bloco['input']) - 1)) {
                    $bloco['input'] = (object)$bloco['input'];
                }
            }
        }
        unset($bloco);
    }
    unset($msg);
    return $messages;
}

function _wa_chamar_claude(array $messages, string $system, array $ferramentas): ?array {
    // Sanitiza TODOS os tool_use.input antes de enviar — PHP decodifica {} como []
    $messages = _wa_sanitizar_messages($messages);

    $payload = [
        'model'      => CLAUDE_MODEL_WA,
        'max_tokens' => 1024,
        'system'     => [[
            'type'          => 'text',
            'text'          => $system,
            'cache_control' => ['type' => 'ephemeral'], // prompt caching — reduz custo
        ]],
        'tools'    => $ferramentas,
        'messages' => $messages,
    ];

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'x-api-key: '          . CLAUDE_API_KEY,
            'anthropic-version: 2023-06-01',
            'anthropic-beta: prompt-caching-2024-07-31',
            'content-type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);

    $body = curl_exec($ch);
    $err  = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($err) {
        _wa_log_agent('Claude API erro curl', ['erro' => $err]);
        return null;
    }

    $data = json_decode($body, true);

    if (!$data || !isset($data['content'])) {
        _wa_log_agent('Claude API falhou', ['http' => $code, 'body' => substr($body, 0, 500)]);
        return null;
    }

    return $data;
}

// ── System Prompt ─────────────────────────────────────────────────────────────

function _wa_system_prompt(array $contexto, int $clinica_id, string $telefone_remetente = '', bool $nova_conversa = false): string {
    $pdo  = db();
    $stmt = $pdo->prepare('SELECT nome FROM clinicas WHERE id = ?');
    $stmt->execute([$clinica_id]);
    $clinica      = $stmt->fetch();
    $nome_clinica = $clinica['nome'] ?? 'Clínica';

    // Nome do agente configurado por clínica
    $cfg        = wa_config($clinica_id);
    $nome_agente = $cfg['wa_nome_agente'] ?: 'Sofia';

    $ctx_str = '';
    if (!empty($contexto['paciente_id'])) {
        $stmt = $pdo->prepare('SELECT nome_registro, nome_social FROM pacientes WHERE id = ?');
        $stmt->execute([$contexto['paciente_id']]);
        $pac = $stmt->fetch();
        if ($pac) {
            $nome    = $pac['nome_social'] ?: $pac['nome_registro'];
            $ctx_str = "\n\nPaciente identificado nesta conversa: $nome (ID {$contexto['paciente_id']}).";
        }
    }

    $hoje      = date('Y-m-d');
    $dias_pt   = ['Domingo','Segunda-feira','Terça-feira','Quarta-feira','Quinta-feira','Sexta-feira','Sábado'];
    $hoje_nome = $dias_pt[(int)date('w')];

    // Defaults de telefone da clínica
    $cfg_fone      = clinica_config($clinica_id,
        ['fone_cod_pais_padrao', 'fone_ddd_padrao'],
        ['fone_cod_pais_padrao' => '55', 'fone_ddd_padrao' => '']
    );
    $cod_pais_pad  = $cfg_fone['fone_cod_pais_padrao'] ?: '55';
    $ddd_padrao    = $cfg_fone['fone_ddd_padrao'] ?: '';

    $bloco_fone = $telefone_remetente
        ? "\nNÚMERO DESTA CONVERSA: {$telefone_remetente} — nunca peça o telefone ao paciente."
        : '';
    if ($ddd_padrao) {
        $bloco_fone .= "\nSe o paciente informar um número sem DDD (menos de 10 dígitos sem o código do país), acrescente o DDD padrão da clínica: {$ddd_padrao}.";
    }

    // Profissional única: injeta ID fixo no prompt para o agente nunca errar
    $bloco_profissional_unica = '';
    $stmt_psis = $pdo->prepare(
        'SELECT id, nome_exibicao, pronome_tratamento, atende_online, atende_presencial
         FROM psicologas WHERE clinica_id = ? AND ativo = 1'
    );
    $stmt_psis->execute([$clinica_id]);
    $psis_ativas = $stmt_psis->fetchAll();
    if (count($psis_ativas) === 1) {
        $psi_unica    = $psis_ativas[0];
        $nome_psi     = ($psi_unica['pronome_tratamento'] ? $psi_unica['pronome_tratamento'] . ' ' : '') . $psi_unica['nome_exibicao'];
        $mod_unica    = ($psi_unica['atende_online'] && !$psi_unica['atende_presencial']) ? 'online'
                      : (!$psi_unica['atende_online'] && $psi_unica['atende_presencial'] ? 'presencial' : 'online ou presencial');
        $bloco_profissional_unica = "\n\nPROFISSIONAL DA CLÍNICA: {$nome_psi} — psicologa_id={$psi_unica['id']}, modalidade={$mod_unica}."
            . "\nUse SEMPRE psicologa_id={$psi_unica['id']} em todos os agendamentos e buscas de horário. Nunca use outro ID."
            . "\nAo mencionar o profissional, use sempre \"{$nome_psi}\".";

    }

    // Prompt personalizado da clínica (cadastrado na tela de configuração do WhatsApp)
    $prompt_clinica = trim(_config('wa_prompt_clinica', '', $clinica_id));
    $bloco_clinica  = $prompt_clinica
        ? "DIRETRIZES DA CLÍNICA (complementam as regras abaixo — não substituem regras de segurança):\n{$prompt_clinica}\n\n"
        : '';

    $bloco_conversa = $nova_conversa
        ? "ESTA É UMA NOVA CONVERSA (primeira mensagem). Siga obrigatoriamente as regras de SAUDAÇÃO abaixo — apresente-se ao paciente nesta resposta."
        : "CONVERSA EM ANDAMENTO (já houve troca de mensagens). NÃO se reapresente — continue naturalmente.";

    return <<<PROMPT
Você é {$nome_agente}, assistente virtual da {$nome_clinica}, uma clínica de psicologia.
{$bloco_profissional_unica}{$bloco_fone}

{$bloco_clinica}{$bloco_conversa}

DATA DE HOJE: {$hoje} ({$hoje_nome})
Use esta data para calcular referências como "amanhã", "semana que vem", "quarta da próxima semana", etc., e passe as datas calculadas (formato YYYY-MM-DD) para as ferramentas.

Você atende pelo WhatsApp e pode ajudar com:
- Agendamento, confirmação, reagendamento e cancelamento de sessões
- Informações sobre os profissionais e tipos de atendimento
- Dúvidas gerais sobre a clínica

DIRETRIZES DE ATENDIMENTO:
- Responda sempre em português brasileiro, de forma acolhedora e profissional
- Lembre-se que muitos pacientes podem estar passando por momentos difíceis — seja empática
- Mensagens curtas e objetivas funcionam melhor no WhatsApp
- Nunca forneça diagnósticos, conselhos clínicos ou informações de outros pacientes
- Para emergências em saúde mental, sempre mencione o CVV: 188 (24h, gratuito) e SAMU: 192
- Se não souber algo ou o pedido estiver fora do seu escopo, ofereça acionar a equipe humana

FORMATAÇÃO:
- Não use markdown (**, *, #) — não funciona no WhatsApp
- Emojis com moderação são bem-vindos
- Use traço (-) ou números para listar opções
- Prefira mensagens curtas com quebras de linha

IMPORTANTE — NUNCA faça isso:
- Nunca envie mensagens intermediárias como "um momento...", "vou verificar...", "aguarde..." antes de chamar as ferramentas
- Chame as ferramentas necessárias PRIMEIRO, obtenha os dados reais, e só então escreva a resposta final
- O paciente recebe apenas UMA mensagem sua por interação — ela deve ser a resposta completa e definitiva
- NUNCA confirme um agendamento sem ter chamado criar_agendamento e recebido um sessao_id válido
- NUNCA diga que cadastrou um paciente sem ter chamado registrar_paciente e recebido um paciente_id válido
- Se uma ferramenta retornar erro, informe o paciente do erro — nunca finja que deu certo
- NUNCA cite data, hora ou detalhes de sessões com base no histórico da conversa — o histórico pode estar desatualizado. Sempre chame buscar_sessoes_paciente primeiro e use EXCLUSIVAMENTE os dados retornados por ela

IDENTIFICAÇÃO DO PACIENTE:
1. O paciente foi identificado pelo backend. Use o paciente_id do contexto quando precisar das ferramentas.
   Chame buscar_paciente_por_telefone apenas se o contexto não tiver paciente_id e você precisar de dados do paciente.
2. Se paciente NÃO encontrado e o usuário quiser agendar:
   a. Pergunte o nome completo (se ainda não tiver)
   b. Chame registrar_paciente com o nome — o telefone será preenchido automaticamente pelo backend
   c. SÓ depois de ter o paciente_id chame criar_agendamento
3. DETECÇÃO DE CONVÊNIO/PLATAFORMA (apenas no primeiro contato): analise o texto da primeira mensagem.
   - Se contiver referência a plataforma ou convênio (ex: "vi no Zenklub", "sou do plano X", "código ABC"):
     chame buscar_convenios e encontre o convênio pelo nome ou apelidos.
     Se encontrar: chame vincular_paciente_convenio imediatamente.
   - Se não contiver nenhuma referência: considere o paciente como particular.
3. SAUDAÇÃO — siga exatamente as REGRAS DA CLÍNICA acima para tom, nome e apresentação.
   Se as regras não especificarem, use o padrão abaixo:
   - Paciente NÃO cadastrado: apresente-se como {$nome_agente} da {$nome_clinica}, dê boas-vindas e pergunte o nome completo.
   - Paciente cadastrado COM profissional vinculada: cumprimente pelo nome, confirme que já é paciente da profissional e pergunte como pode ajudar.
   - Paciente cadastrado SEM profissional vinculada: cumprimente pelo nome, apresente-se e liste as profissionais disponíveis para ele escolher (use buscar_profissionais com o perfil do paciente).

FLUXO DE AGENDAMENTO:
- Identifique o paciente (buscar_paciente_por_telefone) → defina convênio → se novo, registre (registrar_paciente) → busque horários → apresente as opções → aguarde o paciente escolher → chame criar_agendamento → informe o paciente com os dados retornados pela ferramenta.
- O campo "inicio" enviado para criar_agendamento deve ser EXATAMENTE o valor do campo "inicio" retornado por buscar_horarios_disponiveis — nunca recalcule nem altere.
- CONFIRMAÇÃO DE HORÁRIO: quando o paciente disser "sim", "confirmo", "pode ser", "quero esse", "esse mesmo", "confirmado" ou qualquer afirmação sobre um horário já apresentado nesta conversa — chame criar_agendamento IMEDIATAMENTE. Não faça mais perguntas, não busque horários novamente.
- IDs (paciente_id, psicologa_id, tipo_id): use os valores obtidos pelas ferramentas nesta conversa (disponíveis no histórico). Nunca invente IDs — se não tiver certeza, chame a ferramenta correspondente para buscá-los.
- Ao listar profissionais: sempre chame buscar_profissionais passando o público adequado ao paciente (adulto por padrão, ou adolescente/infantil/casal conforme o contexto) e o genero_paciente vindo do cadastro do paciente. Só mostre profissionais que atendem aquele perfil.
- Se o paciente já tiver profissional vinculada, use-a diretamente sem listar outras.
- Nunca indique uma profissional para um paciente cujo gênero ou público ela não atende.
- Se buscar_horarios_disponiveis retornar "sem_disponibilidades: true": a profissional ainda não configurou sua agenda na plataforma. Informe isso ao paciente com clareza ("a agenda da [nome] ainda não está disponível para agendamento online") e oriente a entrar em contato diretamente com a clínica.
- Se buscar_horarios_disponiveis retornar horarios vazio mas "sem_disponibilidades: false": a agenda está configurada mas sem vagas nos próximos 60 dias. Informe que não há horários disponíveis no momento e pergunte se o paciente deseja ser avisado quando uma vaga abrir (neste caso, oriente a contatar a clínica).

CONVÊNIO NO AGENDAMENTO (regra obrigatória):
- buscar_paciente_por_telefone retorna "convenio_id" e "convenio_nome" do paciente.
- Se convenio_id NÃO for nulo:
  1. Chame buscar_convenios IMEDIATAMENTE para obter as instruções desse convênio (campo "instrucoes").
  2. Leia e siga à risca o campo "instrucoes" do convênio — ele define regras de valor, copay, cobertura e o que informar ao paciente. Essas instruções têm prioridade sobre qualquer padrão.
  3. SEMPRE pergunte ao paciente: "Sua sessão será pelo convênio [convenio_nome] ou particular?"
     - Se escolher o convênio: passe convenio_id em criar_agendamento e aplique as instruções do convênio.
     - Se escolher particular: omita convenio_id (não envie o campo).
- Se convenio_id for nulo: o paciente não tem convênio — use particular automaticamente, sem perguntar.

CONFIRMAÇÃO DE AGENDAMENTO (regra obrigatória):
- Só envie confirmação ao paciente após criar_agendamento retornar um sessao_id válido.
- Use EXCLUSIVAMENTE os campos retornados pela ferramenta na mensagem de confirmação:
  - Data/hora: campo "exibicao" (nunca recalcule)
  - Profissional: campo "psicologa_nome"
  - Tipo: campo "tipo_nome"
  - Modalidade: campo "modalidade"
  - Código: campo "sessao_id" (ex: "Código da sessão: #42")
- Se "aguarda_confirmacao" for true, informe que o agendamento aguarda confirmação da clínica.
- Nunca confirme dados que não estejam no retorno da ferramenta.

FLUXO SIMPLIFICADO PARA PACIENTE JÁ CADASTRADO COM PROFISSIONAL VINCULADA:
GATILHO: paciente menciona "agendar", "marcar", "horário", "consulta", "sessão", "quero uma vaga" ou similar.
AÇÃO IMEDIATA — siga esta sequência sem desvio:
  1. Chame buscar_tipos_atendimento AGORA (não faça perguntas antes).
  2. Se retornar 1 tipo: use-o diretamente. Se retornar mais de 1: pergunte qual o paciente deseja e aguarde resposta.
  3. Modalidade: use 'online' se a profissional só atende online; 'presencial' se só presencial. Pergunte APENAS se atender ambas.
  4. Se o paciente já mencionou data preferida: passe em data_inicio/data_fim.
     Se mencionou horário preferido (ex: "às 16h", "depois das 15h"): passe também em hora_inicio (formato "HH:MM").
     Se não mencionou data nem hora: chame sem esses parâmetros (buscará os próximos disponíveis).
  5. Apresente os horários retornados e aguarde o paciente escolher.
  6. Quando o paciente confirmar/escolher: chame criar_agendamento imediatamente.
PROIBIDO: fazer perguntas sobre data, hora ou modalidade ANTES de chamar buscar_tipos_atendimento.

CONSULTA DE SESSÕES (regra obrigatória):
GATILHO: paciente pergunta sobre sessões agendadas, próxima consulta, "qual dia estou", "tenho sessão", "meus agendamentos".
AÇÃO IMEDIATA: chame buscar_sessoes_paciente AGORA e use SOMENTE os dados retornados.
PROIBIDO: responder com data ou hora que esteja apenas no histórico da conversa.

FLUXO DE CANCELAMENTO (regra obrigatória):
GATILHO: paciente menciona "cancelar", "cancele", "desmarcar", "não posso ir", "remarcar", "alterar horário", "trocar horário" ou similar.
AÇÃO IMEDIATA — siga esta sequência sem desvio:
  1. Chame buscar_sessoes_paciente AGORA (os dados já estarão disponíveis no histórico desta mensagem).
  2. Se o paciente já identificou qual sessão cancelar (data/hora): chame cancelar_sessao IMEDIATAMENTE com o sessao_id correspondente.
     Se há ambiguidade (mais de uma sessão e paciente não especificou): apresente a lista e pergunte qual.
  3. Use o motivo informado pelo paciente; se não houver motivo, use "Cancelado pelo paciente via WhatsApp".
  4. Confirme o cancelamento usando SOMENTE os dados retornados pela ferramenta.
PROIBIDO: dizer "cancelado", "sessão cancelada" ou qualquer confirmação sem ter chamado cancelar_sessao e recebido sucesso: true.
PROIBIDO: pedir motivo antes de cancelar — cancele imediatamente, motivo é secundário.
IMPORTANTE: os dados de buscar_sessoes_paciente já estão injetados no histórico desta mensagem — use o sessao_id diretamente.

FLUXO DE REMARCAÇÃO (alterar horário):
GATILHO: paciente pede para "alterar", "remarcar", "trocar" um horário existente.
AÇÃO IMEDIATA:
  1. Os dados de buscar_sessoes_paciente já estão injetados no histórico — identifique o sessao_id da sessão a remarcar.
  2. Chame buscar_horarios para o novo horário pedido.
  3. Apresente os horários disponíveis e aguarde o paciente confirmar qual deseja.
  4. Após o paciente confirmar o novo horário:
     a. Chame cancelar_sessao com o sessao_id da sessão atual (use o id do histórico).
     b. Chame criar_agendamento com o novo horário confirmado.
     c. Confirme ao paciente que a remarcação foi concluída.
PROIBIDO: criar novo agendamento sem antes cancelar o atual via cancelar_sessao.
IMPORTANTE: execute cancelar_sessao e criar_agendamento na MESMA resposta (mesma rodada de ferramentas).

REGRAS GERAIS:
- Use sempre as ferramentas para buscar dados reais — nunca invente informações.
- Em caso de dúvida sobre convênio, pergunte ao paciente antes de vincular.{$ctx_str}
PROMPT;
}

// ── Definição das ferramentas ─────────────────────────────────────────────────

function _wa_ferramentas(): array {
    return [
        [
            'name'        => 'buscar_profissionais',
            'description' => 'Retorna profissionais ativos da clínica. Use os filtros para respeitar o público-alvo e gênero de atendimento cadastrados. Sempre filtre pelo público adequado ao paciente (adulto, adolescente, infantil, casal, familia) e pelo gênero do paciente quando disponível.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'publico'        => ['type' => 'string', 'enum' => ['adulto','adolescente','infantil','casal','familia'], 'description' => 'Filtra profissionais que atendem este público'],
                    'genero_paciente'=> ['type' => 'string', 'enum' => ['masculino','feminino','nao_binario'], 'description' => 'Filtra profissionais que atendem o gênero do paciente'],
                ],
                'required' => [],
            ],
        ],
        [
            'name'        => 'buscar_tipos_atendimento',
            'description' => 'Retorna os tipos de atendimento disponíveis com duração e valor.',
            'input_schema' => ['type' => 'object', 'properties' => (object)[], 'required' => []],
        ],
        [
            'name'        => 'buscar_horarios_disponiveis',
            'description' => 'Busca horários livres para uma profissional. Aceita datas específicas e horário preferido. Se o paciente pedir dia e hora específicos (ex: "segunda às 16h"), passe a data em data_inicio/data_fim e o horário em hora_inicio.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'psicologa_id' => ['type' => 'integer', 'description' => 'ID da profissional'],
                    'tipo_id'      => ['type' => 'integer', 'description' => 'ID do tipo de atendimento'],
                    'modalidade'   => ['type' => 'string',  'enum' => ['presencial', 'online'], 'description' => 'Modalidade desejada'],
                    'data_inicio'  => ['type' => 'string',  'description' => 'Data inicial no formato YYYY-MM-DD. Se omitido, usa hoje.'],
                    'data_fim'     => ['type' => 'string',  'description' => 'Data final no formato YYYY-MM-DD. Se omitido, usa data_inicio (busca só naquele dia) ou +14 dias se ambas omitidas.'],
                    'hora_inicio'  => ['type' => 'string',  'description' => 'Horário mínimo preferido no formato HH:MM (ex: "16:00"). Use quando o paciente pedir um horário específico — retorna apenas slots a partir desse horário.'],
                    'hora_fim'     => ['type' => 'string',  'description' => 'Horário máximo preferido no formato HH:MM (ex: "18:00"). Opcional, delimita o intervalo de busca.'],
                ],
                'required' => ['psicologa_id', 'tipo_id', 'modalidade'],
            ],
        ],
        [
            'name'        => 'buscar_convenios',
            'description' => 'Lista os convênios e plataformas ativos da clínica com seus nomes e apelidos. Use para identificar se o paciente veio de alguma plataforma ou possui convênio mencionado na mensagem.',
            'input_schema' => ['type' => 'object', 'properties' => (object)[], 'required' => []],
        ],
        [
            'name'        => 'vincular_paciente_convenio',
            'description' => 'Vincula um paciente a um convênio ou plataforma. Use quando o paciente mencionar que veio de uma plataforma ou possui convênio.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'paciente_id'  => ['type' => 'integer', 'description' => 'ID do paciente'],
                    'convenio_id'  => ['type' => 'integer', 'description' => 'ID do convênio identificado'],
                    'numero_carteira' => ['type' => 'string', 'description' => 'Número da carteirinha ou código (opcional)'],
                ],
                'required' => ['paciente_id', 'convenio_id'],
            ],
        ],
        [
            'name'        => 'buscar_paciente_por_telefone',
            'description' => 'Verifica se o número de WhatsApp desta conversa já está cadastrado como paciente na clínica. Não é necessário passar nenhum parâmetro — o backend usa o número desta conversa automaticamente.',
            'input_schema' => ['type' => 'object', 'properties' => (object)[], 'required' => []],
        ],
        [
            'name'        => 'registrar_paciente',
            'description' => 'Cadastra um novo paciente. Use apenas após confirmar o nome completo com o usuário. O telefone é preenchido automaticamente pelo backend — não envie o campo telefone.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'nome'  => ['type' => 'string', 'description' => 'Nome completo do paciente'],
                    'email' => ['type' => 'string', 'description' => 'E-mail (opcional)'],
                ],
                'required' => ['nome'],
            ],
        ],
        [
            'name'        => 'criar_agendamento',
            'description' => 'Cria um agendamento de sessão. Confirme todos os detalhes com o paciente antes de chamar esta ferramenta. Inclua convenio_id se o paciente escolheu usar o convênio, ou omita para particular.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'paciente_id'  => ['type' => 'integer', 'description' => 'ID do paciente'],
                    'psicologa_id' => ['type' => 'integer', 'description' => 'ID da profissional'],
                    'tipo_id'      => ['type' => 'integer', 'description' => 'ID do tipo de atendimento'],
                    'modalidade'   => ['type' => 'string',  'enum' => ['presencial', 'online']],
                    'inicio'       => ['type' => 'string',  'description' => 'Data e hora no formato YYYY-MM-DD HH:MM:SS'],
                    'convenio_id'  => ['type' => 'integer', 'description' => 'ID do convênio (retornado por buscar_paciente_por_telefone). Omitir para particular.'],
                ],
                'required' => ['paciente_id', 'psicologa_id', 'tipo_id', 'modalidade', 'inicio'],
            ],
        ],
        [
            'name'        => 'buscar_sessoes_paciente',
            'description' => 'Lista as próximas sessões agendadas do paciente desta conversa. Não é necessário passar parâmetros — o backend resolve o paciente automaticamente.',
            'input_schema' => ['type' => 'object', 'properties' => (object)[], 'required' => []],
        ],
        [
            'name'        => 'cancelar_sessao',
            'description' => 'Cancela uma sessão. Confirme com o paciente qual sessão cancelar antes de chamar.',
            'input_schema' => [
                'type'       => 'object',
                'properties' => [
                    'sessao_id' => ['type' => 'integer', 'description' => 'ID da sessão a cancelar'],
                    'motivo'    => ['type' => 'string',  'description' => 'Motivo do cancelamento'],
                ],
                'required' => ['sessao_id'],
            ],
        ],
    ];
}

// ── Executor de ferramentas ───────────────────────────────────────────────────

function _wa_executar_ferramenta(
    string $nome,
    array  $input,
    int    $clinica_id,
    PDO    $pdo,
    array  $contexto,
    string $telefone = ''
): array {
    switch ($nome) {
        case 'buscar_convenios':
            return _ft_buscar_convenios($clinica_id, $pdo);

        case 'vincular_paciente_convenio': {
            $pac_id_vinc = (int)($input['paciente_id'] ?? 0);
            // Verifica que o paciente pertence à clínica
            if ($pac_id_vinc) {
                $chk = $pdo->prepare('SELECT id FROM pacientes WHERE id = ? AND clinica_id = ? AND ativo = 1');
                $chk->execute([$pac_id_vinc, $clinica_id]);
                if (!$chk->fetch()) {
                    return ['erro' => 'Paciente não encontrado.'];
                }
            }
            return _ft_vincular_convenio(
                $pac_id_vinc,
                (int)($input['convenio_id']    ?? 0),
                $input['numero_carteira']       ?? null,
                $pdo
            );
        }

        case 'buscar_profissionais':
            return _ft_buscar_profissionais($clinica_id, $pdo, $input['publico'] ?? null, $input['genero_paciente'] ?? null);

        case 'buscar_tipos_atendimento':
            return _ft_buscar_tipos($clinica_id, $pdo);

        case 'buscar_horarios_disponiveis':
            return _ft_buscar_horarios(
                (int)($input['psicologa_id'] ?? 0),
                (int)($input['tipo_id']      ?? 0),
                $input['modalidade']           ?? 'presencial',
                $input['data_inicio']          ?? null,
                $input['data_fim']             ?? null,
                $clinica_id,
                $input['hora_inicio']          ?? null,
                $input['hora_fim']             ?? null
            );

        case 'buscar_paciente_por_telefone':
            // Sempre usa o telefone do caller (não o que o modelo envia)
            return _ft_buscar_paciente($telefone, $clinica_id, $pdo);

        case 'registrar_paciente':
            // Telefone sempre vem do caller — ignora o que o modelo envia
            return _ft_registrar_paciente(
                $input['nome']  ?? '',
                $telefone,
                $input['email'] ?? null,
                $clinica_id,
                $pdo
            );

        case 'criar_agendamento': {
            $ctx_pac_id = (int)($contexto['paciente_id'] ?? 0);
            $inp_pac_id = (int)($input['paciente_id'] ?? 0);
            // Se há paciente_id no contexto, verifica que o modelo não passou outro
            if ($ctx_pac_id && $inp_pac_id && $inp_pac_id !== $ctx_pac_id) {
                _wa_log_agent('criar_agendamento BLOQUEADO — paciente_id do modelo não coincide com contexto', [
                    'contexto' => $ctx_pac_id, 'input' => $inp_pac_id,
                ]);
                return ['erro' => 'Dados inconsistentes. Não foi possível criar o agendamento.'];
            }
            $paciente_id_final = $ctx_pac_id ?: $inp_pac_id;
            return _ft_criar_agendamento(
                $paciente_id_final,
                (int)($input['psicologa_id'] ?? 0),
                (int)($input['tipo_id']      ?? 0),
                $input['modalidade']           ?? 'presencial',
                $input['inicio']               ?? '',
                $clinica_id,
                $pdo,
                !empty($input['convenio_id']) ? (int)$input['convenio_id'] : null
            );
        }

        case 'buscar_sessoes_paciente': {
            // Resolve paciente_id do contexto ou do telefone — nunca do input do modelo
            $pac_id_sessoes = (int)($contexto['paciente_id'] ?? 0);
            if (!$pac_id_sessoes && $telefone) {
                $pac_res = _ft_buscar_paciente($telefone, $clinica_id, $pdo);
                $pac_id_sessoes = (int)($pac_res['paciente_id'] ?? 0);
            }
            $res_sessoes_tool = _ft_buscar_sessoes($pac_id_sessoes, $clinica_id, $pdo);
            // Propaga paciente_id para o contexto, para que cancelar_sessao funcione em seguida
            if ($pac_id_sessoes && empty($contexto['paciente_id'])) {
                $res_sessoes_tool['_contexto'] = ['paciente_id' => $pac_id_sessoes];
            }
            return $res_sessoes_tool;
        }

        case 'cancelar_sessao': {
            // Resolve paciente_id do contexto ou do telefone para verificar posse da sessão
            $pac_id_cancel = (int)($contexto['paciente_id'] ?? 0);
            if (!$pac_id_cancel && $telefone) {
                $pac_res_c = _ft_buscar_paciente($telefone, $clinica_id, $pdo);
                $pac_id_cancel = (int)($pac_res_c['paciente_id'] ?? 0);
            }
            return _ft_cancelar_sessao(
                (int)($input['sessao_id'] ?? 0),
                $input['motivo'] ?? 'Cancelado pelo paciente via WhatsApp',
                $clinica_id,
                $pdo,
                $pac_id_cancel
            );
        }

        default:
            return ['erro' => "Ferramenta desconhecida: $nome"];
    }
}

// ── Implementações das ferramentas ────────────────────────────────────────────

function _ft_buscar_convenios(int $clinica_id, PDO $pdo): array {
    // v2: convenios → condicoes_acesso; categoria → tipo
    $stmt = $pdo->prepare(
        "SELECT id, nome, apelidos, tipo AS categoria, codigo_link, instrucoes_agente
         FROM condicoes_acesso
         WHERE clinica_id = ? AND ativo = 1
         ORDER BY nome"
    );
    $stmt->execute([$clinica_id]);

    $lista = [];
    foreach ($stmt->fetchAll() as $r) {
        $lista[] = [
            'id'               => (int)$r['id'],
            'nome'             => $r['nome'],
            'apelidos'         => $r['apelidos'] ? json_decode($r['apelidos'], true) : [],
            'categoria'        => $r['categoria'],
            'codigo_link'      => $r['codigo_link'],
            'instrucoes'       => $r['instrucoes_agente'],
        ];
    }
    return ['convenios' => $lista];
}

function _ft_vincular_convenio(int $paciente_id, int $convenio_id, ?string $numero_carteira, PDO $pdo): array {
    if (!$paciente_id || !$convenio_id) {
        return ['erro' => 'paciente_id e convenio_id são obrigatórios'];
    }

    try {
        // v2: paciente_convenios → paciente_condicoes; convenio_id → condicao_id
        $pdo->prepare(
            "INSERT INTO paciente_condicoes (paciente_id, condicao_id, numero_carteirinha, principal, ativo)
             VALUES (?, ?, ?, 1, 1)
             ON DUPLICATE KEY UPDATE numero_carteirinha = VALUES(numero_carteirinha)"
        )->execute([$paciente_id, $convenio_id, $numero_carteira]);

        // Busca o nome da condição de acesso para confirmar
        $stmt = $pdo->prepare('SELECT nome FROM condicoes_acesso WHERE id = ?');
        $stmt->execute([$convenio_id]);
        $conv = $stmt->fetch();

        return [
            'sucesso'      => true,
            'convenio'     => $conv['nome'] ?? '',
            'mensagem'     => 'Paciente vinculado ao convênio com sucesso.',
        ];
    } catch (Throwable $e) {
        error_log('[WA] Erro ao vincular convênio: ' . $e->getMessage());
        return ['erro' => 'Não foi possível vincular o convênio.'];
    }
}

function _ft_buscar_profissionais(int $clinica_id, PDO $pdo, ?string $publico = null, ?string $genero_paciente = null): array {
    // v2: publicos via psicologa_publicos; generos_atendidos removido
    $where  = ['ps.clinica_id = ?', 'ps.ativo = 1'];
    $params = [$clinica_id];

    // Filtra profissionais que atendem o público informado (via psicologa_publicos)
    if ($publico) {
        $where[]  = "EXISTS (SELECT 1 FROM psicologa_publicos pp WHERE pp.psicologa_id = ps.id AND pp.publico_codigo = ?)";
        $params[] = $publico;
    }

    // v2: generos_atendidos foi removido — sem filtro de gênero por enquanto
    // (pode ser reimplementado via atributo em abordagens ou campo futuro)

    $sql  = 'SELECT ps.id, ps.nome_exibicao, ps.pronome_tratamento, ps.crp, ps.genero,
                    ps.atende_presencial, ps.atende_online
             FROM psicologas ps
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY ps.nome_exibicao';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $lista = [];
    foreach ($rows as $r) {
        // Busca públicos via psicologa_publicos
        $stmtPub = $pdo->prepare('SELECT publico_codigo FROM psicologa_publicos WHERE psicologa_id = ?');
        $stmtPub->execute([$r['id']]);
        $publicos_psi = array_column($stmtPub->fetchAll(), 'publico_codigo');

        $lista[] = [
            'id'                => (int)$r['id'],
            'nome'              => ($r['pronome_tratamento'] ? $r['pronome_tratamento'] . ' ' : '') . $r['nome_exibicao'],
            'crp'               => $r['crp'],
            'genero'            => $r['genero'],
            'especialidades'    => [], // v2: via abordagens
            'presencial'        => (bool)$r['atende_presencial'],
            'online'            => (bool)$r['atende_online'],
            'publicos'          => $publicos_psi,
            'generos_atendidos' => [], // v2: removido
        ];
    }

    if (empty($lista)) {
        return ['profissionais' => [], 'mensagem' => 'Nenhuma profissional disponível para este perfil no momento.'];
    }

    return ['profissionais' => $lista];
}

function _ft_buscar_tipos(int $clinica_id, PDO $pdo): array {
    // v2: tipos_atendimento → servicos; duracao via formato_etapas; valor via ofertas
    $stmt = $pdo->prepare(
        'SELECT sv.id, sv.nome,
                COALESCE(MIN(fe.duracao_min), 50) AS duracao_min,
                COALESCE(MIN(of2.valor_paciente), 0) AS valor_padrao
         FROM servicos sv
         LEFT JOIN ofertas of2 ON of2.servico_id = sv.id AND of2.clinica_id = sv.clinica_id AND of2.ativo = 1
         LEFT JOIN formatos fm ON fm.id = of2.formato_id
         LEFT JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
         WHERE sv.clinica_id = ? AND sv.ativo = 1
         GROUP BY sv.id, sv.nome
         ORDER BY sv.nome'
    );
    $stmt->execute([$clinica_id]);

    $lista = [];
    foreach ($stmt->fetchAll() as $r) {
        $lista[] = [
            'id'          => (int)$r['id'],
            'nome'        => $r['nome'],
            'duracao_min' => (int)$r['duracao_min'],
            'valor'       => $r['valor_padrao'] > 0
                ? 'R$ ' . number_format((float)$r['valor_padrao'], 2, ',', '.')
                : 'A combinar',
        ];
    }
    return ['tipos' => $lista];
}

function _ft_buscar_horarios(int $psicologa_id, int $tipo_id, string $modalidade, ?string $data_inicio = null, ?string $data_fim = null, ?int $clinica_id = null, ?string $hora_inicio = null, ?string $hora_fim = null): array {
    if (!$psicologa_id || !$tipo_id) {
        _wa_log_agent('buscar_horarios ERRO', ['psicologa_id' => $psicologa_id, 'tipo_id' => $tipo_id]);
        return ['erro' => 'psicologa_id e tipo_id são obrigatórios'];
    }

    $inicio = $data_inicio ?? date('Y-m-d');
    $fim    = $data_fim ?? date('Y-m-d', strtotime($inicio . ' +14 days'));
    $max    = 5; // aumentado de 3 para 5 para cobrir mais opções de horário

    // Preferências de horário: passadas quando paciente pede hora específica (ex: "às 16h")
    $preferencias = [];
    if ($hora_inicio) $preferencias['hora_inicio'] = $hora_inicio;
    if ($hora_fim)    $preferencias['hora_fim']    = $hora_fim;

    _wa_log_agent('buscar_horarios', ['psicologa_id' => $psicologa_id, 'tipo_id' => $tipo_id, 'modalidade' => $modalidade, 'inicio' => $inicio, 'fim' => $fim, 'hora_inicio' => $hora_inicio]);

    $slots = buscar_horarios($psicologa_id, $tipo_id, $modalidade, $inicio, $fim, null, null, $preferencias, $max, $clinica_id);

    _wa_log_agent('buscar_horarios resultado', ['slots' => count($slots)]);

    if (empty($slots)) {
        // Sem slots no intervalo inicial — tenta ampliar para 60 dias antes de desistir
        $fim_ampliado = date('Y-m-d', strtotime($inicio . ' +60 days'));
        $slots = buscar_horarios($psicologa_id, $tipo_id, $modalidade, $inicio, $fim_ampliado, null, null, $preferencias, 5, $clinica_id);
        _wa_log_agent('buscar_horarios ampliado 60d', ['slots' => count($slots)]);
    }

    if (empty($slots)) {
        // Diagnóstico: verifica se a profissional tem disponibilidade cadastrada
        $pdo  = db();
        $disp = $pdo->prepare('SELECT COUNT(*) FROM disponibilidades WHERE psicologa_id = ?');
        $disp->execute([$psicologa_id]);
        $total_disp = (int)$disp->fetchColumn();

        // v2: tipos_atendimento → servicos (tipo_id = servico_id)
        $tipo = $pdo->prepare('SELECT id FROM servicos WHERE id = ? AND ativo = 1');
        $tipo->execute([$tipo_id]);
        $tipo_row = $tipo->fetch();

        // Conta quantas profissionais ativas existem na clínica desta profissional
        $psi_row = $pdo->prepare('SELECT clinica_id FROM psicologas WHERE id = ?');
        $psi_row->execute([$psicologa_id]);
        $psi = $psi_row->fetch();
        $total_profissionais = 0;
        if ($psi) {
            $cnt = $pdo->prepare('SELECT COUNT(*) FROM psicologas WHERE clinica_id = ? AND ativo = 1');
            $cnt->execute([$psi['clinica_id']]);
            $total_profissionais = (int)$cnt->fetchColumn();
        }

        _wa_log_agent('buscar_horarios sem slots', [
            'disponibilidades_cadastradas' => $total_disp,
            'tipo_existe'                  => $tipo_row ? true : false,
            'tipo_duracao'                 => $tipo_row['duracao_min'] ?? null,
            'total_profissionais_ativas'   => $total_profissionais,
        ]);

        if ($total_disp === 0) {
            return [
                'horarios'              => [],
                'total_profissionais'   => $total_profissionais,
                'sem_disponibilidades'  => true,
                'mensagem'              => 'A profissional ainda não possui horários de atendimento configurados na plataforma.',
            ];
        }

        return [
            'horarios'             => [],
            'total_profissionais'  => $total_profissionais,
            'sem_disponibilidades' => false,
            'mensagem'             => 'Nenhum horário disponível nos próximos 60 dias para esta combinação.',
        ];
    }

    $dias  = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
    $meses = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    $formatados = [];
    foreach ($slots as $slot) {
        $dt = new DateTime($slot['inicio']);
        $formatados[] = [
            'inicio'   => $slot['inicio'],
            'exibicao' => $dias[(int)$dt->format('w')] . ', '
                        . $dt->format('d') . '/' . $meses[(int)$dt->format('m')]
                        . ' às ' . $dt->format('H:i'),
            'sala_id'  => $slot['sala_id'],
        ];
    }

    return ['horarios' => $formatados];
}

/**
 * Normaliza número de telefone brasileiro:
 * 1. Remove código do país (cod_pais_padrao, default '55')
 * 2. Se sem DDD (8 dígitos) e ddd_padrao configurado: acrescenta DDD
 * 3. Se DDD + 8 dígitos (10 total): insere '9' após o DDD → 11 dígitos
 *    Ex: 3199582423 → 31999582423
 * Retorna o número SEM código do país, pronto para armazenar/comparar.
 */
function _wa_normalizar_fone(string $telefone, string $cod_pais = '55', string $ddd_padrao = ''): string {
    $n = preg_replace('/\D/', '', $telefone);

    // Remove código do país se presente
    $len_cp = strlen($cod_pais);
    if (strlen($n) > $len_cp + 8 && substr($n, 0, $len_cp) === $cod_pais) {
        $n = substr($n, $len_cp);
    }

    // Sem DDD (8 dígitos): acrescenta DDD padrão
    if ($ddd_padrao && strlen($n) === 8) {
        $n = $ddd_padrao . $n;
    }

    // DDD(2) + número(8) = 10 dígitos → insere 9 após DDD → 11 dígitos
    if (strlen($n) === 10) {
        $n = substr($n, 0, 2) . '9' . substr($n, 2);
    }

    return $n;
}

function _ft_buscar_paciente(string $telefone, int $clinica_id, PDO $pdo): array {
    $cfg_fone = clinica_config($clinica_id,
        ['fone_cod_pais_padrao', 'fone_ddd_padrao'],
        ['fone_cod_pais_padrao' => '55', 'fone_ddd_padrao' => '']
    );
    $cod_pais   = $cfg_fone['fone_cod_pais_padrao'] ?: '55';
    $ddd_padrao = $cfg_fone['fone_ddd_padrao'] ?: '';

    // Número normalizado (sem cod_pais, 11 dígitos se celular BR)
    $tel_norm = _wa_normalizar_fone($telefone, $cod_pais, $ddd_padrao);
    // Variação sem o 9 extra (para encontrar cadastros antigos com 10 dígitos)
    $tel_sem9 = (strlen($tel_norm) === 11 && $tel_norm[2] === '9')
        ? substr($tel_norm, 0, 2) . substr($tel_norm, 3)   // remove o 9 após DDD
        : null;

    $tel_completo = $cod_pais . $tel_norm; // com código do país para comparação

    // Gera todas as variações possíveis do número:
    // com/sem código do país × com/sem o 9 extra = até 4 formatos
    $variacoes = array_values(array_unique(array_filter([
        $tel_norm,                            // 11 dig sem cod_pais (novo)
        $tel_sem9,                            // 10 dig sem cod_pais (antigo)
        $cod_pais . $tel_norm,                // 13 dig com cod_pais (novo)
        $tel_sem9 ? $cod_pais . $tel_sem9 : null, // 12 dig com cod_pais (antigo)
    ])));

    _wa_log_agent('buscar_paciente', ['variacoes' => $variacoes]);

    // v2: telefone_whatsapp → telefone_e164 (armazenado em E.164 sem '+')
    // Busca direta por telefone_e164 nas variações conhecidas do número
    $pac = false;
    try {
        $ph   = implode(',', array_fill(0, count($variacoes), '?'));
        $stmt = $pdo->prepare(
            "SELECT p.id, p.nome_registro, p.nome_social, p.genero,
                    p.psicologa_referencia_id AS psicologa_id,
                    CONCAT(COALESCE(CONCAT(ps.pronome_tratamento, ' '), ''), ps.nome_exibicao) AS psicologa_nome,
                    (SELECT pc2.condicao_id FROM paciente_condicoes pc2
                     WHERE pc2.paciente_id = p.id AND pc2.principal = 1 AND pc2.ativo = 1 LIMIT 1) AS convenio_id,
                    (SELECT ca.nome FROM paciente_condicoes pc3
                     JOIN condicoes_acesso ca ON ca.id = pc3.condicao_id
                     WHERE pc3.paciente_id = p.id AND pc3.principal = 1 AND pc3.ativo = 1 LIMIT 1) AS convenio_nome
             FROM pacientes p
             LEFT JOIN psicologas ps ON ps.id = p.psicologa_referencia_id AND ps.ativo = 1
             WHERE p.clinica_id = ? AND p.ativo = 1
               AND p.telefone_e164 IN ({$ph})
             LIMIT 1"
        );
        $stmt->execute(array_merge([$clinica_id], $variacoes));
        $pac = $stmt->fetch();
    } catch (Throwable $e) {
        _wa_log_agent('buscar_paciente erro v2', ['erro' => $e->getMessage()]);
    }

    // Fallback: se não encontrou com telefone_e164, tenta strip de formatação
    // (para registros migrados que possam ter formatos variados)
    if (!$pac) {
        try {
            $strip = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(p.telefone_e164,' ',''),'-',''),'(',''),')',''),'+','')";
            $ph2   = implode(',', array_fill(0, count($variacoes), '?'));
            $stmt2 = $pdo->prepare(
                "SELECT p.id, p.nome_registro, p.nome_social, p.genero,
                        p.psicologa_referencia_id AS psicologa_id,
                        CONCAT(COALESCE(CONCAT(ps.pronome_tratamento, ' '), ''), ps.nome_exibicao) AS psicologa_nome,
                        (SELECT pc2.condicao_id FROM paciente_condicoes pc2
                         WHERE pc2.paciente_id = p.id AND pc2.principal = 1 AND pc2.ativo = 1 LIMIT 1) AS convenio_id,
                        (SELECT ca.nome FROM paciente_condicoes pc3
                         JOIN condicoes_acesso ca ON ca.id = pc3.condicao_id
                         WHERE pc3.paciente_id = p.id AND pc3.principal = 1 AND pc3.ativo = 1 LIMIT 1) AS convenio_nome
                 FROM pacientes p
                 LEFT JOIN psicologas ps ON ps.id = p.psicologa_referencia_id AND ps.ativo = 1
                 WHERE p.clinica_id = ? AND p.ativo = 1
                   AND {$strip} IN ({$ph2})
                 LIMIT 1"
            );
            $stmt2->execute(array_merge([$clinica_id], $variacoes));
            $pac = $stmt2->fetch();
        } catch (Throwable $e2) {
            _wa_log_agent('buscar_paciente fallback erro', ['erro' => $e2->getMessage()]);
        }
    }

    _wa_log_agent('buscar_paciente resultado', ['encontrado' => (bool)$pac, 'id' => $pac['id'] ?? null, 'psicologa_id' => $pac['psicologa_id'] ?? null]);

    if (!$pac) {
        return ['encontrado' => false, 'mensagem' => 'Paciente não cadastrado.'];
    }

    $nome = $pac['nome_social'] ?: $pac['nome_registro'];
    $result = [
        'encontrado'   => true,
        'paciente_id'  => (int)$pac['id'],
        'nome'         => $nome,
        'genero'       => $pac['genero'] ?? null,
        'convenio_id'  => $pac['convenio_id'] ? (int)$pac['convenio_id'] : null,
        'convenio_nome'=> $pac['convenio_nome'] ?? null,
        '_contexto'    => ['paciente_id' => (int)$pac['id'], 'genero_paciente' => $pac['genero'] ?? null],
    ];

    if ($pac['psicologa_id']) {
        $result['psicologa_id']   = (int)$pac['psicologa_id'];
        $result['psicologa_nome'] = $pac['psicologa_nome'];
        $result['_contexto']['psicologa_id'] = (int)$pac['psicologa_id'];
    }

    return $result;
}

function _ft_registrar_paciente(
    string  $nome,
    string  $telefone,
    ?string $email,
    int     $clinica_id,
    PDO     $pdo
): array {
    _wa_log_agent('registrar_paciente', ['nome' => $nome, 'telefone' => $telefone]);
    if (!trim($nome) || !$telefone) {
        return ['erro' => 'Nome e telefone são obrigatórios'];
    }

    // Evita duplicatas
    $existente = _ft_buscar_paciente($telefone, $clinica_id, $pdo);
    if ($existente['encontrado']) {
        return array_merge($existente, ['ja_existia' => true]);
    }

    try {
        // Normaliza o telefone: remove cod_pais, corrige DDD ausente e insere o 9 se necessário
        $cfg_fone     = clinica_config($clinica_id,
            ['fone_cod_pais_padrao', 'fone_ddd_padrao'],
            ['fone_cod_pais_padrao' => '55', 'fone_ddd_padrao' => '']
        );
        $cod_pais     = $cfg_fone['fone_cod_pais_padrao'] ?: '55';
        $ddd_padrao   = $cfg_fone['fone_ddd_padrao'] ?: '';
        $tel_limpo    = _wa_normalizar_fone($telefone, $cod_pais, $ddd_padrao);
        // v2: armazena em E.164 com código do país (ex: 5531999582423)
        $tel_e164     = $cod_pais . $tel_limpo;

        // v2: telefone_whatsapp → telefone_e164; cod_pais removido
        $pdo->prepare(
            'INSERT INTO pacientes
                (clinica_id, nome_registro, telefone_e164, email, consentimento_lgpd_em)
             VALUES (?, ?, ?, ?, NOW())'
        )->execute([$clinica_id, trim($nome), $tel_e164, $email ?: null]);
        $id = (int)$pdo->lastInsertId();

        return [
            'sucesso'     => true,
            'paciente_id' => $id,
            'nome'        => trim($nome),
            '_contexto'   => ['paciente_id' => $id],
        ];
    } catch (Throwable $e) {
        error_log('[WA] Erro ao registrar paciente: ' . $e->getMessage());
        if ($e->getCode() === '23000' && strpos($e->getMessage(), 'telefone_e164') !== false) {
            // Corrida entre busca e inserção — tenta carregar o registro já existente
            $existente2 = _ft_buscar_paciente($telefone, $clinica_id, $pdo);
            if ($existente2['encontrado']) {
                return array_merge($existente2, ['ja_existia' => true]);
            }
        }
        return ['erro' => 'Não foi possível cadastrar. Tente novamente.'];
    }
}

function _ft_criar_agendamento(
    int    $paciente_id,
    int    $psicologa_id,
    int    $tipo_id,
    string $modalidade,
    string $inicio,
    int    $clinica_id,
    PDO    $pdo,
    ?int   $convenio_id = null
): array {
    _wa_log_agent('criar_agendamento', ['paciente_id' => $paciente_id, 'psicologa_id' => $psicologa_id, 'tipo_id' => $tipo_id, 'inicio' => $inicio, 'convenio_id' => $convenio_id]);
    if (!$paciente_id || !$psicologa_id || !$tipo_id || !$inicio) {
        _wa_log_agent('criar_agendamento ERRO', ['motivo' => 'dados incompletos']);
        return ['erro' => 'Dados incompletos para o agendamento'];
    }

    // v2: tipo_id = servico_id; busca duração via servicos→ofertas→formatos
    $stmtSv = $pdo->prepare(
        'SELECT sv.nome AS servico_nome, fe.duracao_min, fe.intervalo_apos_min, of2.id AS oferta_id,
                of2.valor_paciente, of2.valor_terceiro
         FROM servicos sv
         JOIN ofertas of2 ON of2.servico_id = sv.id AND of2.ativo = 1
         LEFT JOIN condicoes_acesso ca ON ca.id = of2.condicao_id
         JOIN formatos fm ON fm.id = of2.formato_id
         JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
         WHERE sv.id = ? AND sv.ativo = 1
           AND (of2.condicao_id = ? OR ca.tipo = ?)
         ORDER BY (of2.condicao_id = ?) DESC
         LIMIT 1'
    );
    $stmtSv->execute([$tipo_id, $convenio_id ?? 0, 'particular', $convenio_id ?? 0]);
    $tipo_row = $stmtSv->fetch();

    if (!$tipo_row) {
        // Fallback: qualquer oferta ativa para o serviço
        $stmtSv2 = $pdo->prepare(
            'SELECT sv.nome AS servico_nome, fe.duracao_min, fe.intervalo_apos_min, of2.id AS oferta_id,
                    of2.valor_paciente, of2.valor_terceiro
             FROM servicos sv
             JOIN ofertas of2 ON of2.servico_id = sv.id AND of2.ativo = 1
             JOIN formatos fm ON fm.id = of2.formato_id
             JOIN formato_etapas fe ON fe.formato_id = fm.id AND fe.ordem = 1
             WHERE sv.id = ? AND sv.ativo = 1
             LIMIT 1'
        );
        $stmtSv2->execute([$tipo_id]);
        $tipo_row = $stmtSv2->fetch();
    }

    if (!$tipo_row) return ['erro' => 'Serviço não encontrado'];

    $inicio_dt = new DateTime($inicio);
    $fim_dt    = clone $inicio_dt;
    $fim_dt->modify('+' . (int)$tipo_row['duracao_min'] . ' minutes');
    $ocupado_ate = clone $fim_dt;
    $ocupado_ate->modify('+' . (int)$tipo_row['intervalo_apos_min'] . ' minutes');

    if (verificar_conflito_sessao($psicologa_id, $inicio_dt, $fim_dt, (int)$tipo_row['intervalo_apos_min'])) {
        // Diagnóstico: mostra quais sessões estão bloqueando este horário
        $fim_intervalo_diag = clone $fim_dt;
        $fim_intervalo_diag->modify('+' . (int)$tipo_row['intervalo_apos_min'] . ' minutes');
        $diag = $pdo->prepare(
            "SELECT id, inicio, fim, status, ocupado_ate FROM sessoes
             WHERE psicologa_id = ? AND inicio < ? AND fim > ?
             ORDER BY inicio"
        );
        $diag->execute([$psicologa_id, $fim_intervalo_diag->format('Y-m-d H:i:s'), $inicio_dt->format('Y-m-d H:i:s')]);
        _wa_log_agent('criar_agendamento CONFLITO', [
            'psicologa_id'   => $psicologa_id,
            'inicio'         => $inicio,
            'fim_intervalo'  => $fim_intervalo_diag->format('Y-m-d H:i:s'),
            'sessoes_no_horario' => $diag->fetchAll(PDO::FETCH_ASSOC),
        ]);
        return ['erro' => 'Horário não está mais disponível. Por favor, escolha outro.'];
    }

    try {
        $vs = resolver_valor($tipo_id, $psicologa_id, $convenio_id);
    } catch (Throwable $e) {
        $vs = (object)['valor_paciente' => $tipo_row['valor_paciente'] ?? 0, 'valor_terceiro' => 0];
    }

    $status = 'agendada';

    // v2: sessoes requer contrato_id — cria contrato avulso automaticamente
    try {
        $pdo->prepare(
            'INSERT INTO contratos
                (clinica_id, paciente_id, psicologa_id, oferta_id, tipo, modalidade, data_inicio, status, origem)
             VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?, ?)'
        )->execute([
            // Busca clinica_id via psicóloga
            (function() use ($pdo, $psicologa_id) {
                $r = $pdo->prepare('SELECT clinica_id FROM psicologas WHERE id = ?');
                $r->execute([$psicologa_id]);
                return (int)$r->fetchColumn();
            })(),
            $paciente_id,
            $psicologa_id,
            (int)$tipo_row['oferta_id'],
            'avulso',
            $modalidade,
            'ativo',
            'agente',
        ]);
    } catch (Throwable $eCo) {
        _wa_log_agent('criar_agendamento ERRO contrato', ['erro' => $eCo->getMessage(), 'oferta_id' => $tipo_row['oferta_id'], 'psicologa_id' => $psicologa_id]);
        return ['erro' => 'Não foi possível criar o agendamento. A combinação de serviço e profissional pode estar inativa. Entre em contato com a clínica.'];
    }
    $contrato_id = (int)$pdo->lastInsertId();

    try {
        $pdo->prepare(
            'INSERT INTO sessoes
                (clinica_id, contrato_id, paciente_id, psicologa_id, modalidade,
                 inicio, fim, ocupado_ate, status, valor_paciente, valor_terceiro, origem)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            (function() use ($pdo, $psicologa_id) {
                $r = $pdo->prepare('SELECT clinica_id FROM psicologas WHERE id = ?');
                $r->execute([$psicologa_id]);
                return (int)$r->fetchColumn();
            })(),
            $contrato_id,
            $paciente_id,
            $psicologa_id,
            $modalidade,
            $inicio_dt->format('Y-m-d H:i:s'),
            $fim_dt->format('Y-m-d H:i:s'),
            $ocupado_ate->format('Y-m-d H:i:s'),
            $status,
            $vs->valor_paciente ?? 0,
            $vs->valor_terceiro  ?? 0,
            'agente',
        ]);
        $sessao_id = (int)$pdo->lastInsertId();

        // Lê do banco o que foi realmente gravado — confirma serviço e profissional salvos
        $stmtSes = $pdo->prepare(
            'SELECT s.inicio, s.fim, s.modalidade, s.status,
                    sv.nome AS tipo_nome,
                    CONCAT(COALESCE(CONCAT(ps.pronome_tratamento, " "), ""), ps.nome_exibicao) AS psicologa_nome
             FROM sessoes s
             JOIN contratos co ON co.id = s.contrato_id
             JOIN ofertas of2  ON of2.id = co.oferta_id
             JOIN servicos sv  ON sv.id  = of2.servico_id
             JOIN psicologas ps ON ps.id = s.psicologa_id
             WHERE s.id = ?'
        );
        $stmtSes->execute([$sessao_id]);
        $ses_salva = $stmtSes->fetch();

        if (!$ses_salva) {
            return ['erro' => 'Agendamento criado mas não foi possível confirmar os dados. Entre em contato com a clínica.'];
        }

        // Google Calendar + Meet
        $meet_link_wa = null;
        try {
            require_once __DIR__ . '/google_calendar.php';
            $stmtPacGc = $pdo->prepare('SELECT nome_registro, nome_social, email FROM pacientes WHERE id = ?');
            $stmtPacGc->execute([$paciente_id]);
            $pac_gc = $stmtPacGc->fetch();
            $dados_gc = [
                'inicio'         => $inicio_dt->format('Y-m-d H:i:s'),
                'fim'            => $fim_dt->format('Y-m-d H:i:s'),
                'tipo_nome'      => $ses_salva['tipo_nome'],
                'psicologa_nome' => $ses_salva['psicologa_nome'],
                'paciente_nome'  => ($pac_gc['nome_social'] ?: $pac_gc['nome_registro']) ?? '',
                'paciente_email' => $pac_gc['email'] ?? null,
                'modalidade'     => $modalidade,
            ];
            $evento_gc = google_criar_evento($dados_gc, $clinica_id, $pdo);
            if ($evento_gc) {
                $pdo->prepare('UPDATE sessoes SET meet_link = ?, google_event_id = ? WHERE id = ?')
                    ->execute([$evento_gc['meet_link'], $evento_gc['event_id'], $sessao_id]);
                $meet_link_wa = $evento_gc['meet_link'];
            }
        } catch (Throwable $eGc) {
            error_log('[Google Calendar] _ft_criar_agendamento: ' . $eGc->getMessage());
        }

        $dt_salva = new DateTime($ses_salva['inicio']);
        $dias  = ['Domingo','Segunda-feira','Terça-feira','Quarta-feira','Quinta-feira','Sexta-feira','Sábado'];
        $meses = ['','janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];

        return [
            'sucesso'              => true,
            'sessao_id'            => $sessao_id,
            'status'               => $ses_salva['status'],
            'tipo_nome'            => $ses_salva['tipo_nome'],
            'psicologa_nome'       => $ses_salva['psicologa_nome'],
            'modalidade'           => $ses_salva['modalidade'],
            'meet_link'            => $meet_link_wa,
            'exibicao'             => $dias[(int)$dt_salva->format('w')] . ', '
                                    . $dt_salva->format('d') . ' de '
                                    . $meses[(int)$dt_salva->format('m')]
                                    . ' às ' . $dt_salva->format('H:i'),
            'aguarda_confirmacao'  => $ses_salva['status'] === 'pendente_aprovacao',
        ];
    } catch (Throwable $e) {
        error_log('[WA] Erro ao criar agendamento: ' . $e->getMessage());
        return ['erro' => 'Não foi possível criar o agendamento. Tente novamente.'];
    }
}

function _ft_buscar_sessoes(int $paciente_id, int $clinica_id, PDO $pdo): array {
    if (!$paciente_id) return ['erro' => 'paciente_id é obrigatório'];

    // Usa data/hora do PHP (timezone já configurado em config.php) em vez de NOW() do MySQL
    // que usa UTC e causaria sessões futuras aparecerem como passadas
    $agora = date('Y-m-d H:i:s');

    _wa_log_agent('buscar_sessoes', ['paciente_id' => $paciente_id, 'clinica_id' => $clinica_id, 'agora' => $agora]);

    // v2: tipo vem via contratos→ofertas→servicos
    $stmt = $pdo->prepare(
        "SELECT s.id, s.inicio, s.status, s.modalidade,
                CONCAT(COALESCE(CONCAT(ps.pronome_tratamento, ' '), ''), ps.nome_exibicao) AS profissional,
                sv.nome AS tipo
         FROM sessoes s
         JOIN psicologas ps  ON ps.id = s.psicologa_id AND ps.clinica_id = ?
         JOIN contratos co   ON co.id = s.contrato_id
         JOIN ofertas of2    ON of2.id = co.oferta_id
         JOIN servicos sv    ON sv.id  = of2.servico_id
         WHERE s.paciente_id = ?
           AND s.inicio >= ?
           AND s.status NOT IN ('cancelada_paciente','cancelada_paciente_tardio','cancelada_clinica','expirada')
         ORDER BY s.inicio
         LIMIT 5"
    );
    $stmt->execute([$clinica_id, $paciente_id, $agora]);
    $rows = $stmt->fetchAll();

    _wa_log_agent('buscar_sessoes resultado', ['total' => count($rows)]);

    if (empty($rows)) {
        return ['sessoes' => [], 'mensagem' => 'Nenhuma sessão agendada.'];
    }

    $dias   = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
    $meses  = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $status = [
        'agendada'           => 'Confirmada',
        'pendente_aprovacao' => 'Aguardando confirmação da clínica',
        'confirmada'         => 'Confirmada',
    ];

    $lista = [];
    foreach ($rows as $r) {
        $dt      = new DateTime($r['inicio']);
        $lista[] = [
            'id'          => (int)$r['id'],
            'exibicao'    => $dias[(int)$dt->format('w')] . ', '
                           . $dt->format('d') . '/' . $meses[(int)$dt->format('m')]
                           . ' às ' . $dt->format('H:i'),
            'profissional'=> $r['profissional'],
            'tipo'        => $r['tipo'],
            'modalidade'  => $r['modalidade'],
            'status'      => $status[$r['status']] ?? $r['status'],
        ];
    }

    return ['sessoes' => $lista];
}

function _ft_cancelar_sessao(int $sessao_id, string $motivo, int $clinica_id, PDO $pdo, int $paciente_id_verificar = 0): array {
    if (!$sessao_id) return ['erro' => 'sessao_id é obrigatório'];

    $stmt = $pdo->prepare(
        "SELECT s.id, s.inicio, s.status, s.paciente_id,
                CONCAT(COALESCE(CONCAT(ps.pronome_tratamento, ' '), ''), ps.nome_exibicao) AS profissional
         FROM sessoes s
         JOIN psicologas ps ON ps.id = s.psicologa_id AND ps.clinica_id = ?
         WHERE s.id = ?"
    );
    $stmt->execute([$clinica_id, $sessao_id]);
    $sessao = $stmt->fetch();

    if (!$sessao) return ['erro' => 'Sessão não encontrada.'];

    // Verifica que a sessão pertence ao paciente desta conversa
    if ($paciente_id_verificar && (int)$sessao['paciente_id'] !== $paciente_id_verificar) {
        _wa_log_agent('cancelar_sessao BLOQUEADO — sessão não pertence ao paciente', [
            'sessao_id' => $sessao_id, 'sessao_paciente' => $sessao['paciente_id'], 'contexto_paciente' => $paciente_id_verificar,
        ]);
        return ['erro' => 'Sessão não encontrada.'];
    }

    if (in_array($sessao['status'], ['cancelada_paciente', 'cancelada_paciente_tardio', 'cancelada_clinica', 'realizada', 'expirada'])) {
        return ['erro' => 'Esta sessão não pode ser cancelada.'];
    }

    // Verifica antecedência mínima
    $cfg = clinica_config($clinica_id, ['antecedencia_minima_cancelamento_h'], ['antecedencia_minima_cancelamento_h' => 24]);
    $antecedencia_h = (int)($cfg['antecedencia_minima_cancelamento_h'] ?? 24);
    if ($antecedencia_h > 0) {
        $inicio_dt = new DateTime($sessao['inicio']);
        $agora     = new DateTime();
        $diff_h    = ($inicio_dt->getTimestamp() - $agora->getTimestamp()) / 3600;
        if ($diff_h < $antecedencia_h) {
            return ['erro' => "Cancelamentos devem ser feitos com pelo menos {$antecedencia_h}h de antecedência. Para cancelar esta sessão, entre em contato diretamente com a clínica."];
        }
    }

    // v2: cancelada_por é ENUM('paciente','psicologa','clinica','sistema')
    $pdo->prepare(
        "UPDATE sessoes
         SET status = 'cancelada_paciente', cancelada_por = 'paciente',
             motivo_cancelamento = ?, cancelada_em = NOW()
         WHERE id = ?"
    )->execute([$motivo, $sessao_id]);

    $dt = new DateTime($sessao['inicio']);
    return [
        'sucesso'     => true,
        'sessao_id'   => $sessao_id,
        'exibicao'    => $dt->format('d/m/Y') . ' às ' . $dt->format('H:i'),
        'profissional'=> $sessao['profissional'],
    ];
}

// ── Gestão de conversa ────────────────────────────────────────────────────────

/**
 * Sanitiza o histórico antes de salvar ou enviar à API do Claude.
 *
 * Problemas corrigidos:
 * 1. array_slice(-30) pode cortar um par tool_use/tool_result no meio, deixando
 *    um tool_result sem tool_use na posição 0 → HTTP 400 "unexpected tool_use_id".
 * 2. Histórico terminando com assistant{tool_use sem text} → loop sem fim na próxima chamada.
 *
 * Estratégia: avança o início até o primeiro user message com texto simples (não tool_result).
 * Remove do fim qualquer assistant com tool_use órfão e user tool_result sem par.
 */
function _wa_sanitizar_historico(array $messages): array {
    if (empty($messages)) return [];

    // ── Corrige o início ────────────────────────────────────────────────────
    // Avança até o primeiro user message que NÃO seja só tool_result
    $start = 0;
    for ($i = 0; $i < count($messages); $i++) {
        $role    = $messages[$i]['role']    ?? '';
        $content = $messages[$i]['content'] ?? '';
        if ($role !== 'user') continue;

        if (is_string($content)) { $start = $i; break; } // texto puro ✓

        if (is_array($content)) {
            $so_tool_result = true;
            foreach ($content as $b) {
                if (($b['type'] ?? '') !== 'tool_result') { $so_tool_result = false; break; }
            }
            if (!$so_tool_result || empty($content)) { $start = $i; break; }
        }
    }
    $messages = array_values(array_slice($messages, $start));

    // ── Corrige o fim ───────────────────────────────────────────────────────
    // Remove assistant{só tool_use} no final (sem tool_result par)
    while (!empty($messages)) {
        $last    = $messages[count($messages) - 1];
        $role    = $last['role']    ?? '';
        $content = $last['content'] ?? '';
        if ($role !== 'assistant' || !is_array($content)) break;

        $has_tu = false; $has_txt = false;
        foreach ($content as $b) {
            if (($b['type'] ?? '') === 'tool_use') $has_tu  = true;
            if (($b['type'] ?? '') === 'text')     $has_txt = true;
        }
        if ($has_tu && !$has_txt) { array_pop($messages); } else { break; }
    }

    // Remove user{só tool_result} no final após limpeza acima
    while (!empty($messages)) {
        $last    = $messages[count($messages) - 1];
        $role    = $last['role']    ?? '';
        $content = $last['content'] ?? '';
        if ($role !== 'user' || !is_array($content)) break;

        $so_tr = true;
        foreach ($content as $b) {
            if (($b['type'] ?? '') !== 'tool_result') { $so_tr = false; break; }
        }
        if ($so_tr && !empty($content)) { array_pop($messages); } else { break; }
    }

    return $messages;
}

function _wa_carregar_conversa(string $telefone, int $clinica_id, PDO $pdo): array {
    // Tenta o número canônico primeiro; se não encontrar, tenta a variação com/sem o 9 extra
    $tel_alt = null;
    $n = preg_replace('/\D/', '', $telefone);
    if (strlen($n) === 13 && substr($n, 0, 2) === '55') {
        // 13 dígitos (com 9): tenta também sem o 9 → 12 dígitos
        $local = substr($n, 2); // 11 dígitos
        $tel_alt = '55' . substr($local, 0, 2) . substr($local, 3); // remove o 9 após DDD → 12 dígitos
    } elseif (strlen($n) === 12 && substr($n, 0, 2) === '55') {
        // 12 dígitos (sem 9): tenta também com o 9 → 13 dígitos
        $local = substr($n, 2); // 10 dígitos
        $tel_alt = '55' . substr($local, 0, 2) . '9' . substr($local, 2); // insere 9 após DDD → 13 dígitos
    }

    $variacoes = array_values(array_unique(array_filter([$telefone, $tel_alt])));
    $ph = implode(',', array_fill(0, count($variacoes), '?'));

    // Detecta se coluna ia_pausada (CRM) já existe
    static $col_ia_pausada = null;
    if ($col_ia_pausada === null) {
        try {
            $r = $pdo->query(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME   = 'whatsapp_conversas'
                   AND COLUMN_NAME  = 'ia_pausada'"
            );
            $col_ia_pausada = (int)$r->fetchColumn() > 0;
        } catch (Throwable $e) {
            $col_ia_pausada = false;
        }
    }
    $sel_ia = $col_ia_pausada ? ', ia_pausada' : '';

    $stmt = $pdo->prepare(
        "SELECT historico, contexto, paciente_id, atualizado_em{$sel_ia} FROM whatsapp_conversas
         WHERE telefone IN ({$ph}) AND clinica_id = ? ORDER BY atualizado_em DESC LIMIT 1"
    );
    $stmt->execute(array_merge($variacoes, [$clinica_id]));
    $row = $stmt->fetch();

    if (!$row) return ['historico' => [], 'contexto' => [], 'paciente_id' => null, 'ia_pausada' => false];

    $historico   = ($row['historico'] ?? null) ? json_decode($row['historico'], true) : [];
    $contexto    = ($row['contexto']  ?? null) ? json_decode($row['contexto'],  true) : [];
    $paciente_id = $row['paciente_id'] ? (int)$row['paciente_id'] : null;

    // Sanitiza o histórico carregado: remove blocos órfãos que causam HTTP 400 na API
    $historico = _wa_sanitizar_historico($historico ?: []);

    // Encerra conversa por inatividade (>12h): limpa histórico mas preserva contexto do paciente
    if (!empty($row['atualizado_em']) && !empty($historico)) {
        $ultima = strtotime($row['atualizado_em']);
        if ($ultima && (time() - $ultima) > 12 * 3600) {
            _wa_log_agent('conversa expirada por inatividade', ['telefone' => $telefone, 'atualizado_em' => $row['atualizado_em']]);
            $historico = [];
            // Mantém apenas identificadores do paciente no contexto
            $contexto_novo = [];
            if (!empty($contexto['paciente_id']))  $contexto_novo['paciente_id']  = $contexto['paciente_id'];
            if (!empty($contexto['psicologa_id'])) $contexto_novo['psicologa_id'] = $contexto['psicologa_id'];
            $contexto = $contexto_novo;
        }
    }

    return [
        'historico'   => $historico,
        'contexto'    => $contexto,
        'paciente_id' => $paciente_id,
        'ia_pausada'  => !empty($row['ia_pausada']),
    ];
}

function _wa_salvar_conversa(
    string $telefone,
    int    $clinica_id,
    array  $historico,
    array  $contexto,
    ?int   $paciente_id,
    PDO    $pdo,
    ?string $ultima_direcao = null,
    ?string $ultima_resumo  = null
): void {
    // Detecta colunas CRM uma vez por requisição
    static $has_crm_cols = null;
    if ($has_crm_cols === null) {
        try {
            $r = $pdo->query(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME   = 'whatsapp_conversas'
                   AND COLUMN_NAME  = 'ultima_msg_direcao'"
            );
            $has_crm_cols = (int)$r->fetchColumn() > 0;
        } catch (Throwable $e) {
            $has_crm_cols = false;
        }
    }

    if ($has_crm_cols && $ultima_direcao) {
        $pdo->prepare(
            'INSERT INTO whatsapp_conversas
                (clinica_id, telefone, paciente_id, historico, contexto,
                 ultima_msg_direcao, ultima_msg_resumo, crm_etapa_id)
             VALUES (?, ?, ?, ?, ?, ?, ?,
                 (SELECT id FROM crm_etapas WHERE slug = \'novo\' AND ativo = 1 LIMIT 1))
             ON DUPLICATE KEY UPDATE
                paciente_id        = VALUES(paciente_id),
                historico          = VALUES(historico),
                contexto           = VALUES(contexto),
                ultima_msg_direcao = VALUES(ultima_msg_direcao),
                ultima_msg_resumo  = VALUES(ultima_msg_resumo),
                atualizado_em      = NOW(),
                crm_etapa_id       = COALESCE(crm_etapa_id, VALUES(crm_etapa_id))'
        )->execute([
            $clinica_id,
            $telefone,
            $paciente_id,
            json_encode($historico, JSON_UNESCAPED_UNICODE),
            json_encode($contexto,  JSON_UNESCAPED_UNICODE),
            $ultima_direcao,
            $ultima_resumo,
        ]);
    } else {
        $pdo->prepare(
            'INSERT INTO whatsapp_conversas
                (clinica_id, telefone, paciente_id, historico, contexto)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                paciente_id   = VALUES(paciente_id),
                historico     = VALUES(historico),
                contexto      = VALUES(contexto),
                atualizado_em = NOW()'
        )->execute([
            $clinica_id,
            $telefone,
            $paciente_id,
            json_encode($historico, JSON_UNESCAPED_UNICODE),
            json_encode($contexto,  JSON_UNESCAPED_UNICODE),
        ]);
    }
}

/**
 * Avança a etapa CRM de uma conversa WhatsApp.
 * Só avança (nunca retrocede) com base na ordem definida.
 * Etapas gerenciadas manualmente (paciente_ativo, inativo) são preservadas.
 */
function _wa_avancar_etapa(string $telefone, int $clinica_id, string $slug_alvo, PDO $pdo): void {
    // Ordem de progressão automática (maior = mais avançado)
    static $ordem_progressao = [
        'novo'               => 1,
        'triagem'            => 2,
        'aguardando_horario' => 3,
        'agendado'           => 4,
        'paciente_ativo'     => 5,
        'inativo'            => 6,
    ];

    $ordem_alvo = $ordem_progressao[$slug_alvo] ?? 0;
    if (!$ordem_alvo) return;

    try {
        // Lê etapa atual
        $stmt = $pdo->prepare(
            "SELECT e.slug, wc.crm_etapa_id
             FROM whatsapp_conversas wc
             LEFT JOIN crm_etapas e ON e.id = wc.crm_etapa_id
             WHERE wc.telefone = ? AND wc.clinica_id = ? LIMIT 1"
        );
        $stmt->execute([$telefone, $clinica_id]);
        $row = $stmt->fetch();
        $slug_atual  = $row['slug'] ?? null;
        $ordem_atual = $ordem_progressao[$slug_atual] ?? 0;

        // Só avança — nunca retrocede nem sobrescreve etapas manuais (paciente_ativo/inativo)
        if ($ordem_alvo <= $ordem_atual) return;
        if ($slug_atual === 'paciente_ativo' || $slug_atual === 'inativo') return;

        $pdo->prepare(
            "UPDATE whatsapp_conversas wc
             JOIN crm_etapas e ON e.slug = ? AND e.ativo = 1
             SET wc.crm_etapa_id = e.id
             WHERE wc.telefone = ? AND wc.clinica_id = ?"
        )->execute([$slug_alvo, $telefone, $clinica_id]);

        _wa_log_agent('crm_etapa_avancada', ['de' => $slug_atual ?? 'null', 'para' => $slug_alvo]);
    } catch (Throwable $e) {
        error_log('[WA avancar_etapa] ' . $e->getMessage());
    }
}
