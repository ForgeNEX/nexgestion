<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/lista_espera_helpers.php
// Lista de Espera (prototipo Loom «Escuela del Agua OS»): cola inteligente de alumnos del periodo
// pendientes o excedentes sin franja vigente en el horario curso, búsqueda de cupo compatible
// (día pedido, categoría, especialidad del profesor y plazas libres) y cobertura de días.
// Funciones con prefijo swim_le_; no emiten salida.

declare(strict_types=1);

require_once __DIR__ . '/playoff.php';

if (!function_exists('swim_le_post')) {
    function swim_le_post(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return is_scalar($v) ? trim((string) $v) : '';
    }
}

if (!function_exists('swim_le_post_int')) {
    function swim_le_post_int(string $key): int
    {
        $v = swim_le_post($key);
        return preg_match('/^\d{1,10}$/', $v) === 1 ? (int) $v : 0;
    }
}

if (!function_exists('swim_le_fmt_date')) {
    function swim_le_fmt_date(string $date): string
    {
        $ts = strtotime($date);
        return $ts ? date('d/m/Y', $ts) : $date;
    }
}

if (!function_exists('swim_le_default_from')) {
    /** Fecha de alta por defecto: hoy o el inicio del periodo si aún no ha empezado. */
    function swim_le_default_from(array $period): string
    {
        return max(swim_today(), (string) $period['starts_on']);
    }
}

if (!function_exists('swim_le_valid_from')) {
    /** @return array{0:?string,1:?string} [fecha, error] */
    function swim_le_valid_from(array $period, string $raw): array
    {
        if ($raw === '') {
            return [swim_le_default_from($period), null];
        }
        $date = swim_valid_date($raw);
        if ($date === null) {
            return [null, 'La fecha de alta no es válida.'];
        }
        if ($date < (string) $period['starts_on'] || $date > (string) $period['ends_on']) {
            return [null, 'La fecha de alta debe estar dentro del periodo (' . swim_le_fmt_date((string) $period['starts_on']) . ' – ' . swim_le_fmt_date((string) $period['ends_on']) . ').'];
        }
        return [$date, null];
    }
}

if (!function_exists('swim_le_wait_days')) {
    /** Días de espera = hoy − fecha de alta en el periodo. */
    function swim_le_wait_days(?string $createdAt): int
    {
        $ts = strtotime(substr((string) $createdAt, 0, 10));
        $today = strtotime(swim_today());
        if ($ts === false || $today === false) {
            return 0;
        }
        return max(0, (int) floor(($today - $ts) / 86400));
    }
}

if (!function_exists('swim_le_phone')) {
    /** Teléfono legible: 9 cifras españolas → «+34 686 831 730»; el resto tal cual. */
    function swim_le_phone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '34')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 9 && preg_match('/^[6789]/', $digits) === 1) {
            return '+34 ' . substr($digits, 0, 3) . ' ' . substr($digits, 3, 3) . ' ' . substr($digits, 6);
        }
        return trim($raw);
    }
}

if (!function_exists('swim_le_wait_tone')) {
    /** verde < 7 · ámbar 7-13 · rojo ≥ 14 */
    function swim_le_wait_tone(int $days): string
    {
        return $days >= 14 ? 'red' : ($days >= 7 ? 'amber' : 'green');
    }
}

if (!function_exists('swim_le_covered_days')) {
    /**
     * Días del periodo en que cada alumno ya tiene franja vigente (desde $date en adelante) en el horario curso.
     * @param list<int>|null $studentIds null = todos
     * @return array<int, array<string, array{slot_id:int,teacher_user_id:int,start_time:string}>>
     */
    function swim_le_covered_days(PDO $pdo, int $periodId, string $date, ?array $studentIds = null): array
    {
        $sql = 'SELECT ss.student_id, cs.id AS slot_id, cs.day, cs.teacher_user_id, cs.start_time FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND (ss.valid_until IS NULL OR ss.valid_until >= :d)';
        if ($studentIds !== null) {
            $ids = array_values(array_filter(array_map('intval', $studentIds), static fn($v) => $v > 0));
            if ($ids === []) {
                return [];
            }
            $sql .= ' AND ss.student_id IN (' . implode(',', $ids) . ')';
        }
        $st = $pdo->prepare($sql . ' ORDER BY ss.valid_from');
        $st->execute([':p' => $periodId, ':d' => $date]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $sid = (int) $row['student_id'];
            $day = (string) $row['day'];
            if (!isset($out[$sid][$day])) {
                $out[$sid][$day] = ['slot_id' => (int) $row['slot_id'], 'teacher_user_id' => (int) $row['teacher_user_id'], 'start_time' => substr((string) $row['start_time'], 0, 5)];
            }
        }
        return $out;
    }
}

