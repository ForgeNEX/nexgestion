<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/parametros_helpers.php
// Utilidades de la vista «Temporadas y parámetros» (natacion_parametros) y de sus acciones:
// lectura tolerante del POST, validación de reglas de duración, franjas maestras y días de profesor,
// generación de códigos [a-z_] y recuento de dependencias de periodos/profesores.
// Prefijo swim_par_. Sin salida.

declare(strict_types=1);

if (defined('SWIM_PAR_HELPERS_LOADED')) {
    return;
}
define('SWIM_PAR_HELPERS_LOADED', 1);

if (!function_exists('swim_par_post')) {
    /** Valor escalar del POST recortado ('' si no viene). */
    function swim_par_post(string $key): string
    {
        $v = $_POST[$key] ?? '';
        return is_scalar($v) ? trim((string) $v) : '';
    }
}

if (!function_exists('swim_par_post_list')) {
    /**
     * Lista del POST: acepta key[] (array), JSON ("[...]") o texto separado por comas.
     * @return list<string>
     */
    function swim_par_post_list(string $key): array
    {
        $raw = $_POST[$key] ?? null;
        if (is_array($raw)) {
            $list = $raw;
        } else {
            $txt = trim((string) ($raw ?? ''));
            if ($txt === '') {
                return [];
            }
            $json = json_decode($txt, true);
            $list = is_array($json) ? $json : explode(',', $txt);
        }
        $out = [];
        foreach ($list as $item) {
            if (is_scalar($item) && trim((string) $item) !== '') {
                $out[] = trim((string) $item);
            }
        }
        return array_values(array_unique($out));
    }
}

if (!function_exists('swim_par_post_json')) {
    /** JSON del POST (array) o null si no viene / no es válido. */
    function swim_par_post_json(string $key): ?array
    {
        $raw = $_POST[$key] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        $txt = trim((string) ($raw ?? ''));
        if ($txt === '') {
            return null;
        }
        $json = json_decode($txt, true);
        return is_array($json) ? $json : null;
    }
}

if (!function_exists('swim_par_valid_hex')) {
    function swim_par_valid_hex(string $hex): ?string
    {
        $hex = trim($hex);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1 ? strtolower($hex) : null;
    }
}

