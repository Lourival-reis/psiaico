<?php
// includes/valores.php — Resolução de valores (seção 3.1)

require_once __DIR__ . '/db.php';

/**
 * Resultado da resolução de valor de uma sessão.
 */
class ValorSessao {
    public function __construct(
        public readonly float  $valor_paciente,
        public readonly float  $valor_convenio,
        public readonly float  $percentual_repasse,
        public readonly string $forma_cobranca,
        public readonly bool   $coberto,
        public readonly string $motivo_nao_coberto = '',
    ) {}
}

/**
 * Resolve valores para uma sessão.
 *
 * @param int      $tipo_id
 * @param int      $psicologa_id
 * @param int|null $convenio_id  null = particular
 * @return ValorSessao
 * @throws RuntimeException se tipo ou psicóloga não encontrados
 */
function resolver_valor(int $tipo_id, int $psicologa_id, ?int $convenio_id = null): ValorSessao {
    $pdo = db();

    // Buscar tipo e psicóloga
    $tipo = $pdo->prepare('SELECT * FROM tipos_atendimento WHERE id = ? AND ativo = 1');
    $tipo->execute([$tipo_id]);
    $tipo = $tipo->fetch();
    if (!$tipo) throw new RuntimeException("Tipo de atendimento $tipo_id não encontrado ou inativo.");

    $psi = $pdo->prepare('SELECT * FROM psicologas WHERE id = ? AND ativo = 1');
    $psi->execute([$psicologa_id]);
    $psi = $psi->fetch();
    if (!$psi) throw new RuntimeException("Psicóloga $psicologa_id não encontrada ou inativa.");

    // --- COM CONVÊNIO ---
    if ($convenio_id !== null) {
        $conv = $pdo->prepare('SELECT * FROM convenios WHERE id = ? AND ativo = 1');
        $conv->execute([$convenio_id]);
        $conv = $conv->fetch();
        if (!$conv) {
            return new ValorSessao(0, 0, (float)$psi['percentual_repasse'], 'particular',
                false, 'Convênio inativo ou não encontrado.');
        }

        // Verificar se psicóloga atende esse convênio
        $pc = $pdo->prepare('SELECT 1 FROM psicologa_convenios WHERE psicologa_id = ? AND convenio_id = ?');
        $pc->execute([$psicologa_id, $convenio_id]);
        if (!$pc->fetch()) {
            return new ValorSessao(0, 0, (float)$psi['percentual_repasse'], $conv['forma_cobranca'],
                false, 'Psicóloga não atende este convênio.');
        }

        // Buscar valor na tabela do convênio
        $cv = $pdo->prepare('SELECT * FROM convenio_valores WHERE convenio_id = ? AND tipo_id = ?');
        $cv->execute([$convenio_id, $tipo_id]);
        $cv = $cv->fetch();
        if (!$cv) {
            return new ValorSessao(
                (float)($pdo->prepare('SELECT COALESCE(pt.valor_override, ta.valor_padrao) AS v
                    FROM tipos_atendimento ta
                    LEFT JOIN psicologa_tipos pt ON pt.tipo_id = ta.id AND pt.psicologa_id = ?
                    WHERE ta.id = ?') && false ? 0 : _valor_particular($pdo, $tipo_id, $psicologa_id)),
                0,
                (float)$psi['percentual_repasse'],
                'particular',
                false,
                'Tipo não coberto por este convênio. Valor como particular.'
            );
        }

        $repasse = $cv['percentual_repasse_psicologa'] !== null
            ? (float)$cv['percentual_repasse_psicologa']
            : (float)$psi['percentual_repasse'];

        return new ValorSessao(
            (float)$cv['valor_paciente'],
            (float)$cv['valor_convenio'],
            $repasse,
            $conv['forma_cobranca'],
            true
        );
    }

    // --- PARTICULAR ---
    $valor = _valor_particular($pdo, $tipo_id, $psicologa_id);
    return new ValorSessao(
        $valor,
        0.00,
        (float)$psi['percentual_repasse'],
        'particular',
        true
    );
}

function _valor_particular(PDO $pdo, int $tipo_id, int $psicologa_id): float {
    $stmt = $pdo->prepare(
        'SELECT COALESCE(pt.valor_override, ta.valor_padrao) AS valor
         FROM tipos_atendimento ta
         LEFT JOIN psicologa_tipos pt ON pt.tipo_id = ta.id AND pt.psicologa_id = ?
         WHERE ta.id = ?'
    );
    $stmt->execute([$psicologa_id, $tipo_id]);
    $row = $stmt->fetch();
    return $row ? (float)$row['valor'] : 0.00;
}
