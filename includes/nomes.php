<?php
// includes/nomes.php — Funções de domínio dos três nomes (seção 2.4)
// Implementadas como funções puras para facilitar testes.

/**
 * Nome exibido em telas, agenda e listas.
 * nome_social substitui nome_registro quando preenchido.
 */
function nome_exibicao(array $paciente): string {
    return $paciente['nome_social'] ?: $paciente['nome_registro'];
}

/**
 * Nome usado em mensagens informais (WhatsApp, lembretes).
 * apelido ?? primeiro nome do nome_exibicao.
 */
function nome_tratamento(array $paciente): string {
    if (!empty($paciente['apelido'])) {
        return $paciente['apelido'];
    }
    return primeiro_nome(nome_exibicao($paciente));
}

/**
 * Nome usado em documentos legais (NF, recibo, convênio).
 * Sempre nome_registro — nunca exposto ao agente.
 */
function nome_documento(array $paciente): string {
    return $paciente['nome_registro'];
}

/**
 * Normaliza número de telefone para formato internacional brasileiro.
 * Sempre armazena com código do país (55) + DDD + número.
 * Exemplos:
 *   "31999582423"   → "5531999582423"
 *   "3199582423"    → "55319958 2423"  → "553199582423"
 *   "553199582423"  → "553199582423"   (já normalizado)
 *   "(31) 9 9958-2423" → "5531999582423"
 */
function fone_normalizar(string $fone, string $cod_pais = '55', string $ddd_padrao = ''): string {
    $n = preg_replace('/\D/', '', $fone);
    if ($n === '') return '';

    $len_cp = strlen($cod_pais);

    // Remove código do país se presente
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

    return $n; // retorna sem código do país — armazena separado
}

/**
 * Extrai o primeiro token separado por espaço.
 */
function primeiro_nome(string $nome): string {
    $partes = explode(' ', trim($nome));
    return $partes[0];
}

/**
 * Prepara o array de um paciente para ser enviado ao agente conversacional.
 * Remove nome_registro quando existe nome_social (LGPD / privacidade).
 * Expõe apenas nome_tratamento.
 */
function paciente_para_agente(array $paciente): array {
    return [
        'paciente_id'       => $paciente['id'],
        'nome_tratamento'   => nome_tratamento($paciente),
        'telefone_whatsapp' => $paciente['telefone_e164'] ?? ($paciente['telefone_whatsapp'] ?? ''),
        'psicologa_id'      => $paciente['psicologa_referencia_id'] ?? ($paciente['psicologa_id'] ?? null),
        'elegivel_social'   => false,
    ];
}

/**
 * Prepara o array para exibição no painel (recepção, psicólogas).
 * Oculta nome_registro quando nome_social existe (exibição usa nome_exibicao).
 * nome_registro visível apenas para perfis admin e financeiro.
 * Compatível com schema v2 (telefone_e164, psicologa_referencia_id, pronomes).
 */
function paciente_para_painel(array $paciente, string $perfil): array {
    $exibe_registro = in_array($perfil, ['admin', 'financeiro'], true);

    // Suporte a v1 e v2: telefone pode estar em telefone_e164 ou telefone_whatsapp
    $telefone = $paciente['telefone_e164'] ?? ($paciente['telefone_whatsapp'] ?? '');

    // psicologa_id: v2 usa psicologa_referencia_id
    $psicologa_id = $paciente['psicologa_referencia_id'] ?? ($paciente['psicologa_id'] ?? null);

    // responsavel_telefone: v2 usa responsavel_telefone_e164
    $resp_tel = $paciente['responsavel_telefone_e164'] ?? ($paciente['responsavel_telefone'] ?? null);

    $result = [
        'id'                   => $paciente['id'],
        'nome_exibicao'        => nome_exibicao($paciente),
        'nome_tratamento'      => nome_tratamento($paciente),
        'apelido'              => $paciente['apelido'],
        'cod_pais'             => '55',
        'telefone_whatsapp'    => $telefone,
        'email'                => $paciente['email'],
        'data_nascimento'      => $paciente['data_nascimento'],
        'cidade'               => $paciente['cidade'],
        'uf'                   => $paciente['uf'],
        'pais'                 => $paciente['pais'] ?? 'Brasil',
        'psicologa_id'         => $psicologa_id,
        'convenio_id'          => $paciente['convenio_id'] ?? null,
        'convenio_nome'        => $paciente['convenio_nome'] ?? null,
        'responsavel_nome'     => $paciente['responsavel_nome'],
        'responsavel_telefone' => $resp_tel,
        'elegivel_social'      => false,
        'ativo'                => (bool) $paciente['ativo'],
        'criado_em'            => $paciente['criado_em'],
        'foto_path'            => $paciente['foto_path'] ?? null,
    ];

    if ($exibe_registro) {
        $result['nome_registro'] = $paciente['nome_registro'];
        $result['nome_social']   = $paciente['nome_social'];
        $result['cpf']           = $paciente['cpf_crypt'] ?? ($paciente['cpf'] ?? null);
        $result['pronomes']      = $paciente['pronomes'] ?? null;
    }

    return $result;
}
