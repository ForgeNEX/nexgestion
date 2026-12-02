<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/alertas_helpers.php
// Regla ÚNICA de alerta de asistencia por alumno (Panel General, Gestión del Curso y Asistencia).
// Prefijo propio swim_al_. La firma de swim_al_alerts() es un contrato compartido: no cambiarla.

declare(strict_types=1);

if (!function_exists('swim_al_alerts')) {
    /**
     * Alertas de asistencia del periodo: [student_id => motivo]. Un solo motivo por alumno, por
     * prioridad:
     *   1. «N faltas sin justificar (30 días)»  → 3 o más marcas 'ausente' en los 30 días previos.
     *   2. «Retrasos recurrentes»               → 3 o más marcas 'retraso' en los 30 días previos.
     *   3. «Ausencia avisada hoy»               → marca 'avisada' con fecha de hoy.
     * Solo cuentan las marcas habituales (is_extra = 0) de franjas del periodo indicado; con
     * $periodId null cuentan todas. Nunca lanza: ante un error devuelve [] y lo registra.
     *
     * @return array<int,string>
     */
    function swim_al_alerts(PDO $pdo, ?int $periodId, string $today): array
    {
        $ts = strtotime($today);
        if ($ts === false) {
            return [];
        }
        $today = date('Y-m-d', $ts);
        $from = date('Y-m-d', strtotime($today . ' -30 days'));
        $join = '';
        $params = [':f' => $from, ':t' => $today, ':h' => $today];
        if ($periodId !== null && $periodId > 0) {
            $join = ' INNER JOIN mod_swim_course_slots cs ON cs.id = m.slot_id AND cs.period_id = :p';
            $params[':p'] = $periodId;
        }
        $out = [];
        try {
            $sql = 'SELECT m.student_id,'
                . " SUM(CASE WHEN m.status = 'ausente' AND m.mark_date >= :f AND m.mark_date <= :t THEN 1 ELSE 0 END) AS ausentes,"
                . " SUM(CASE WHEN m.status = 'retraso' AND m.mark_date >= :f2 AND m.mark_date <= :t2 THEN 1 ELSE 0 END) AS retrasos,"
                . " SUM(CASE WHEN m.status = 'avisada' AND m.mark_date = :h THEN 1 ELSE 0 END) AS avisadas"
                . ' FROM mod_swim_daily_marks m' . $join
                . ' WHERE m.is_extra = 0 AND m.mark_date >= :f3 AND m.mark_date <= :h2'
                . ' GROUP BY m.student_id';
            $params[':f2'] = $from;
            $params[':t2'] = $today;
            $params[':f3'] = $from;
            $params[':h2'] = $today;
            $st = $pdo->prepare($sql);
            $st->execute($params);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $sid = (int) $r['student_id'];
                $aus = (int) $r['ausentes'];
                if ($aus >= 3) {
                    $out[$sid] = $aus . ' faltas sin justificar (30 días)';
                } elseif ((int) $r['retrasos'] >= 3) {
                    $out[$sid] = 'Retrasos recurrentes';
                } elseif ((int) $r['avisadas'] > 0) {
                    $out[$sid] = 'Ausencia avisada hoy';
                }
            }
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_al_alerts: ' . $e->getMessage());
            return [];
        }
        return $out;
    }
}
