<?php
// includes/auditoria.php — Registro de auditoria (seção 2.8 — schema v2)

require_once __DIR__ . '/db.php';

/**
 * Registra uma ação de auditoria.
 *
 * Schema v2: ator separado em ator_tipo ENUM('usuario','agente','sistema') + ator_id INT NULL.
 *
 * @param string      $ator       usuario_id numérico como string, 'agente' ou 'sistema'
 * @param string      $acao       Ex.: 'criar', 'atualizar', 'cancelar'
 * @param string      $entidade   Nome da tabela: 'sessoes', 'pacientes', etc.
 * @param string|int  $entidade_id
 * @param array|null  $antes      Estado anterior (null para criação)
 * @param array|null  $depois     Estado posterior (null para exclusão)
 * @param int|null    $clinica_id Clínica do contexto (SaaS v2)
 */
function auditar(
    string     $ator,
    string     $acao,
    string     $entidade,
    string|int $entidade_id,
    ?array     $antes       = null,
    ?array     $depois      = null,
    ?int       $clinica_id  = null
): void {
    // Garantir que nome_registro não entre nos logs (LGPD)
    if ($antes)  unset($antes['nome_registro'],  $antes['cpf']);
    if ($depois) unset($depois['nome_registro'], $depois['cpf']);

    // v2: ator → ator_tipo + ator_id
    if (is_numeric($ator)) {
        $ator_tipo = 'usuario';
        $ator_id   = (int)$ator;
    } elseif ($ator === 'agente') {
        $ator_tipo = 'agente';
        $ator_id   = null;
    } else {
        $ator_tipo = 'sistema';
        $ator_id   = null;
    }

    // clinica_id é NOT NULL no schema v2 — ignora registro se não disponível
    if (!$clinica_id) return;

    try {
        $pdo  = db();
        $stmt = $pdo->prepare(
            'INSERT INTO auditoria (clinica_id, ator_tipo, ator_id, acao, entidade, entidade_id, antes, depois)
             VALUES (:clinica_id, :ator_tipo, :ator_id, :acao, :entidade, :entidade_id, :antes, :depois)'
        );
        $stmt->execute([
            ':clinica_id'  => $clinica_id,
            ':ator_tipo'   => $ator_tipo,
            ':ator_id'     => $ator_id,
            ':acao'        => $acao,
            ':entidade'    => $entidade,
            ':entidade_id' => (string) $entidade_id,
            ':antes'       => $antes  ? json_encode($antes,  JSON_UNESCAPED_UNICODE) : null,
            ':depois'      => $depois ? json_encode($depois, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (Throwable $e) {
        // Falha de auditoria não deve bloquear a operação principal
        error_log('[Auditoria] Erro ao registrar: ' . $e->getMessage());
    }
}
