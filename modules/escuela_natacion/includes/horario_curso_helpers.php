<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/horario_curso_helpers.php
// Utilidades de la vista «Horario curso» (natacion_horario_curso) y de sus acciones
// (course_add_student, course_remove_student, course_move_student, course_slot_delta,
// course_teacher_hours y teacher_absence). Prefijo swim_hc_. Sin salida.

declare(strict_types=1);

if (defined('SWIM_HC_HELPERS_LOADED')) {
    return;
}
define('SWIM_HC_HELPERS_LOADED', 1);

if (!function_exists('swim_hc_post')) {
    /** Valor escalar del POST recortado ('' si no viene). */
    function swim_hc_post(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return is_scalar($v) ? trim((string) $v) : '';
    }
}

if (!function_exists('swim_hc_post_int')) {
    function swim_hc_post_int(string $key): int
    {
        $v = swim_hc_post($key);
        return preg_match('/^\d{1,10}$/', $v) === 1 ? (int) $v : 0;
    }
}

if (!function_exists('swim_hc_default_from')) {
    /** Fecha por defecto de altas y bajas: max(hoy, inicio del periodo). */
    function swim_hc_default_from(array $period): string
    {
        return max(swim_today(), (string) $period['starts_on']);
    }
}

if (!function_exists('swim_hc_date_in_period')) {
    /**
     * Fecha de alta/baja validada dentro del periodo. '' ⇒ valor por defecto.
     * @return array{0:?string,1:?string} [fecha, error]
     */
    function swim_hc_date_in_period(array $period, string $raw, string $label = 'La fecha'): array
    {
        if ($raw === '') {
            return [swim_hc_default_from($period), null];
        }
        $date = swim_valid_date($raw);
        if ($date === null) {
            return [null, $label . ' no es válida.'];
        }
        if ($date < (string) $period['starts_on'] || $date > (string) $period['ends_on']) {
            return [null, $label . ' debe estar dentro del periodo (' . swim_hc_fmt_date((string) $period['starts_on']) . ' – ' . swim_hc_fmt_date((string) $period['ends_on']) . ').'];
        }
        return [$date, null];
    }
}

if (!function_exists('swim_hc_fmt_date')) {
    function swim_hc_fmt_date(string $date): string
    {
        $ts = strtotime($date);
        return $ts ? date('d/m/Y', $ts) : $date;
    }
}

if (!function_exists('swim_hc_day_date')) {
    /**
     * Fecha concreta de un día de la semana del periodo a partir de la fecha de referencia:
     * la primera que cae en ese día desde $ref; si se sale del periodo, la última anterior.
     */
    function swim_hc_day_date(array $period, string $day, string $ref): string
    {
        $letters = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];
        $target = array_search($day, $letters, true);
        $ts = strtotime($ref) ?: time();
        if ($target === false) {
            return date('Y-m-d', $ts);
        }
        $n = (int) date('N', $ts);
        $diff = ((int) $target - $n + 7) % 7;
        $date = date('Y-m-d', strtotime(date('Y-m-d', $ts) . ' +' . $diff . ' day'));
        if ($date > (string) $period['ends_on']) {
            $date = date('Y-m-d', strtotime($date . ' -7 day'));
        }
        if ($date < (string) $period['starts_on']) {
            $date = date('Y-m-d', strtotime($date . ' +7 day'));
        }
        return $date;
    }
}

