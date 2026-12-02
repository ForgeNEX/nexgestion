<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/asistencia_helpers.php
// Utilidades de la vista «Control de asistencia» (natacion_asistencia) y sus acciones.
// Prefijo swim_as_. Sin salida. Requiere includes/playoff.php.

declare(strict_types=1);

require_once __DIR__ . '/playoff.php';

if (!function_exists('swim_as_pdo')) {
    /** PDO del ámbito del core (las acciones no siempre lo heredan). */
    function swim_as_pdo(mixed $candidate = null): ?PDO
    {
        if ($candidate instanceof PDO) {
            return $candidate;
        }
        return ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null;
    }
}

if (!function_exists('swim_as_period')) {
    /** Periodo de trabajo: ?period_id / POST period_id, o el vigente hoy, o el seleccionado por defecto. */
    function swim_as_period(PDO $pdo): ?array
    {
        $requested = (int) ($_GET['period_id'] ?? $_POST['period_id'] ?? 0);
        if ($requested > 0 && ($p = swim_period($pdo, $requested))) {
            return $p;
        }
        return swim_period_for_date($pdo, swim_today()) ?? swim_selected_period($pdo);
    }
}

if (!function_exists('swim_as_period_student_ids')) {
    /** Alumnos activos inscritos en el periodo (sin bajas). @return list<int> */
    function swim_as_period_student_ids(PDO $pdo, int $periodId): array
    {
        $st = $pdo->prepare("SELECT ps.student_id FROM mod_swim_period_students ps INNER JOIN mod_swim_students s ON s.id = ps.student_id WHERE ps.period_id = :p AND ps.status <> 'baja' AND s.is_active = 1 ORDER BY s.first_name, s.last_name, s.id");
        $st->execute([':p' => $periodId]);
        return array_values(array_unique(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }
}

if (!function_exists('swim_as_student_slots')) {
    /**
     * Franjas vigentes de cada alumno en el periodo para una fecha.
     * @return array<int, list<array{slot_id:int,day:string,start_time:string,end_time:string,teacher_user_id:int,category_code:?string}>>
     */
    function swim_as_student_slots(PDO $pdo, int $periodId, string $date): array
    {
        $st = $pdo->prepare('SELECT ss.student_id, cs.id AS slot_id, cs.day, cs.start_time, cs.end_time, cs.teacher_user_id, cs.category_code FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND ss.valid_from <= :d1 AND (ss.valid_until IS NULL OR ss.valid_until >= :d2) ORDER BY cs.start_time');
        $st->execute([':p' => $periodId, ':d1' => $date, ':d2' => $date]);
        $order = array_flip(array_keys(swim_days()));
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['student_id']][] = [
                'slot_id' => (int) $row['slot_id'],
                'day' => (string) $row['day'],
                'start_time' => substr((string) $row['start_time'], 0, 5),
                'end_time' => substr((string) $row['end_time'], 0, 5),
                'teacher_user_id' => (int) $row['teacher_user_id'],
                'category_code' => $row['category_code'] !== null ? (string) $row['category_code'] : null,
            ];
        }
        foreach ($out as &$list) {
            usort($list, static fn($a, $b) => [$order[$a['day']] ?? 9, $a['start_time']] <=> [$order[$b['day']] ?? 9, $b['start_time']]);
        }
        unset($list);
        return $out;
    }
}

if (!function_exists('swim_as_schedule_label')) {
    /** «Lunes y Miércoles 17:40» o «Lunes 17:40, Miércoles 18:20». */
    function swim_as_schedule_label(array $slots): string
    {
        if ($slots === []) {
            return 'Sin franja asignada';
        }
        $days = swim_days();
        $times = array_values(array_unique(array_map(static fn($s) => $s['start_time'], $slots)));
        $names = array_values(array_unique(array_map(static fn($s) => $days[$s['day']] ?? $s['day'], $slots)));
        $join = static function (array $parts): string {
            if (count($parts) <= 1) {
                return (string) ($parts[0] ?? '');
            }
            $last = array_pop($parts);
            return implode(', ', $parts) . ' y ' . $last;
        };
        if (count($times) === 1) {
            return $join($names) . ' ' . $times[0];
        }
        return implode(', ', array_map(static fn($s) => ($days[$s['day']] ?? $s['day']) . ' ' . $s['start_time'], $slots));
    }
}

if (!function_exists('swim_as_mark_stats')) {
    /**
     * Recuento de marcas por alumno y estado en el periodo (hasta hoy).
     * @return array<int, array<string,int>>
     */
    function swim_as_mark_stats(PDO $pdo, int $periodId, string $until, ?string $from = null): array
    {
        $sql = 'SELECT m.student_id, m.status, COUNT(*) AS n FROM mod_swim_daily_marks m INNER JOIN mod_swim_course_slots cs ON cs.id = m.slot_id WHERE cs.period_id = :p AND m.mark_date <= :d';
        $params = [':p' => $periodId, ':d' => $until];
        if ($from !== null) {
            $sql .= ' AND m.mark_date >= :f';
            $params[':f'] = $from;
        }
        $st = $pdo->prepare($sql . ' GROUP BY m.student_id, m.status');
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['student_id']][(string) $row['status']] = (int) $row['n'];
        }
        return $out;
    }
}