if (!function_exists('swim_par_slug')) {
    /** Código [a-z_] (sin dígitos) a partir de un texto. */
    function swim_par_slug(string $text): string
    {
        $t = mb_strtolower(trim($text), 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ª' => '', 'º' => '']);
        $t = (string) preg_replace('/[^a-z]+/', '_', $t);
        $t = trim((string) preg_replace('/_+/', '_', $t), '_');
        return substr($t, 0, 48);
    }
}

if (!function_exists('swim_par_unique_code')) {
    /** Código único en una tabla (columna code) añadiendo sufijos _b, _c… (sin dígitos). */
    function swim_par_unique_code(PDO $pdo, string $table, string $base, int $excludeId = 0): string
    {
        $base = $base !== '' ? $base : 'item';
        $st = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE code = :c AND id <> :id');
        $letters = range('a', 'z');
        $candidate = $base;
        for ($i = 0; $i < 26 * 27; $i++) {
            $st->execute([':c' => $candidate, ':id' => $excludeId]);
            if ((int) $st->fetchColumn() === 0) {
                return $candidate;
            }
            $n = $i + 1; // b, c, … z, ab, ac…
            $suffix = ($n >= 26 ? $letters[intdiv($n, 26) - 1] : '') . $letters[$n % 26];
            $candidate = $base . '_' . $suffix;
        }
        return $base . '_' . str_repeat('x', 8);
    }
}

if (!function_exists('swim_par_validate_rules')) {
    /**
     * Valida los tramos de duración [{max,min}] (max = nº de alumnos hasta el que aplica).
     * @return array{rules:list<array{max:int,min:int}>,error:?string}
     */
    function swim_par_validate_rules(array $raw): array
    {
        $rules = [];
        foreach ($raw as $r) {
            if (!is_array($r)) {
                return ['rules' => [], 'error' => 'Formato de reglas de duración no válido.'];
            }
            $max = filter_var($r['max'] ?? null, FILTER_VALIDATE_INT);
            $min = filter_var($r['min'] ?? null, FILTER_VALIDATE_INT);
            if ($max === false || $min === false || $max === null || $min === null) {
                return ['rules' => [], 'error' => 'Cada tramo necesita un nº de alumnos y unos minutos enteros.'];
            }
            if ($max < 0 || $max > 99) {
                return ['rules' => [], 'error' => 'El nº de alumnos de un tramo debe estar entre 0 y 99.'];
            }
            if ($min < 5 || $min > 240) {
                return ['rules' => [], 'error' => 'La duración de un tramo debe estar entre 5 y 240 minutos.'];
            }
            $rules[] = ['max' => (int) $max, 'min' => (int) $min];
        }
        if (count($rules) < 1 || count($rules) > 6) {
            return ['rules' => [], 'error' => 'Indica entre 1 y 6 tramos de duración.'];
        }
        for ($i = 1, $n = count($rules); $i < $n; $i++) {
            if ($rules[$i]['max'] <= $rules[$i - 1]['max']) {
                return ['rules' => [], 'error' => 'Los tramos deben ir ordenados: cada uno para más alumnos que el anterior.'];
            }
            if ($rules[$i]['min'] < $rules[$i - 1]['min']) {
                return ['rules' => [], 'error' => 'Un tramo con más alumnos no puede durar menos que el anterior.'];
            }
        }
        $rules[count($rules) - 1]['max'] = 99; // el último tramo cubre «o más».
        return ['rules' => $rules, 'error' => null];
    }
}

if (!function_exists('swim_par_validate_center_slots')) {
    /**
     * Valida franjas maestras [{hora,fin,activa}]: HH:MM, fin > hora, sin horas de inicio repetidas ni solapes.
     * @return array{slots:list<array{hora:string,fin:string,activa:bool}>,error:?string}
     */
    function swim_par_validate_center_slots(array $raw): array
    {
        $slots = [];
        foreach ($raw as $s) {
            if (!is_array($s)) {
                return ['slots' => [], 'error' => 'Formato de franjas maestras no válido.'];
            }
            $hora = swim_valid_time((string) ($s['hora'] ?? ''));
            $fin = swim_valid_time((string) ($s['fin'] ?? ''));
            if ($hora === null || $fin === null) {
                return ['slots' => [], 'error' => 'Cada franja maestra necesita hora de inicio y fin en formato HH:MM.'];
            }
            if (swim_minutes($fin) <= swim_minutes($hora)) {
                return ['slots' => [], 'error' => 'La franja ' . $hora . ' termina antes de empezar.'];
            }
            if (isset($slots[$hora])) {
                return ['slots' => [], 'error' => 'Hay dos franjas que empiezan a las ' . $hora . '.'];
            }
            $activa = $s['activa'] ?? true;
            $slots[$hora] = ['hora' => $hora, 'fin' => $fin, 'activa' => !in_array($activa, [false, 0, '0', 'false', ''], true)];
        }
        ksort($slots);
        $list = array_values($slots);
        for ($i = 1, $n = count($list); $i < $n; $i++) {
            if (swim_minutes($list[$i]['hora']) < swim_minutes($list[$i - 1]['fin'])) {
                return ['slots' => [], 'error' => 'Las franjas ' . $list[$i - 1]['hora'] . ' y ' . $list[$i]['hora'] . ' se solapan.'];
            }
        }
        if (count($list) > 12) {
            return ['slots' => [], 'error' => 'Como máximo 12 franjas maestras.'];
        }
        return ['slots' => $list, 'error' => null];
    }
}

if (!function_exists('swim_par_validate_days')) {
    /**
     * Valida la configuración por día de un profesor {"L":{is_active,start_time,end_time,shift_morning,shift_afternoon}}.
     * @param list<string> $allowed letras lectivas del periodo
     * @return array{days:array<string,array{is_active:int,start_time:string,end_time:string,shift_morning:int,shift_afternoon:int}>,error:?string}
     */
    function swim_par_validate_days(array $raw, array $allowed): array
    {
        $names = swim_days();
        $out = [];
        $flag = static fn($v): int => in_array($v, [true, 1, '1', 'true', 'on', 'yes'], true) ? 1 : 0;
        foreach ($raw as $day => $cfg) {
            $day = strtoupper((string) $day);
            if (!isset($names[$day])) {
                return ['days' => [], 'error' => 'Día no válido: «' . $day . '». Usa L, M, X, J, V o S.'];
            }
            if (!is_array($cfg)) {
                return ['days' => [], 'error' => 'Configuración del ' . $names[$day] . ' no válida.'];
            }
            $active = $flag($cfg['is_active'] ?? 0);
            if ($active === 1 && !in_array($day, $allowed, true)) {
                return ['days' => [], 'error' => 'El ' . $names[$day] . ' no es lectivo en este periodo.'];
            }
            $start = swim_valid_time((string) ($cfg['start_time'] ?? '')) ?? ($day === 'S' ? '09:00' : '16:00');
            $end = swim_valid_time((string) ($cfg['end_time'] ?? '')) ?? ($day === 'S' ? '13:00' : '21:00');
            if (isset($cfg['start_time']) && trim((string) $cfg['start_time']) !== '' && swim_valid_time((string) $cfg['start_time']) === null) {
                return ['days' => [], 'error' => 'Hora de inicio del ' . $names[$day] . ' no válida (HH:MM).'];
            }
            if (isset($cfg['end_time']) && trim((string) $cfg['end_time']) !== '' && swim_valid_time((string) $cfg['end_time']) === null) {
                return ['days' => [], 'error' => 'Hora de fin del ' . $names[$day] . ' no válida (HH:MM).'];
            }
            if ($active === 1 && swim_minutes($end) <= swim_minutes($start)) {
                return ['days' => [], 'error' => 'El ' . $names[$day] . ' la hora de fin debe ser posterior a la de inicio.'];
            }
            $out[$day] = [
                'is_active' => $active,
                'start_time' => $start,
                'end_time' => $end,
                'shift_morning' => $flag($cfg['shift_morning'] ?? 0),
                'shift_afternoon' => $flag($cfg['shift_afternoon'] ?? 0),
            ];
        }
        return ['days' => $out, 'error' => null];
    }
}

if (!function_exists('swim_par_default_days')) {
    /** Días por defecto de un profesor nuevo: los lectivos del periodo, 16:00-21:00 (S 09:00-13:00). */
    function swim_par_default_days(array $period): array
    {
        $out = [];
        foreach ($period['weekdays_list'] as $d) {
            $out[$d] = ['is_active' => 1, 'start_time' => $d === 'S' ? '09:00' : '16:00', 'end_time' => $d === 'S' ? '13:00' : '21:00',
                'shift_morning' => $d === 'S' ? 1 : 0, 'shift_afternoon' => $d === 'S' ? 0 : 1];
        }
        return $out;
    }
}

if (!function_exists('swim_par_teacher_day_rows')) {
    /** Filas actuales de días de un profesor en un periodo. @return array<string,array<string,mixed>> */
    function swim_par_teacher_day_rows(PDO $pdo, int $periodId, int $userId): array
    {
        $st = $pdo->prepare('SELECT day, is_active, start_time, end_time, shift_morning, shift_afternoon FROM mod_swim_period_teacher_days WHERE period_id = :p AND user_id = :u');
        $st->execute([':p' => $periodId, ':u' => $userId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(string) $r['day']] = [
                'is_active' => (int) $r['is_active'],
                'start_time' => swim_valid_time((string) $r['start_time']) ?? '16:00',
                'end_time' => swim_valid_time((string) $r['end_time']) ?? '21:00',
                'shift_morning' => (int) $r['shift_morning'],
                'shift_afternoon' => (int) $r['shift_afternoon'],
            ];
        }
        return $out;
    }
}

if (!function_exists('swim_par_apply_teacher_days')) {
    /**
     * Guarda días de profesor y recalcula el horario curso de los días cuya franja (activo/horas) cambió.
     * @return list<string> días recalculados
     */
    function swim_par_apply_teacher_days(PDO $pdo, array $period, int $userId, array $days): array
    {
        $before = swim_par_teacher_day_rows($pdo, (int) $period['id'], $userId);
        $recomputed = [];
        foreach ($days as $day => $cfg) {
            swim_upsert_teacher_day($pdo, (int) $period['id'], $userId, (string) $day, $cfg);
            $old = $before[$day] ?? null;
            $changed = $old === null
                || $old['is_active'] !== (int) $cfg['is_active']
                || $old['start_time'] !== $cfg['start_time']
                || $old['end_time'] !== $cfg['end_time'];
            if ($changed && (int) $cfg['is_active'] === 1) {
                swim_recompute_teacher_day($pdo, $period, $userId, (string) $day);
                $recomputed[] = (string) $day;
            }
        }
        return $recomputed;
    }
}

if (!function_exists('swim_par_teacher_load')) {
    /**
     * Carga de un profesor en un periodo: alumnos vigentes o futuros en su horario curso y asignaciones de cribado.
     * @return array<int,array{course:int,cribado:int}> por user_id
     */
    function swim_par_teacher_load(PDO $pdo, int $periodId, string $fromDate): array
    {
        $out = [];
        $st = $pdo->prepare('SELECT cs.teacher_user_id AS uid, COUNT(DISTINCT ss.student_id) AS n FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND (ss.valid_until IS NULL OR ss.valid_until >= :d) GROUP BY cs.teacher_user_id');
        $st->execute([':p' => $periodId, ':d' => $fromDate]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(int) $r['uid']]['course'] = (int) $r['n'];
        }
        $st = $pdo->prepare('SELECT teacher_user_id AS uid, COUNT(*) AS n FROM mod_swim_cribado_assignments WHERE period_id = :p GROUP BY teacher_user_id');
        $st->execute([':p' => $periodId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(int) $r['uid']]['cribado'] = (int) $r['n'];
        }
        foreach ($out as $uid => $v) {
            $out[$uid] = ['course' => (int) ($v['course'] ?? 0), 'cribado' => (int) ($v['cribado'] ?? 0)];
        }
        return $out;
    }
}

