<?php
// includes/valores.php — Resolução de valores (seção 3.1)

require_once __DIR__ . '/db.php';

/**
 * Resultado da resolução de valor de uma sessão.
 */
class ValorSessao {
    public function __construct(
        public readonly float  $valor_paciente,
        /** v2: valor_terceiro (antes: valor_convenio) — mantém nome antigo para compatibilidade */
        public readonly float  $valor_convenio,
        public readonly float  $percentual_repasse,
        public readonly string $forma_cobranca,
        public readonly bool   $coberto,
        public readonly string $motivo_nao_coberto = '',
    ) {}

    /** v2: alias para valor_convenio — nome do campo no banco v2 é valor_terceiro */
    public function getValorTerceiro(): float {
        return $this->valor_convenio;
    }
}

/**
 * Resolve valores para uma sessão.
 *
 * v2: tipo_id agora é servico_id; convenio_id agora é condicao_id.
 * Valores definidos em ofertas (servico + condicao + psicologa opcional).
 *
 * @param int      $tipo_id      servico_id no v2
 * @param int      $psicologa_id
 * @param int|null $convenio_id  condicao_id no v2 (null = particular)
 * @return ValorSessao
 * @throws RuntimeException se serviço ou psicóloga não encontrados
 */
function resolver_valor(int $tipo_id, int $psicologa_id, ?int $convenio_id = null): ValorSessao {
    $pdo = db();

    // Buscar psicóloga
    $psi = $pdo->prepare('SELECT * FROM psicologas WHERE id = ? AND ativo = 1');
    $psi->execute([$psicologa_id]);
    $psi = $psi->fetch();
    if (!$psi) throw new RuntimeException("Psicóloga $psicologa_id não encontrada ou inativa.");

    // --- COM CONDIÇÃO DE ACESSO (convênio/plataforma) ---
    if ($convenio_id !== null) {
        // v2: condicoes_acesso substitui convenios
        $conv = $pdo->prepare('SELECT * FROM condicoes_acesso WHERE id = ? AND ativo = 1');
        $conv->execute([$convenio_id]);
        $conv = $conv->fetch();
        if (!$conv) {
            return new ValorSessao(0, 0, (float)$psi['percentual_repasse'], 'particular',
                false, 'Condição de acesso inativa ou não encontrada.');
        }

        // v2: verifica se psicóloga atende esta condição via psicologa_condicoes
        $pc = $pdo->prepare('SELECT 1 FROM psicologa_condicoes WHERE psicologa_id = ? AND condicao_id = ?');
        $pc->execute([$psicologa_id, $convenio_id]);
        if (!$pc->fetch()) {
            return new ValorSessao(0, 0, (float)$psi['percentual_repasse'], $conv['forma_cobranca'],
                false, 'Psicóloga não atende esta condição de acesso.');
        }

        // v2: busca oferta específica para psicóloga+condição+serviço; fallback sem psicologa_id
        $oferta = null;
        $stmtOf = $pdo->prepare(
            'SELECT * FROM ofertas
             WHERE condicao_id = ? AND servico_id = ? AND psicologa_id = ? AND ativo = 1
             LIMIT 1'
        );
        $stmtOf->execute([$convenio_id, $tipo_id, $psicologa_id]);
        $oferta = $stmtOf->fetch();

        if (!$oferta) {
            // Fallback: oferta genérica (psicologa_id NULL)
            $stmtOf2 = $pdo->prepare(
                'SELECT * FROM ofertas
                 WHERE condicao_id = ? AND servico_id = ? AND psicologa_id IS NULL AND ativo = 1
                 LIMIT 1'
            );
            $stmtOf2->execute([$convenio_id, $tipo_id]);
            $oferta = $stmtOf2->fetch();
        }

        if (!$oferta) {
            return new ValorSessao(
                _valor_particular($pdo, $tipo_id, $psicologa_id),
                0,
                (float)$psi['percentual_repasse'],
                'particular',
                false,
                'Serviço não coberto por esta condição de acesso. Valor como particular.'
            );
        }

        $repasse = $oferta['percentual_repasse'] !== null
            ? (float)$oferta['percentual_repasse']
            : (float)$psi['percentual_repasse'];

        return new ValorSessao(
            (float)$oferta['valor_paciente'],
            (float)$oferta['valor_terceiro'],  // v2: valor_convenio → valor_terceiro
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

/**
 * Resolve valor particular de um serviço para uma psicóloga.
 * v2: tipo_id = servico_id; busca via ofertas (condição particular/padrão).
 */
function _valor_particular(PDO $pdo, int $tipo_id, int $psicologa_id): float {
    // Busca oferta particular para esta psicóloga+serviço
    $stmt = $pdo->prepare(
        'SELECT of2.valor_paciente
         FROM ofertas of2
         JOIN condicoes_acesso ca ON ca.id = of2.condicao_id
         WHERE of2.servico_id = ?
           AND (of2.psicologa_id = ? OR of2.psicologa_id IS NULL)
           AND ca.tipo = ? AND of2.ativo = 1
         ORDER BY of2.psicologa_id DESC
         LIMIT 1'
    );
    $stmt->execute([$tipo_id, $psicologa_id, 'particular']);
    $row = $stmt->fetch();
    return $row ? (float)$row['valor_paciente'] : 0.00;
}
