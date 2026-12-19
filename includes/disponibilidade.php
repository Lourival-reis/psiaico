<?php
// includes/disponibilidade.php — Cálculo de horários disponíveis (seção 3)
// Substitui EXCLUDE USING gist (PostgreSQL) por verificação em PHP + índices MySQL.

require_once __DIR__ . '/db.php';

/**
 * Busca horários disponíveis para agendamento.
 *
 * @param int         $psicologa_id
 * @param int         $tipo_id
 * @param string      $modalidade     'presencial' | 'online'
 * @param string      $data_inicio    'YYYY-MM-DD'
 * @param string      $data_fim       'YYYY-MM-DD'
 * @param int|null    $convenio_id    Filtra por convênio (null = particular)
 * @param int|null    $abordagem_id   Filtra por abordagem
 * @param array       $preferencias   ['dias'=>[0-6], 'hora_inicio'=>'HH:MM', 'hora_fim'=>'HH:MM']
 * @param int         $max_opcoes     Número máximo de slots retornados
 * @return array      Lista de ['inicio'=>DateTime, 'fim'=>DateTime, 'sala_id'=>int|null]
 */
function buscar_horarios(
    int     $psicologa_id,
    int     $tipo_id,
    string  $modalidade,
    string  $data_inicio,
    string  $data_fim,
    ?int    $convenio_id  = null,
    ?int    $abordagem_id = null,
    array   $preferencias = [],
    int     $max_opcoes   = 10
): array {
    $pdo = db();

    // Obter duração do tipo
    $tipo = $pdo->prepare('SELECT duracao_min, intervalo_apos_min FROM tipos_atendimento WHERE id = ? AND ativo = 1');
    $tipo->execute([$tipo_id]);
    $tipo = $tipo->fetch();
    if (!$tipo) return [];

    $duracao_min   = (int)$tipo['duracao_min'];
    $intervalo_min = (int)$tipo['intervalo_apos_min'];
    $slot_min      = (int)_config('passo_slots_min', 10);

    // Filtro de convênio: psicóloga deve atender o convênio e o tipo deve estar na tabela
    if ($convenio_id !== null) {
        $pc = $pdo->prepare('SELECT 1 FROM psicologa_convenios WHERE psicologa_id = ? AND convenio_id = ?');
        $pc->execute([$psicologa_id, $convenio_id]);
        if (!$pc->fetch()) return [];

        $cv = $pdo->prepare('SELECT 1 FROM convenio_valores WHERE convenio_id = ? AND tipo_id = ?');
        $cv->execute([$convenio_id, $tipo_id]);
        if (!$cv->fetch()) return [];
    }

    // Filtro de abordagem
    if ($abordagem_id !== null) {
        $pa = $pdo->prepare('SELECT 1 FROM psicologa_abordagens WHERE psicologa_id = ? AND abordagem_id = ?');
        $pa->execute([$psicologa_id, $abordagem_id]);
        if (!$pa->fetch()) return [];
    }

    // Buscar grade de disponibilidade
    $sql_disp = 'SELECT * FROM disponibilidades WHERE psicologa_id = ?
                 AND modalidade IN (?, ?)';
    $modal_filter = $modalidade === 'presencial' ? ['presencial', 'ambas'] : ['online', 'ambas'];
    $stmt = $pdo->prepare($sql_disp);
    $stmt->execute([$psicologa_id, $modal_filter[0], $modal_filter[1]]);
    $disponibilidades = $stmt->fetchAll();
    if (!$disponibilidades) return [];

    // Buscar bloqueios no período (psicóloga + sala + Google Calendar pessoal)
    $bloqueios = _buscar_bloqueios($pdo, $psicologa_id, $data_inicio, $data_fim);
    try {
        require_once __DIR__ . '/google_calendar_psicologa.php';
        $google_busy = psi_google_buscar_ocupados($psicologa_id, $data_inicio, $data_fim, $pdo);
        if ($google_busy) {
            $bloqueios = array_merge($bloqueios, $google_busy);
        }
    } catch (Throwable $e) {
        error_log('[GCal PSI freeBusy] ' . $e->getMessage());
    }

    // Buscar sessões não canceladas no período
    $sessoes_ocupadas = _buscar_sessoes_ocupadas($pdo, $psicologa_id, $data_inicio, $data_fim, $intervalo_min);

    // Buscar salas disponíveis (apenas para presencial)
    $salas = $modalidade === 'presencial' ? _buscar_salas_ativas($pdo) : [];

    $inicio_dt = new DateTime($data_inicio . ' 00:00:00');
    $fim_dt    = new DateTime($data_fim    . ' 23:59:59');
    $current   = clone $inicio_dt;

    $slots = [];

    while ($current <= $fim_dt && count($slots) < $max_opcoes) {
        $dia_semana = (int)$current->format('w'); // 0=Dom

        foreach ($disponibilidades as $disp) {
            if ((int)$disp['dia_semana'] !== $dia_semana) continue;

            // Aplicar preferência de dias
            if (!empty($preferencias['dias']) && !in_array($dia_semana, $preferencias['dias'])) continue;

            $janela_inicio = new DateTime($current->format('Y-m-d') . ' ' . $disp['hora_inicio']);
            $janela_fim    = new DateTime($current->format('Y-m-d') . ' ' . $disp['hora_fim']);

            // Aplicar preferência de horário
            if (!empty($preferencias['hora_inicio'])) {
                $pref_hi = new DateTime($current->format('Y-m-d') . ' ' . $preferencias['hora_inicio']);
                if ($janela_inicio < $pref_hi) $janela_inicio = $pref_hi;
            }
            if (!empty($preferencias['hora_fim'])) {
                $pref_hf = new DateTime($current->format('Y-m-d') . ' ' . $preferencias['hora_fim']);
                if ($janela_fim > $pref_hf) $janela_fim = $pref_hf;
            }

            // Gerar candidatos em passos de slot_min
            $candidato = clone $janela_inicio;
            while (count($slots) < $max_opcoes) {
                $candidato_fim = clone $candidato;
                $candidato_fim->modify("+{$duracao_min} minutes");

                // Candidato ultrapassa janela?
                if ($candidato_fim > $janela_fim) break;

                // Verificar bloqueio (considera intervalo)
                $candidato_fim_com_intervalo = clone $candidato_fim;
                $candidato_fim_com_intervalo->modify("+{$intervalo_min} minutes");

                if (!_tem_conflito($candidato, $candidato_fim_com_intervalo, $bloqueios, $sessoes_ocupadas)) {
                    // Presencial: verificar sala livre
                    $sala_id = null;
                    if ($modalidade === 'presencial') {
                        $sala_id = _sala_livre($pdo, $salas, $candidato, $candidato_fim, $intervalo_min, $data_inicio, $data_fim);
                        if ($sala_id === null) {
                            $candidato->modify("+{$slot_min} minutes");
                            continue;
                        }
                    }

                    $slots[] = [
                        'inicio'     => $candidato->format('Y-m-d H:i:s'),
                        'fim'        => $candidato_fim->format('Y-m-d H:i:s'),
                        'sala_id'    => $sala_id,
                        'psicologa_id' => $psicologa_id,
                    ];
                }

                $candidato->modify("+{$slot_min} minutes");
            }
        }

        $current->modify('+1 day');
    }

    return $slots;
}

