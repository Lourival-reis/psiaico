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
function fone_normalizar(string $fone): string {
    $n = preg_replace('/\D/', '', $fone); // só dígitos
    if ($n === '') return '';

    // Já tem código de país (começa com 55 e tem >= 12 dígitos)
    if (strlen($n) >= 12 && substr($n, 0, 2) === '55') {
        return $n;
    }

    // Número nacional: 10 ou 11 dígitos (DDD + 8 ou 9 dígitos)
    if (strlen($n) >= 10 && strlen($n) <= 11) {
        return '55' . $n;
    }

    // Qualquer outro formato: retorna só dígitos (melhor esforço)
    return $n;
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
        'telefone_whatsapp' => $paciente['telefone_whatsapp'],
        'psicologa_id'      => $paciente['psicologa_id'],
        'elegivel_social'   => (bool) $paciente['elegivel_social'],
    ];
}

/**
 * Prepara o array para exibição no painel (recepção, psicólogas).
 * Oculta nome_registro quando nome_social existe (exibição usa nome_exibicao).
 * nome_registro visível apenas para perfis admin e financeiro.
 */
function paciente_para_painel(array $paciente, string $perfil): array {
    $exibe_registro = in_array($perfil, ['admin', 'financeiro'], true);
    $result = [
        'id'                   => $paciente['id'],
        'nome_exibicao'        => nome_exibicao($paciente),
        'nome_tratamento'      => nome_tratamento($paciente),
        'apelido'              => $paciente['apelido'],
        'cod_pais'             => $paciente['cod_pais'] ?? '55',
        'telefone_whatsapp'    => $paciente['telefone_whatsapp'],
        'email'                => $paciente['email'],
        'data_nascimento'      => $paciente['data_nascimento'],
        'cidade'               => $paciente['cidade'],
        'uf'                   => $paciente['uf'],
        'psicologa_id'         => $paciente['psicologa_id'],
        'responsavel_nome'     => $paciente['responsavel_nome'],
        'responsavel_telefone' => $paciente['responsavel_telefone'],
        'elegivel_social'      => (bool) $paciente['elegivel_social'],
        'ativo'                => (bool) $paciente['ativo'],
        'criado_em'            => $paciente['criado_em'],
    ];

    if ($exibe_registro) {
        $result['nome_registro'] = $paciente['nome_registro'];
        $result['nome_social']   = $paciente['nome_social'];
        $result['cpf']           = $paciente['cpf'] ?? null;
    }

    return $result;
}