if (!function_exists('swim_as_followups')) {
    /** @return array<int, array{called:bool,called_at:?string,notes:string}> */
    function swim_as_followups(PDO $pdo, int $periodId): array
    {
        $st = $pdo->prepare('SELECT student_id, called, called_at, notes FROM mod_swim_followups WHERE period_id = :p');
        $st->execute([':p' => $periodId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['student_id']] = ['called' => (int) $row['called'] === 1, 'called_at' => $row['called_at'] ?: null, 'notes' => (string) ($row['notes'] ?? '')];
        }
        return $out;
    }
}

if (!function_exists('swim_as_find_student_by_code')) {
    /** Busca un alumno activo por su código STU (o por el id implícito STU-(1000+id) si no tiene código guardado). */
    function swim_as_find_student_by_code(PDO $pdo, string $code): ?array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return null;
        }
        // Número suelto (1007) → STU-1007; «stu-1007», «STU 1007» o «STU1007» → STU-1007.
        if (preg_match('/^(\d{3,})$/', $code, $n) === 1) {
            $code = 'STU-' . $n[1];
        } elseif (preg_match('/^STU[\s_-]*(\d{3,})$/', $code, $n) === 1) {
            $code = 'STU-' . $n[1];
        }
        $st = $pdo->prepare('SELECT id, first_name, last_name, is_active FROM mod_swim_students WHERE UPPER(student_code) = :c ORDER BY is_active DESC, id LIMIT 1');
        $st->execute([':c' => $code]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row && preg_match('/^STU-(\d{4,})$/', $code, $m) === 1) {
            $id = (int) $m[1] - 1000;
            if ($id > 0) {
                $st = $pdo->prepare("SELECT id, first_name, last_name, is_active FROM mod_swim_students WHERE id = :id AND (student_code IS NULL OR student_code = '')");
                $st->execute([':id' => $id]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
            }
        }
        return $row ?: null;
    }
}

if (!function_exists('swim_as_alerts')) {
    /**
     * Alertas de asistencia del periodo: [student_id => motivo].
     * Usa swim_al_alerts() del Panel si existe; si no, respaldo propio: 3 o más faltas sin llamar,
     * o ausencia sin avisar en la última clase registrada.
     * @return array<int,string>
     */
    function swim_as_alerts(PDO $pdo, int $periodId, string $today): array
    {
        foreach (['alertas_helpers.php', 'panel_helpers.php'] as $f) {
            if (!function_exists('swim_al_alerts') && is_file(__DIR__ . '/' . $f)) {
                require_once __DIR__ . '/' . $f;
            }
        }
        if (function_exists('swim_al_alerts')) {
            try {
                $out = [];
                foreach ((array) swim_al_alerts($pdo, $periodId, $today) as $sid => $why) {
                    $out[(int) $sid] = is_array($why) ? (string) ($why['reason'] ?? $why['motivo'] ?? reset($why)) : (string) $why;
                }
                return $out;
            } catch (Throwable $e) {
                error_log('escuela_natacion swim_al_alerts: ' . $e->getMessage());
            }
        }
        $out = [];
        $stats = swim_as_mark_stats($pdo, $periodId, $today);
        $follow = swim_as_followups($pdo, $periodId);
        foreach ($stats as $sid => $st) {
            $n = (int) ($st['ausente'] ?? 0);
            if ($n >= 3 && empty($follow[$sid]['called'])) {
                $out[$sid] = $n . ' faltas sin justificar · pendiente de llamada';
            }
        }
        // Última marca de cada alumno = ausente (sin aviso) → alerta aunque no llegue a 3.
        $st = $pdo->prepare('SELECT m.student_id, m.status, m.mark_date FROM mod_swim_daily_marks m INNER JOIN mod_swim_course_slots cs ON cs.id = m.slot_id WHERE cs.period_id = :p AND m.mark_date <= :d AND m.status IN (\'presente\',\'retraso\',\'ausente\',\'justificado\',\'avisada\') ORDER BY m.mark_date, m.id');
        $st->execute([':p' => $periodId, ':d' => $today]);
        $last = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $last[(int) $r['student_id']] = $r;
        }
        foreach ($last as $sid => $r) {
            if (!isset($out[$sid]) && $r['status'] === 'ausente') {
                $out[$sid] = 'Ausencia no notificada el ' . date('d/m', strtotime((string) $r['mark_date']));
            }
        }
        return $out;
    }
}