/**
 * Verifica se já existe sessão no horário proposto (conflito).
 * Usado também antes de salvar para garantir integridade.
 */
function verificar_conflito_sessao(
    int      $psicologa_id,
    DateTime $inicio,
    DateTime $fim,
    int      $intervalo_min,
    ?int     $sessao_excluir_id = null
): bool {
    $pdo = db();
    $fim_com_intervalo = clone $fim;
    $fim_com_intervalo->modify("+{$intervalo_min} minutes");

    $sql = "SELECT COUNT(*) FROM sessoes
            WHERE psicologa_id = :psi
              AND status NOT IN ('cancelada_paciente','cancelada_clinica')
              AND inicio < :fim_intervalo
              AND fim > :inicio";
    $params = [
        ':psi'            => $psicologa_id,
        ':inicio'         => $inicio->format('Y-m-d H:i:s'),
        ':fim_intervalo'  => $fim_com_intervalo->format('Y-m-d H:i:s'),
    ];
    if ($sessao_excluir_id) {
        $sql .= ' AND id != :excluir';
        $params[':excluir'] = $sessao_excluir_id;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn() > 0;
}

// ---- Helpers privados ----

function _buscar_bloqueios(PDO $pdo, int $psicologa_id, string $di, string $df): array {
    $stmt = $pdo->prepare(
        "SELECT inicio, fim FROM bloqueios
         WHERE (psicologa_id = ? OR psicologa_id IS NULL)
           AND inicio < ? AND fim > ?"
    );
    $stmt->execute([$psicologa_id, $df . ' 23:59:59', $di . ' 00:00:00']);
    return $stmt->fetchAll();
}

function _buscar_sessoes_ocupadas(PDO $pdo, int $psicologa_id, string $di, string $df, int $intervalo): array {
    $stmt = $pdo->prepare(
        "SELECT inicio, DATE_ADD(fim, INTERVAL ? MINUTE) AS fim
         FROM sessoes
         WHERE psicologa_id = ?
           AND status NOT IN ('cancelada_paciente','cancelada_clinica')
           AND inicio < ?
           AND fim > ?"
    );
    $stmt->execute([$intervalo, $psicologa_id, $df . ' 23:59:59', $di . ' 00:00:00']);
    return $stmt->fetchAll();
}

function _buscar_salas_ativas(PDO $pdo): array {
    $stmt = $pdo->query('SELECT id FROM salas WHERE ativo = 1');
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function _tem_conflito(DateTime $inicio, DateTime $fim, array $bloqueios, array $sessoes): bool {
    foreach (array_merge($bloqueios, $sessoes) as $b) {
        $b_inicio = new DateTime($b['inicio']);
        $b_fim    = new DateTime($b['fim']);
        if ($inicio < $b_fim && $fim > $b_inicio) return true;
    }
    return false;
}

function _sala_livre(PDO $pdo, array $salas, DateTime $inicio, DateTime $fim, int $intervalo, string $di, string $df): ?int {
    $fim_com_intervalo = clone $fim;
    $fim_com_intervalo->modify("+{$intervalo} minutes");

    foreach ($salas as $sala_id) {
        // Verificar bloqueio de sala
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM bloqueios
             WHERE sala_id = ? AND inicio < ? AND fim > ?"
        );
        $stmt->execute([$sala_id, $fim_com_intervalo->format('Y-m-d H:i:s'), $inicio->format('Y-m-d H:i:s')]);
        if ((int)$stmt->fetchColumn() > 0) continue;

        // Verificar sessão na sala
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM sessoes
             WHERE sala_id = ?
               AND status NOT IN ('cancelada_paciente','cancelada_clinica')
               AND inicio < ?
               AND fim > ?"
        );
        $stmt->execute([$sala_id, $fim_com_intervalo->format('Y-m-d H:i:s'), $inicio->format('Y-m-d H:i:s')]);
        if ((int)$stmt->fetchColumn() === 0) return $sala_id;
    }
    return null;
}

function _config(string $chave, mixed $default = null, ?int $clinica_id = null): mixed {
    static $cache = [];
    $key = $chave . ':' . ($clinica_id ?? 'null');
    if (!isset($cache[$key])) {
        $pdo = db();
        if ($clinica_id !== null) {
            $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ? AND clinica_id = ?');
            $stmt->execute([$chave, $clinica_id]);
        } else {
            $stmt = $pdo->prepare('SELECT valor FROM configuracoes WHERE chave = ?');
            $stmt->execute([$chave]);
        }
        $row = $stmt->fetch();
        $cache[$key] = $row ? $row['valor'] : $default;
    }
    return $cache[$key];
}