if (!function_exists('swim_le_requested_days')) {
    /** Días pedidos dentro de los días lectivos del periodo. @return list<string> */
    function swim_le_requested_days(array $period, string $raw): array
    {
        return array_values(array_intersect(swim_parse_days($raw), $period['weekdays_list']));
    }
}

if (!function_exists('swim_le_queue')) {
    /**
     * Cola del periodo: inscripciones 'pendiente' o 'excedente' con algún día pedido sin franja vigente.
     * @return list<array<string,mixed>> ordenada por espera descendente
     */
    function swim_le_queue(PDO $pdo, array $period, bool $sensitive): array
    {
        $st = $pdo->prepare("SELECT student_id, requested_days, requested_time_start, requested_time_end, status, reject_reason, source, created_at FROM mod_swim_period_students WHERE period_id = :p AND status IN ('pendiente', 'excedente')");
        $st->execute([':p' => $period['id']]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn($r) => (int) $r['student_id'], $rows);
        $covered = swim_le_covered_days($pdo, (int) $period['id'], swim_reference_date($period), $ids);
        $brief = swim_students_brief($pdo, $ids, $sensitive);
        $out = [];
        foreach ($rows as $row) {
            $sid = (int) $row['student_id'];
            $student = $brief[$sid] ?? null;
            if (!$student || !$student['is_active']) {
                continue;
            }
            $days = swim_le_requested_days($period, (string) $row['requested_days']);
            $have = $covered[$sid] ?? [];
            $pending = array_values(array_diff($days, array_keys($have)));
            if ($days === [] ? $have !== [] : $pending === []) {
                continue; // ya tiene franja vigente en todos sus días
            }
            $phone = '';
            if ($sensitive) {
                foreach ($student['contacts'] as $c) {
                    if ($c['phone'] !== '') {
                        $phone = swim_le_phone($c['phone']);
                        break;
                    }
                }
            }
            $wait = swim_le_wait_days((string) $row['created_at']);
            $out[] = [
                'id' => $sid,
                'name' => $student['name'],
                'code' => $student['code'],
                'category' => $student['category'],
                'age' => $student['age_label'],
                'phone' => $phone,
                'has_special_need' => $student['has_special_need'],
                'special_need' => $student['special_need'],
                'days' => $days,
                'pending' => $pending,
                'covered' => array_map(static fn($c) => $c['start_time'], $have),
                'time' => swim_valid_time((string) ($row['requested_time_start'] ?? '')) ?? '',
                'time_end' => swim_valid_time((string) ($row['requested_time_end'] ?? '')) ?? '',
                'status' => (string) $row['status'],
                'reason' => (string) ($row['reject_reason'] ?? ''),
                'since' => substr((string) $row['created_at'], 0, 10),
                'wait' => $wait,
                'tone' => swim_le_wait_tone($wait),
            ];
        }
        usort($out, static fn($a, $b) => [$b['wait'], $a['since'], $a['name']] <=> [$a['wait'], $b['since'], $b['name']]);
        return $out;
    }
}

if (!function_exists('swim_le_first_date_for_day')) {
    /** Primera fecha >= $from que cae en $day (L..S). */
    function swim_le_first_date_for_day(string $from, string $day): string
    {
        $ts = strtotime($from);
        for ($i = 0; $i < 7; $i++) {
            $d = date('Y-m-d', strtotime('+' . $i . ' day', $ts));
            if (swim_day_letter_for_date($d) === $day) {
                return $d;
            }
        }
        return $from;
    }
}