if (!function_exists('swim_hc_slot')) {
    /** Franja del horario curso (fila) si pertenece al periodo. */
    function swim_hc_slot(PDO $pdo, int $periodId, int $slotId): ?array
    {
        if ($slotId <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM mod_swim_course_slots WHERE id = :id AND period_id = :p');
        $st->execute([':id' => $slotId, ':p' => $periodId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('swim_hc_teacher_name')) {
    function swim_hc_teacher_name(PDO $pdo, int $userId): string
    {
        $st = $pdo->prepare('SELECT name FROM users WHERE id = :id');
        $st->execute([':id' => $userId]);
        $name = trim((string) ($st->fetchColumn() ?: ''));
        return $name !== '' ? $name : ('Profesor #' . $userId);
    }
}

if (!function_exists('swim_hc_student_name')) {
    function swim_hc_student_name(PDO $pdo, int $studentId): ?string
    {
        $st = $pdo->prepare('SELECT first_name, last_name FROM mod_swim_students WHERE id = :id');
        $st->execute([':id' => $studentId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ? trim((string) $row['first_name'] . ' ' . (string) $row['last_name']) : null;
    }
}

if (!function_exists('swim_hc_in_slot')) {
    /** ¿Tiene el alumno un alta en la franja vigente en $date o que empieza después? */
    function swim_hc_in_slot(PDO $pdo, int $slotId, int $studentId, string $date): bool
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students WHERE slot_id = :s AND student_id = :st AND (valid_until IS NULL OR valid_until >= :d)');
        $st->execute([':s' => $slotId, ':st' => $studentId, ':d' => $date]);
        return (int) $st->fetchColumn() > 0;
    }
}

if (!function_exists('swim_hc_same_day_slot')) {
    /**
     * Otra franja del mismo periodo y día en la que el alumno sigue de alta en $date o después
     * (un alumno solo tiene una clase por día). Devuelve teacher_name y start_time o null.
     */
    function swim_hc_same_day_slot(PDO $pdo, int $periodId, int $studentId, string $day, string $date, int $excludeSlotId = 0): ?array
    {
        $st = $pdo->prepare('SELECT cs.id, cs.teacher_user_id, cs.start_time FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE ss.student_id = :st AND cs.period_id = :p AND cs.day = :d AND cs.id <> :ex AND (ss.valid_until IS NULL OR ss.valid_until >= :vf) ORDER BY ss.valid_from LIMIT 1');
        $st->execute([':st' => $studentId, ':p' => $periodId, ':d' => $day, ':ex' => $excludeSlotId, ':vf' => $date]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return ['slot_id' => (int) $row['id'], 'teacher_name' => swim_hc_teacher_name($pdo, (int) $row['teacher_user_id']), 'start_time' => (string) $row['start_time']];
    }
}

if (!function_exists('swim_hc_placements')) {
    /**
     * Asignaciones vigentes del periodo por alumno: para cada día se usa su fecha concreta
     * de la semana de referencia. @return array<int, list<array{day:string,slot_id:int,teacher_user_id:int,start_time:string,end_time:string}>>
     */
    function swim_hc_placements(PDO $pdo, array $period, string $ref): array
    {
        $out = [];
        $dates = [];
        foreach ($period['weekdays_list'] as $d) {
            $dates[$d] = swim_hc_day_date($period, $d, $ref);
        }
        $st = $pdo->prepare('SELECT ss.student_id, ss.valid_from, ss.valid_until, cs.id AS slot_id, cs.day, cs.teacher_user_id, cs.start_time, cs.end_time FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND (ss.valid_until IS NULL OR ss.valid_until >= :d) ORDER BY cs.start_time');
        $st->execute([':p' => $period['id'], ':d' => $ref]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $day = (string) $row['day'];
            $date = $dates[$day] ?? null;
            if ($date === null || (string) $row['valid_from'] > $date || ($row['valid_until'] !== null && (string) $row['valid_until'] < $date)) {
                continue;
            }
            $out[(int) $row['student_id']][] = [
                'day' => $day,
                'slot_id' => (int) $row['slot_id'],
                'teacher_user_id' => (int) $row['teacher_user_id'],
                'start_time' => (string) $row['start_time'],
                'end_time' => (string) $row['end_time'],
            ];
        }
        $order = array_flip(array_keys(swim_days()));
        foreach ($out as &$list) {
            usort($list, static fn($a, $b) => [$order[$a['day']] ?? 9, $a['start_time']] <=> [$order[$b['day']] ?? 9, $b['start_time']]);
        }
        unset($list);
        return $out;
    }
}

if (!function_exists('swim_hc_requested_days')) {
    /** Días solicitados por el alumno en el periodo (bandeja del cribado o ficha). @return list<string> */
    function swim_hc_requested_days(PDO $pdo, array $period, int $studentId): array
    {
        $st = $pdo->prepare('SELECT requested_days FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
        $st->execute([':p' => $period['id'], ':s' => $studentId]);
        $raw = $st->fetchColumn();
        if ($raw === false || trim((string) $raw) === '') {
            $s2 = $pdo->prepare('SELECT requested_days_json FROM mod_swim_students WHERE id = :id');
            $s2->execute([':id' => $studentId]);
            $json = swim_json_decode((string) ($s2->fetchColumn() ?: ''), []);
            $raw = is_array($json) ? implode('', array_map('strval', $json)) : '';
        }
        return array_values(array_intersect(swim_parse_days((string) $raw), $period['weekdays_list']));
    }
}

if (!function_exists('swim_hc_notices')) {
    /**
     * Avisos tras colocar a un alumno: otros días solicitados sin asignar y dónde están sus vinculados.
     * @return list<string>
     */
    function swim_hc_notices(PDO $pdo, array $period, int $studentId, string $day, string $date): array
    {
        $days = swim_days();
        $notices = [];
        $brief = swim_students_brief($pdo, [$studentId])[$studentId] ?? null;
        if (!$brief) {
            return [];
        }
        $placements = swim_hc_placements($pdo, $period, $date);
        $mine = array_map(static fn($p) => $p['day'], $placements[$studentId] ?? []);
        $mine[] = $day;
        $missing = array_values(array_diff(swim_hc_requested_days($pdo, $period, $studentId), $mine));
        if ($missing !== []) {
            $names = array_map(static fn($d) => $days[$d] ?? $d, $missing);
            $last = array_pop($names);
            $list = $names ? implode(', ', $names) . ' y ' . $last : $last;
            $notices[] = $brief['first_name'] . ' también solicitó ' . $list . '. Recuerda asignar ' . (count($missing) > 1 ? 'esos días.' : 'ese día.');
        }
        $linkIds = array_values(array_unique(array_map(static fn($l) => (int) $l['id'], $brief['links'])));
        if ($linkIds !== []) {
            $linked = swim_students_brief($pdo, $linkIds);
            $teacherNames = [];
            foreach ($linkIds as $lid) {
                if (!isset($linked[$lid])) {
                    continue;
                }
                $where = [];
                foreach ($placements[$lid] ?? [] as $p) {
                    $tid = $p['teacher_user_id'];
                    $teacherNames[$tid] ??= swim_hc_teacher_name($pdo, $tid);
                    $where[] = mb_substr($days[$p['day']] ?? $p['day'], 0, 3, 'UTF-8') . ' ' . $p['start_time'] . ' con ' . $teacherNames[$tid];
                }
                $notices[] = 'Vinculado: ' . $linked[$lid]['name'] . ($where !== [] ? ' está en ' . implode(', ', $where) . '.' : ' aún no tiene clase asignada.');
            }
        }
        return $notices;
    }
}

if (!function_exists('swim_hc_absences_on')) {
    /**
     * Ausencias temporales que cubren una fecha, por profesor.
     * @param list<int> $userIds
     * @return array<int, array{id:int,date_from:string,date_to:string,reason:string}>
     */
    function swim_hc_absences_on(PDO $pdo, array $userIds, string $date): array
    {
        $userIds = array_values(array_filter(array_map('intval', $userIds)));
        if ($userIds === []) {
            return [];
        }
        $in = implode(',', $userIds);
        $st = $pdo->prepare("SELECT id, user_id, date_from, date_to, reason FROM mod_swim_teacher_absences WHERE user_id IN ($in) AND date_from <= :d1 AND date_to >= :d2 ORDER BY date_from");
        $st->execute([':d1' => $date, ':d2' => $date]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['user_id']] ??= ['id' => (int) $row['id'], 'date_from' => (string) $row['date_from'], 'date_to' => (string) $row['date_to'], 'reason' => (string) ($row['reason'] ?? '')];
        }
        return $out;
    }
}

if (!function_exists('swim_hc_future_mix')) {
    /**
     * swim_place_student solo mira la ocupación en la fecha de alta: si la franja tiene altas
     * futuras de otra categoría, se mezclarían. Devuelve el error o null.
     */
    function swim_hc_future_mix(PDO $pdo, array $period, int $slotId, int $studentId, string $validFrom): ?string
    {
        $cat = $pdo->prepare('SELECT category FROM mod_swim_students WHERE id = :id');
        $cat->execute([':id' => $studentId]);
        $code = (string) ($cat->fetchColumn() ?: '');
        $st = $pdo->prepare('SELECT DISTINCT s.category FROM mod_swim_slot_students ss INNER JOIN mod_swim_students s ON s.id = ss.student_id WHERE ss.slot_id = :sl AND ss.student_id <> :st AND (ss.valid_until IS NULL OR ss.valid_until >= :vf)');
        $st->execute([':sl' => $slotId, ':st' => $studentId, ':vf' => $validFrom]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $other) {
            if ((string) $other !== $code) {
                return 'La franja tiene altas de ' . swim_category_label(swim_categories($pdo, (int) $period['id']), (string) $other) . ': no se mezclan categorías.';
            }
        }
        return null;
    }
}

if (!function_exists('swim_hc_student_active')) {
    /** ¿Está el alumno activo (no dado de baja)? null si no existe. */
    function swim_hc_student_active(PDO $pdo, int $studentId): ?bool
    {
        $st = $pdo->prepare('SELECT is_active FROM mod_swim_students WHERE id = :id');
        $st->execute([':id' => $studentId]);
        $v = $st->fetchColumn();
        return $v === false ? null : (int) $v === 1;
    }
}

if (!function_exists('swim_hc_row_on')) {
    /** Fila de alta del alumno en la franja vigente en $date (o la primera que empieza después). */
    function swim_hc_row_on(PDO $pdo, int $slotId, int $studentId, string $date): ?array
    {
        $st = $pdo->prepare('SELECT id, valid_from, valid_until, source FROM mod_swim_slot_students WHERE slot_id = :s AND student_id = :st AND (valid_until IS NULL OR valid_until >= :d) ORDER BY valid_from, id LIMIT 1');
        $st->execute([':s' => $slotId, ':st' => $studentId, ':d' => $date]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('swim_hc_set_until')) {
    /** Fija la fecha de fin (baja programada) de la fila que empieza en $validFrom. */
    function swim_hc_set_until(PDO $pdo, int $slotId, int $studentId, string $validFrom, ?string $until): void
    {
        $pdo->prepare('UPDATE mod_swim_slot_students SET valid_until = :u WHERE slot_id = :s AND student_id = :st AND valid_from = :vf')
            ->execute([':u' => $until, ':s' => $slotId, ':st' => $studentId, ':vf' => $validFrom]);
    }
}

if (!function_exists('swim_hc_sibling_notice')) {
    /**
     * Aviso del prototipo al mover a un alumno con hermanos o vinculados colocados:
     * «👫 Hermano/a ubicado en: Rafa/Lun, Ana/Mié». null si ningún vinculado tiene clase.
     */
    function swim_hc_sibling_notice(PDO $pdo, array $period, int $studentId, string $date): ?string
    {
        $brief = swim_students_brief($pdo, [$studentId])[$studentId] ?? null;
        if (!$brief || $brief['links'] === []) {
            return null;
        }
        $short = ['L' => 'Lun', 'M' => 'Mar', 'X' => 'Mié', 'J' => 'Jue', 'V' => 'Vie', 'S' => 'Sáb'];
        $placements = swim_hc_placements($pdo, $period, $date);
        $names = [];
        $where = [];
        foreach ($brief['links'] as $l) {
            foreach ($placements[(int) $l['id']] ?? [] as $p) {
                $tid = (int) $p['teacher_user_id'];
                $names[$tid] ??= swim_hc_teacher_name($pdo, $tid);
                $where[] = $names[$tid] . '/' . ($short[$p['day']] ?? $p['day']);
            }
        }
        $where = array_values(array_unique($where));
        return $where === [] ? null : '👫 Hermano/a ubicado en: ' . implode(', ', $where);
    }
}

if (!function_exists('swim_hc_day_short')) {
    function swim_hc_day_short(string $day): string
    {
        return ['L' => 'Lun', 'M' => 'Mar', 'X' => 'Mié', 'J' => 'Jue', 'V' => 'Vie', 'S' => 'Sáb'][$day] ?? $day;
    }
}
