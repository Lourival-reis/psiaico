<?php
// tests/test_nomes.php — CLI tests for includes/nomes.php
// Run: php tests/test_nomes.php

require_once __DIR__ . '/../includes/nomes.php';

$tests = 0;
$pass  = 0;

function assert_eq($got, $expected, $desc) {
    global $tests, $pass;
    $tests++;
    if ($got === $expected) {
        $pass++;
        echo "PASS: $desc\n";
    } else {
        echo "FAIL: $desc — esperado '$expected', recebido '$got'\n";
    }
}

function assert_has_key(array $arr, string $key, string $desc) {
    global $tests, $pass;
    $tests++;
    if (array_key_exists($key, $arr)) {
        $pass++;
        echo "PASS: $desc\n";
    } else {
        echo "FAIL: $desc — chave '$key' não encontrada\n";
    }
}

function assert_no_key(array $arr, string $key, string $desc) {
    global $tests, $pass;
    $tests++;
    if (!array_key_exists($key, $arr)) {
        $pass++;
        echo "PASS: $desc\n";
    } else {
        echo "FAIL: $desc — chave '$key' presente (não deveria estar)\n";
    }
}

// ─── Fixtures ─────────────────────────────────────────────────────────
$pac_completo = [
    'id'                => 1,
    'nome_registro'     => 'Maria Aparecida da Silva',
    'nome_social'       => 'Marina Silva',
    'apelido'           => 'Mari',
    'telefone_whatsapp' => '11999990001',
    'psicologa_id'      => 1,
    'elegivel_social'   => 0,
    'ativo'             => 1,
    'criado_em'         => '2024-01-01 00:00:00',
    'email'             => null,
    'data_nascimento'   => null,
];

$pac_sem_social = [
    'id'                => 2,
    'nome_registro'     => 'João Carlos Pereira',
    'nome_social'       => '',
    'apelido'           => null,
    'telefone_whatsapp' => '11999990002',
    'psicologa_id'      => null,
    'elegivel_social'   => 0,
    'ativo'             => 1,
    'criado_em'         => '2024-01-01 00:00:00',
    'email'             => null,
    'data_nascimento'   => null,
];

$pac_sem_apelido_com_social = [
    'id'                => 3,
    'nome_registro'     => 'Ana Beatriz Souza',
    'nome_social'       => 'Beatriz Ana',
    'apelido'           => null,
    'telefone_whatsapp' => '11999990003',
    'psicologa_id'      => 1,
    'elegivel_social'   => 1,
    'ativo'             => 1,
    'criado_em'         => '2024-01-01 00:00:00',
    'email'             => null,
    'data_nascimento'   => null,
];

// ─── nome_exibicao ────────────────────────────────────────────────────
echo "\n--- nome_exibicao ---\n";

assert_eq(
    nome_exibicao($pac_completo),
    'Marina Silva',
    'nome_exibicao: com nome_social → retorna nome_social'
);

assert_eq(
    nome_exibicao($pac_sem_social),
    'João Carlos Pereira',
    'nome_exibicao: sem nome_social → retorna nome_registro'
);

// ─── nome_tratamento ──────────────────────────────────────────────────
echo "\n--- nome_tratamento ---\n";

assert_eq(
    nome_tratamento($pac_completo),
    'Mari',
    'nome_tratamento: com apelido → retorna apelido'
);

assert_eq(
    nome_tratamento($pac_sem_apelido_com_social),
    'Beatriz',
    'nome_tratamento: sem apelido, com nome_social → retorna primeiro nome do nome_social'
);

assert_eq(
    nome_tratamento($pac_sem_social),
    'João',
    'nome_tratamento: sem apelido nem nome_social → retorna primeiro nome do nome_registro'
);

// ─── nome_documento ───────────────────────────────────────────────────
echo "\n--- nome_documento ---\n";

assert_eq(
    nome_documento($pac_completo),
    'Maria Aparecida da Silva',
    'nome_documento: sempre retorna nome_registro mesmo com nome_social'
);

assert_eq(
    nome_documento($pac_sem_social),
    'João Carlos Pereira',
    'nome_documento: retorna nome_registro quando sem nome_social'
);

// ─── paciente_para_agente ─────────────────────────────────────────────
echo "\n--- paciente_para_agente ---\n";

$agente_com_social = paciente_para_agente($pac_completo);

assert_no_key(
    $agente_com_social,
    'nome_registro',
    'paciente_para_agente: NÃO contém nome_registro quando nome_social está preenchido'
);

assert_no_key(
    $agente_com_social,
    'nome_social',
    'paciente_para_agente: NÃO contém nome_social (privacidade)'
);

assert_eq(
    $agente_com_social['nome_tratamento'],
    'Mari',
    'paciente_para_agente: nome_tratamento correto (apelido)'
);

// ─── paciente_para_painel ─────────────────────────────────────────────
echo "\n--- paciente_para_painel ---\n";

$painel_recepcao = paciente_para_painel($pac_completo, 'recepcao');

assert_no_key(
    $painel_recepcao,
    'nome_registro',
    'paciente_para_painel perfil=recepcao: NÃO contém nome_registro'
);

$painel_admin = paciente_para_painel($pac_completo, 'admin');

assert_has_key(
    $painel_admin,
    'nome_registro',
    'paciente_para_painel perfil=admin: TEM nome_registro'
);

assert_eq(
    $painel_admin['nome_registro'],
    'Maria Aparecida da Silva',
    'paciente_para_painel perfil=admin: nome_registro correto'
);

$painel_financeiro = paciente_para_painel($pac_completo, 'financeiro');

assert_has_key(
    $painel_financeiro,
    'nome_registro',
    'paciente_para_painel perfil=financeiro: TEM nome_registro'
);

assert_eq(
    $painel_financeiro['cpf'],
    null,
    'paciente_para_painel perfil=financeiro: cpf visível (mesmo que null)'
);

$painel_psicologa = paciente_para_painel($pac_completo, 'psicologa');

assert_no_key(
    $painel_psicologa,
    'nome_registro',
    'paciente_para_painel perfil=psicologa: NÃO contém nome_registro'
);

// ─── Resultado ────────────────────────────────────────────────────────
echo "\n$pass/$tests passed\n";
exit($pass === $tests ? 0 : 1);