if (!function_exists('swim_le_find_spots')) {
    /**
     * Franjas del horario curso compatibles para un alumno de la cola.
     * @return array{student:array,days:list<array<string,mixed>>,total:int,requested:list<string>,covered:list<string>}
     */
    function swim_le_find_spots(PDO $pdo, array $period, int $studentId, string $validFrom, int $perDay = 6): array
    {
        $pid = (int) $period['id'];
        $dayNames = swim_days();
        $ps = $pdo->prepare('SELECT requested_days, requested_time_start, status FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
        $ps->execute([':p' => $pid, ':s' => $studentId]);
        $enroll = $ps->fetch(PDO::FETCH_ASSOC) ?: ['requested_days' => '', 'requested_time_start' => null, 'status' => ''];
        $student = swim_students_brief($pdo, [$studentId])[$studentId] ?? null;
        if (!$student) {
            throw new RuntimeException('student');
        }
        $cat = (string) $student['category'];
        $categories = swim_categories($pdo, $pid);
        $requested = swim_le_requested_days($period, (string) $enroll['requested_days']);
        $covered = swim_le_covered_days($pdo, $pid, $validFrom, [$studentId])[$studentId] ?? [];
        $searchDays = $requested !== [] ? array_values(array_diff($requested, array_keys($covered))) : ($covered === [] ? $period['weekdays_list'] : []);
        $wantTime = swim_valid_time((string) ($enroll['requested_time_start'] ?? ''));
        $capacity = swim_slot_capacity($period, $categories, $cat);

        $teachers = [];
        foreach (swim_period_teachers($pdo, $pid) as $t) {
            $teachers[$t['user_id']] = $t;
        }
        $slots = [];
        if ($searchDays !== []) {
            $in = implode(',', array_map(static fn($d) => $pdo->quote($d), $searchDays));
            $st = $pdo->prepare("SELECT id, teacher_user_id, day, position, start_time, end_time, category_code FROM mod_swim_course_slots WHERE period_id = :p AND day IN ($in) ORDER BY day, teacher_user_id, position, id");
            $st->execute([':p' => $pid]);
            $slots = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        // Ocupación desde la fecha de alta (incluye altas futuras), como valida swim_place_student.
        $occ = [];
        if ($slots !== []) {
            $ids = implode(',', array_map(static fn($s) => (int) $s['id'], $slots));
            $st = $pdo->prepare("SELECT DISTINCT ss.slot_id, ss.student_id, s.category FROM mod_swim_slot_students ss INNER JOIN mod_swim_students s ON s.id = ss.student_id WHERE ss.slot_id IN ($ids) AND (ss.valid_until IS NULL OR ss.valid_until >= :vf)");
            $st->execute([':vf' => $validFrom]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $occ[(int) $r['slot_id']][(int) $r['student_id']] = (string) $r['category'];
            }
        }
        $absence = [];
        $byDay = array_fill_keys($searchDays, []);
        $wantMin = $wantTime !== null ? swim_minutes($wantTime) : null;
        foreach ($slots as $slot) {
            $tid = (int) $slot['teacher_user_id'];
            $day = (string) $slot['day'];
            $teacher = $teachers[$tid] ?? null;
            $cfg = $teacher['days'][$day] ?? null;
            if (!$teacher || !$cfg || !$cfg['is_active']) {
                continue;
            }
            if ($teacher['specialties'] !== [] && !in_array($cat, $teacher['specialties'], true)) {
                continue;
            }
            if (!empty($teacher['contract_until']) && (string) $teacher['contract_until'] < $validFrom) {
                continue;
            }
            $start = substr((string) $slot['start_time'], 0, 5);
            $end = substr((string) $slot['end_time'], 0, 5);
            if (swim_minutes($start) < swim_minutes($cfg['start_time']) || swim_minutes($end) > swim_minutes($cfg['end_time'])) {
                continue; // fuera de la jornada del profesor
            }
            $people = $occ[(int) $slot['id']] ?? [];
            if (isset($people[$studentId])) {
                continue;
            }
            $mixed = false;
            foreach ($people as $c) {
                if ($c !== $cat) {
                    $mixed = true;
                    break;
                }
            }
            if ($mixed) {
                continue;
            }
            $count = count($people);
            if ($count >= $capacity) {
                continue;
            }
            $firstDate = swim_le_first_date_for_day($validFrom, $day);
            $key = $tid . '|' . $firstDate;
            if (!isset($absence[$key])) {
                $absence[$key] = swim_teacher_absent_on($pdo, $tid, $firstDate);
            }
            $diff = $wantMin !== null ? abs(swim_minutes($start) - $wantMin) : 0;
            $byDay[$day][] = [
                'slot_id' => (int) $slot['id'],
                'day' => $day,
                'day_name' => $dayNames[$day] ?? $day,
                'start' => $start,
                'end' => $end,
                'teacher_id' => $tid,
                'teacher' => $teacher['name'],
                'initials' => $teacher['initials'],
                'color' => $teacher['color'],
                'occupied' => $count,
                'capacity' => $capacity,
                'free' => $capacity - $count,
                'empty' => $count === 0,
                'diff' => $diff,
                'first_date' => $firstDate,
                'teacher_absent' => $absence[$key],
            ];
        }
        $days = [];
        $total = 0;
        foreach ($searchDays as $day) {
            $list = $byDay[$day] ?? [];
            // Más cerca de la hora pedida; a igualdad, completar grupos antes que abrir franjas vacías.
            usort($list, static fn($a, $b) => [$a['diff'], $a['empty'] ? 1 : 0, $a['free'], $a['start']] <=> [$b['diff'], $b['empty'] ? 1 : 0, $b['free'], $b['start']]);
            $list = array_slice($list, 0, max(1, $perDay));
            $total += count($list);
            $days[] = ['day' => $day, 'name' => $dayNames[$day] ?? $day, 'spots' => $list];
        }
        return [
            'student' => ['id' => $studentId, 'name' => $student['name'], 'category' => $cat, 'category_label' => swim_category_label($categories, $cat), 'time' => $wantTime ?? '', 'status' => (string) $enroll['status']],
            'requested' => $requested,
            'covered' => array_keys($covered),
            'days' => $days,
            'total' => $total,
        ];
    }
}