if (!function_exists('swim_par_period_usage')) {
    /** Dependencias de un periodo (para impedir su borrado). @return array{slots:int,students:int,enrolled:int,cribado:int,marks:int,followups:int} */
    function swim_par_period_usage(PDO $pdo, int $periodId): array
    {
        $count = static function (string $sql) use ($pdo, $periodId): int {
            $st = $pdo->prepare($sql);
            $st->execute([':p' => $periodId]);
            return (int) $st->fetchColumn();
        };
        return [
            'slots' => $count('SELECT COUNT(*) FROM mod_swim_course_slots WHERE period_id = :p'),
            'students' => $count('SELECT COUNT(DISTINCT ss.student_id) FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p'),
            'enrolled' => $count('SELECT COUNT(*) FROM mod_swim_period_students WHERE period_id = :p'),
            'cribado' => $count('SELECT COUNT(*) FROM mod_swim_cribado_assignments WHERE period_id = :p'),
            'marks' => $count('SELECT COUNT(*) FROM mod_swim_daily_marks m INNER JOIN mod_swim_course_slots cs ON cs.id = m.slot_id WHERE cs.period_id = :p'),
            'followups' => $count('SELECT COUNT(*) FROM mod_swim_followups WHERE period_id = :p'),
        ];
    }
}

if (!function_exists('swim_par_active_user')) {
    /** Usuario activo del CRM (id, name) o null. */
    function swim_par_active_user(PDO $pdo, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $st = $pdo->prepare("SELECT id, name FROM users WHERE id = :id AND status = 'active'");
        $st->execute([':id' => $userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
