<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/playoff.php
// Capa común del "Programa Creador Playoff": temporadas, parámetros, profesores por periodo,
// cribado, horario curso (franjas encadenadas), horario de uso diario, marcas diarias
// (asistencia, ausencias avisadas, extras de apoyo/cambio puntual) e importación de ficheros.
// Todas las funciones llevan prefijo swim_ y no emiten salida.

declare(strict_types=1);

if (defined('SWIM_PLAYOFF_LOADED')) {
    return;
}
define('SWIM_PLAYOFF_LOADED', 1);

// La escuela opera en hora peninsular: si PHP no tiene zona configurada o está en UTC, se fija Madrid
// (si no, entre las 00:00 y las 02:00 «hoy» sería el día anterior y el pase de lista iría a otra fecha).
if ((string) ini_get('date.timezone') === '' || date_default_timezone_get() === 'UTC') {
    date_default_timezone_set('Europe/Madrid');
}

/* ───────────────────────── Utilidades básicas ───────────────────────── */

function swim_driver(PDO $pdo): string
{
    return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite' ? 'sqlite' : 'mysql';
}

function swim_now(): string
{
    return date('Y-m-d H:i:s');
}

function swim_today(): string
{
    return date('Y-m-d');
}

function swim_user_id(): int
{
    return (int) ($GLOBALS['current_user_id'] ?? ($GLOBALS['current_user']['id'] ?? 0));
}

/** @return array<string,string> letra => nombre */
function swim_days(): array
{
    return ['L' => 'Lunes', 'M' => 'Martes', 'X' => 'Miércoles', 'J' => 'Jueves', 'V' => 'Viernes', 'S' => 'Sábado'];
}

function swim_day_letter_for_date(string $date): ?string
{
    $ts = strtotime($date);
    if ($ts === false) {
        return null;
    }
    $map = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S'];
    return $map[(int) date('N', $ts)] ?? null;
}

function swim_valid_date(?string $date): ?string
{
    $date = trim((string) $date);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
        return null;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return checkdate($m, $d, $y) ? $date : null;
}

function swim_valid_time(?string $time): ?string
{
    $time = trim(str_replace('.', ':', (string) $time));
    if (preg_match('/^(\d{1,2}):(\d{2})/', $time, $m) !== 1) {
        return null;
    }
    $h = (int) $m[1];
    $i = (int) $m[2];
    if ($h > 23 || $i > 59) {
        return null;
    }
    return sprintf('%02d:%02d', $h, $i);
}

function swim_minutes(string $time): int
{
    $time = swim_valid_time($time) ?? '00:00';
    [$h, $i] = array_map('intval', explode(':', $time));
    return $h * 60 + $i;
}

function swim_time_from_minutes(int $minutes): string
{
    $minutes = max(0, min(23 * 60 + 59, $minutes));
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function swim_time_add(string $time, int $minutes): string
{
    return swim_time_from_minutes(swim_minutes($time) + $minutes);
}

/** @return list<string> letras válidas en orden */
function swim_parse_days(string $raw): array
{
    $raw = mb_strtoupper(trim($raw), 'UTF-8');
    if ($raw === '') {
        return [];
    }
    $out = [];
    $words = [
        'LUN' => 'L', 'MAR' => 'M', 'MIE' => 'X', 'MIÉ' => 'X', 'JUE' => 'J', 'VIE' => 'V', 'SAB' => 'S', 'SÁB' => 'S',
        'MON' => 'L', 'TUE' => 'M', 'WED' => 'X', 'THU' => 'J', 'FRI' => 'V', 'SAT' => 'S',
    ];
    foreach ($words as $word => $letter) {
        if (str_contains($raw, $word)) {
            $out[$letter] = true;
        }
    }
    if ($out === []) {
        foreach (preg_split('/[^A-ZÁÉ]+/u', $raw) ?: [] as $token) {
            if ($token === '') {
                continue;
            }
            if (preg_match('/^[LMXJVS]+$/', $token) === 1) {
                foreach (str_split($token) as $letter) {
                    $out[$letter] = true;
                }
            }
        }
    }
    $ordered = [];
    foreach (array_keys(swim_days()) as $letter) {
        if (isset($out[$letter])) {
            $ordered[] = $letter;
        }
    }
    return $ordered;
}

function swim_json_decode(?string $json, mixed $default = []): mixed
{
    if ($json === null || trim($json) === '') {
        return $default;
    }
    $value = json_decode($json, true);
    return $value === null ? $default : $value;
}

function swim_json(mixed $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'null';
}

/** JSON seguro para incrustar en <script>. */
function swim_js(mixed $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: 'null';
}

function swim_initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out = '';
    foreach ($parts as $part) {
        if ($part !== '') {
            $out .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
        }
        if (mb_strlen($out, 'UTF-8') >= 2) {
            break;
        }
    }
    if (mb_strlen($out, 'UTF-8') < 2) {
        $compact = preg_replace('/[^\p{L}]/u', '', $name) ?? '';
        $out = mb_strtoupper(mb_substr($compact !== '' ? $compact : $out, 0, 2, 'UTF-8'), 'UTF-8');
    }
    return $out !== '' ? $out : '?';
}

/** Paleta de 16 colores de profesor (prototipo Vercel "Añadir profesor"). @return list<string> */
function swim_teacher_palette(): array
{
    return ['#0ea5e9', '#6366f1', '#14b8a6', '#f59e0b', '#ef4444', '#a855f7', '#22c55e', '#ec4899',
        '#3b82f6', '#f97316', '#06b6d4', '#84cc16', '#8b5cf6', '#e11d48', '#10b981', '#64748b'];
}

/**
 * Comprueba un permiso granular "vista.permiso".
 * Vistas: pasar $gestor_modulos y $current_group_id del ámbito del router.
 * Sin core (harness) devuelve true.
 */
function swim_can(string $permission, ?object $gestor = null, ?int $groupId = null): bool
{
    try {
        $gestor ??= ($GLOBALS['gestor_modulos'] ?? null);
        $groupId ??= isset($GLOBALS['current_group_id']) ? (int) $GLOBALS['current_group_id'] : null;
        if (!is_object($gestor)) {
            if (!class_exists('\\App\\Modulos\\GestorModulos') || !isset($GLOBALS['pdo'])) {
                return true;
            }
            $base = realpath(__DIR__ . '/../../../') ?: null;
            $gestor = method_exists('\\App\\Modulos\\GestorModulos', 'compartido')
                ? \App\Modulos\GestorModulos::compartido($GLOBALS['pdo'], $base)
                : new \App\Modulos\GestorModulos($GLOBALS['pdo'], $base);
            if ($groupId === null) {
                $user = function_exists('auth_get_current_user') ? auth_get_current_user($GLOBALS['pdo']) : null;
                $groupId = is_array($user) && isset($user['group_id']) ? (int) $user['group_id'] : null;
            }
        }
        return method_exists($gestor, 'tienePermiso') ? (bool) $gestor->tienePermiso('escuela_natacion', $permission, $groupId) : true;
    } catch (Throwable) {
        return false;
    }
}

/** Permiso para ver datos sensibles (necesidades especiales, contactos, notas de llamada). */
function swim_can_sensitive(?object $gestor = null, ?int $groupId = null): bool
{
    return swim_can('natacion_asistencia.datos_sensibles', $gestor, $groupId);
}

/** ¿Está aplicada la migración del Programa Creador (20260925_000006 a 000009)? */
function swim_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    try {
        $pdo->query('SELECT 1 FROM mod_swim_daily_marks WHERE 1 = 0');
        $pdo->query('SELECT student_code FROM mod_swim_students WHERE 1 = 0');
        $pdo->query('SELECT 1 FROM mod_swim_payments WHERE 1 = 0');
        $pdo->query('SELECT 1 FROM mod_swim_form_settings WHERE 1 = 0');
        $pdo->query('SELECT 1 FROM mod_swim_activity_log WHERE 1 = 0');
        $pdo->query('SELECT 1 FROM mod_swim_teacher_week_overrides WHERE 1 = 0');
        $pdo->query('SELECT forced FROM mod_swim_cribado_assignments WHERE 1 = 0');
        $pdo->query('SELECT closed_dates_json FROM mod_swim_periods WHERE 1 = 0');
        $ready = true;
    } catch (Throwable) {
        $ready = false;
    }
    return $ready;
}

/* ───────────────────────── Categorías y periodos ───────────────────────── */

/**
 * @return array<string, array{code:string,label:string,max:int,color_text:string,color_dot:string,enabled:bool,min_age_months:?int,max_age_months:?int,sort:int}>
 */
function swim_categories(PDO $pdo, ?int $periodId = null): array
{
    $out = [];
    try {
        $rows = $pdo->query('SELECT code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order, is_active FROM mod_swim_categories ORDER BY sort_order, label')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            if ((int) $row['is_active'] !== 1) {
                continue;
            }
            $out[(string) $row['code']] = [
                'code' => (string) $row['code'],
                'label' => (string) $row['label'],
                'max' => max(1, (int) $row['max_per_slot']),
                'color_text' => (string) $row['color_text'],
                'color_dot' => (string) $row['color_dot'],
                'enabled' => true,
                'min_age_months' => $row['min_age_months'] !== null ? (int) $row['min_age_months'] : null,
                'max_age_months' => $row['max_age_months'] !== null ? (int) $row['max_age_months'] : null,
                'sort' => (int) $row['sort_order'],
            ];
        }
        if ($periodId !== null && $periodId > 0) {
            $st = $pdo->prepare('SELECT category_code, max_per_slot, is_enabled FROM mod_swim_period_categories WHERE period_id = :p');
            $st->execute([':p' => $periodId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $code = (string) $row['category_code'];
                if (isset($out[$code])) {
                    $out[$code]['max'] = max(1, (int) $row['max_per_slot']);
                    $out[$code]['enabled'] = (int) $row['is_enabled'] === 1;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('escuela_natacion swim_categories: ' . $e->getMessage());
    }
    return $out;
}

function swim_category_label(array $categories, ?string $code): string
{
    $code = (string) $code;
    return $categories[$code]['label'] ?? ($code !== '' ? ucfirst($code) : 'Sin categoría');
}

/** Categoría por edad en meses (rango de la tabla de categorías). */
function swim_category_for_age(array $categories, ?int $ageMonths): ?string
{
    if ($ageMonths === null) {
        return null;
    }
    foreach ($categories as $code => $cat) {
        if ($cat['min_age_months'] === null && $cat['max_age_months'] === null) {
            continue;
        }
        $min = $cat['min_age_months'] ?? 0;
        $max = $cat['max_age_months'] ?? PHP_INT_MAX;
        if ($ageMonths >= $min && $ageMonths <= $max) {
            return (string) $code;
        }
    }
    return null;
}

/** Resuelve un texto libre de categoría ("Niños", "bebe", "Terapia acuática"...) a su código. */
function swim_category_from_text(array $categories, string $text, ?int $ageMonths = null): ?string
{
    $norm = static function (string $v): string {
        $v = mb_strtolower(trim($v), 'UTF-8');
        return strtr($v, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', '-' => '', ' ' => '']);
    };
    $needle = $norm($text);
    if ($needle !== '') {
        foreach ($categories as $code => $cat) {
            if ($needle === $norm((string) $code) || $needle === $norm($cat['label'])) {
                return (string) $code;
            }
        }
        foreach ($categories as $code => $cat) {
            $label = $norm($cat['label']);
            if ($label !== '' && (str_contains($label, $needle) || str_contains($needle, $label) || str_contains($needle, $norm((string) $code)))) {
                return (string) $code;
            }
        }
        $aliases = ['bebes' => 'bebe', 'ninos' => 'nino', 'nino' => 'nino', 'jovenes' => 'adolescente', 'joven' => 'adolescente', 'adultos' => 'adulto', 'embarazada' => 'embarazadas', 'pruebas' => 'pruebas_acceso', 'acceso' => 'pruebas_acceso'];
        foreach ($aliases as $alias => $code) {
            if (str_contains($needle, $alias) && isset($categories[$code])) {
                return $code;
            }
        }
    }
    return swim_category_for_age($categories, $ageMonths);
}

/** @return list<array<string,mixed>> */
function swim_periods(PDO $pdo): array
{
    try {
        $rows = $pdo->query('SELECT * FROM mod_swim_periods ORDER BY sort_order, starts_on')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        error_log('escuela_natacion swim_periods: ' . $e->getMessage());
        return [];
    }
    return array_map('swim_period_normalize', $rows);
}

/** @param array<string,mixed> $row */
function swim_period_normalize(array $row): array
{
    $row['id'] = (int) ($row['id'] ?? 0);
    $row['default_capacity'] = max(1, (int) ($row['default_capacity'] ?? 6));
    $row['step_minutes'] = max(1, (int) ($row['step_minutes'] ?? 5));
    $row['delta_min'] = (int) ($row['delta_min'] ?? -15);
    $row['delta_max'] = (int) ($row['delta_max'] ?? 20);
    $row['weekdays_list'] = array_values(array_filter(str_split((string) ($row['weekdays'] ?? 'LMXJVS')), static fn($d) => isset(swim_days()[$d])));
    $rules = swim_json_decode((string) ($row['slot_rules_json'] ?? ''), []);
    if (!is_array($rules) || $rules === []) {
        $rules = [['max' => 1, 'min' => 20], ['max' => 3, 'min' => 30], ['max' => 99, 'min' => 40]];
    }
    usort($rules, static fn($a, $b) => (int) $a['max'] <=> (int) $b['max']);
    $row['slot_rules'] = $rules;
    $center = swim_json_decode((string) ($row['center_slots_json'] ?? ''), []);
    if (!is_array($center) || $center === []) {
        $center = [
            ['hora' => '09:00', 'fin' => '11:00', 'activa' => true], ['hora' => '11:00', 'fin' => '13:00', 'activa' => true],
            ['hora' => '15:00', 'fin' => '17:00', 'activa' => true], ['hora' => '17:00', 'fin' => '19:00', 'activa' => true],
            ['hora' => '19:00', 'fin' => '21:00', 'activa' => true],
        ];
    }
    $row['center_slots'] = array_values($center);
    return $row;
}

function swim_period(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM mod_swim_periods WHERE id = :id');
    $st->execute([':id' => $id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ? swim_period_normalize($row) : null;
}

/** Periodo que contiene la fecha (no cerrado). */
function swim_period_for_date(PDO $pdo, string $date): ?array
{
    $st = $pdo->prepare("SELECT * FROM mod_swim_periods WHERE starts_on <= :d1 AND ends_on >= :d2 AND status <> 'cerrado' ORDER BY CASE WHEN kind = 'intensivo' THEN 0 ELSE 1 END, sort_order LIMIT 1");
    $st->execute([':d1' => $date, ':d2' => $date]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ? swim_period_normalize($row) : null;
}

/**
 * Periodo de trabajo: ?period_id=N, o el que contiene hoy, o el próximo, o el primero.
 * $kind filtra por 'curso' | 'intensivo' si se indica.
 */
function swim_selected_period(PDO $pdo, ?string $kind = null): ?array
{
    $requested = (int) ($_GET['period_id'] ?? $_POST['period_id'] ?? 0);
    if ($requested > 0 && ($p = swim_period($pdo, $requested))) {
        return $p;
    }
    $periods = array_values(array_filter(swim_periods($pdo), static fn($p) => $kind === null || $p['kind'] === $kind));
    $today = swim_today();
    foreach ($periods as $p) {
        if ($p['starts_on'] <= $today && $p['ends_on'] >= $today && $p['status'] !== 'cerrado') {
            return $p;
        }
    }
    foreach ($periods as $p) {
        if ($p['starts_on'] > $today && $p['status'] !== 'cerrado') {
            return $p;
        }
    }
    return $periods[0] ?? null;
}

/** Duración base de una franja de clase según nº de alumnos (reglas del periodo). */
function swim_rule_duration(array $period, int $count): int
{
    foreach ($period['slot_rules'] as $rule) {
        if ($count <= (int) $rule['max']) {
            return max(5, (int) $rule['min']);
        }
    }
    $last = end($period['slot_rules']);
    return max(5, (int) ($last['min'] ?? 40));
}

function swim_clamp_delta(array $period, int $delta): int
{
    return max($period['delta_min'], min($period['delta_max'], $delta));
}

/** Cupo de una franja de clase: el de la categoría fijada o el cupo por defecto del periodo. */
function swim_slot_capacity(array $period, array $categories, ?string $categoryCode): int
{
    $code = (string) $categoryCode;
    if ($code !== '' && isset($categories[$code])) {
        return min($period['default_capacity'], $categories[$code]['max']);
    }
    return $period['default_capacity'];
}

/** Franjas maestras del centro para un día, con overrides. @return list<array{hora:string,fin:string,activa:bool}> */
function swim_center_slots(PDO $pdo, array $period, string $day): array
{
    $slots = [];
    foreach ($period['center_slots'] as $slot) {
        $hora = swim_valid_time((string) ($slot['hora'] ?? '')) ?? '';
        if ($hora === '') {
            continue;
        }
        $slots[$hora] = ['hora' => $hora, 'fin' => swim_valid_time((string) ($slot['fin'] ?? '')) ?? swim_time_add($hora, 120), 'activa' => !empty($slot['activa'])];
    }
    try {
        $st = $pdo->prepare('SELECT franja, is_active FROM mod_swim_center_slot_overrides WHERE period_id = :p AND day = :d');
        $st->execute([':p' => $period['id'], ':d' => $day]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (isset($slots[(string) $row['franja']])) {
                $slots[(string) $row['franja']]['activa'] = (int) $row['is_active'] === 1;
            }
        }
    } catch (Throwable) {
    }
    ksort($slots);
    return array_values($slots);
}

/* ───────────────────────── Profesores del periodo ───────────────────────── */

/**
 * Profesores de un periodo con su configuración por día.
 * @return list<array{user_id:int,name:string,initials:string,role:string,color:string,specialties:list<string>,contract_from:?string,contract_until:?string,notes:string,is_frozen:bool,days:array<string,array{is_active:bool,start_time:string,end_time:string,shift_morning:bool,shift_afternoon:bool}>}>
 */
function swim_period_teachers(PDO $pdo, int $periodId): array
{
    $out = [];
    try {
        $st = $pdo->prepare('SELECT t.*, u.name AS user_name FROM mod_swim_period_teachers t LEFT JOIN users u ON u.id = t.user_id WHERE t.period_id = :p ORDER BY t.sort_order, u.name');
        $st->execute([':p' => $periodId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $dst = $pdo->prepare('SELECT user_id, day, is_active, start_time, end_time, shift_morning, shift_afternoon FROM mod_swim_period_teacher_days WHERE period_id = :p');
        $dst->execute([':p' => $periodId]);
        $days = [];
        foreach ($dst->fetchAll(PDO::FETCH_ASSOC) ?: [] as $d) {
            $days[(int) $d['user_id']][(string) $d['day']] = [
                'is_active' => (int) $d['is_active'] === 1,
                'start_time' => swim_valid_time((string) $d['start_time']) ?? '16:00',
                'end_time' => swim_valid_time((string) $d['end_time']) ?? '21:00',
                'shift_morning' => (int) $d['shift_morning'] === 1,
                'shift_afternoon' => (int) $d['shift_afternoon'] === 1,
            ];
        }
        $palette = swim_teacher_palette();
        foreach ($rows as $i => $row) {
            $uid = (int) $row['user_id'];
            $name = trim((string) ($row['user_name'] ?? '')) ?: ('Profesor #' . $uid);
            $specs = swim_json_decode((string) ($row['specialties_json'] ?? ''), []);
            $out[] = [
                'user_id' => $uid,
                'name' => $name,
                'initials' => swim_initials($name),
                'role' => (string) ($row['role_label'] ?? '') ?: 'Profesor',
                'color' => (string) ($row['color_hex'] ?? '') ?: $palette[$i % count($palette)],
                'specialties' => array_values(array_map('strval', is_array($specs) ? $specs : [])),
                'contract_from' => $row['contract_from'] ?: null,
                'contract_until' => $row['contract_until'] ?: null,
                'notes' => (string) ($row['notes'] ?? ''),
                'is_frozen' => (int) ($row['is_frozen'] ?? 0) === 1,
                'days' => $days[$uid] ?? [],
            ];
        }
    } catch (Throwable $e) {
        error_log('escuela_natacion swim_period_teachers: ' . $e->getMessage());
    }
    return $out;
}

/** ¿Está el profesor de baja/ausente en esa fecha? */
function swim_teacher_absent_on(PDO $pdo, int $userId, string $date): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_teacher_absences WHERE user_id = :u AND date_from <= :d1 AND date_to >= :d2');
    $st->execute([':u' => $userId, ':d1' => $date, ':d2' => $date]);
    return (int) $st->fetchColumn() > 0;
}

/** Crea/actualiza la fila de día de un profesor. */
function swim_upsert_teacher_day(PDO $pdo, int $periodId, int $userId, string $day, array $values): void
{
    $current = $pdo->prepare('SELECT id FROM mod_swim_period_teacher_days WHERE period_id = :p AND user_id = :u AND day = :d');
    $current->execute([':p' => $periodId, ':u' => $userId, ':d' => $day]);
    $id = (int) ($current->fetchColumn() ?: 0);
    $data = [
        'is_active' => (int) ($values['is_active'] ?? 1),
        'start_time' => swim_valid_time((string) ($values['start_time'] ?? '')) ?? ($day === 'S' ? '09:00' : '16:00'),
        'end_time' => swim_valid_time((string) ($values['end_time'] ?? '')) ?? ($day === 'S' ? '13:00' : '21:00'),
        'shift_morning' => (int) ($values['shift_morning'] ?? 1),
        'shift_afternoon' => (int) ($values['shift_afternoon'] ?? 1),
    ];
    if ($id > 0) {
        $st = $pdo->prepare('UPDATE mod_swim_period_teacher_days SET is_active = :a, start_time = :s, end_time = :e, shift_morning = :m, shift_afternoon = :t, updated_at = :now WHERE id = :id');
        $st->execute([':a' => $data['is_active'], ':s' => $data['start_time'], ':e' => $data['end_time'], ':m' => $data['shift_morning'], ':t' => $data['shift_afternoon'], ':now' => swim_now(), ':id' => $id]);
    } else {
        $st = $pdo->prepare('INSERT INTO mod_swim_period_teacher_days (period_id, user_id, day, is_active, start_time, end_time, shift_morning, shift_afternoon, updated_at) VALUES (:p, :u, :d, :a, :s, :e, :m, :t, :now)');
        $st->execute([':p' => $periodId, ':u' => $userId, ':d' => $day, ':a' => $data['is_active'], ':s' => $data['start_time'], ':e' => $data['end_time'], ':m' => $data['shift_morning'], ':t' => $data['shift_afternoon'], ':now' => swim_now()]);
    }
}

/* ───────────────────────── Alumnos ───────────────────────── */

/** Edad legible: "14 meses" / "7 años". */
function swim_age_label(array $student): string
{
    $months = isset($student['age_months']) && $student['age_months'] !== null ? (int) $student['age_months'] : null;
    if ($months !== null && $months > 0 && $months < 24) {
        return $months . ' meses';
    }
    $years = isset($student['age_years']) && $student['age_years'] !== null ? (int) $student['age_years'] : null;
    if (($years === null || $years <= 0) && !empty($student['birth_date']) && ($ts = strtotime((string) $student['birth_date']))) {
        $diff = (new DateTimeImmutable('@' . $ts))->diff(new DateTimeImmutable('today'));
        if ($diff->y < 2) {
            return ($diff->y * 12 + $diff->m) . ' meses';
        }
        $years = $diff->y;
    }
    if ($years === null && $months !== null) {
        $years = intdiv($months, 12);
    }
    return $years !== null ? $years . ' años' : '—';
}

/** Edad en meses a partir de age_months / age_years / birth_date. */
function swim_age_months(array $student): ?int
{
    if (isset($student['age_months']) && $student['age_months'] !== null && (int) $student['age_months'] > 0) {
        return (int) $student['age_months'];
    }
    if (!empty($student['birth_date']) && ($ts = strtotime((string) $student['birth_date']))) {
        $diff = (new DateTimeImmutable('@' . $ts))->diff(new DateTimeImmutable('today'));
        return $diff->y * 12 + $diff->m;
    }
    if (isset($student['age_years']) && $student['age_years'] !== null) {
        return (int) $student['age_years'] * 12;
    }
    return null;
}

/**
 * Datos compactos de alumnos (para tarjetas y fichas). Los datos sensibles
 * (special_need, contactos) solo se incluyen si $sensitive = true.
 * @param list<int> $ids
 * @return array<int, array<string,mixed>>
 */
function swim_students_brief(PDO $pdo, array $ids, bool $sensitive = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
    if ($ids === []) {
        return [];
    }
    $out = [];
    foreach (array_chunk($ids, 400) as $chunk) {
        $in = implode(',', $chunk);
        $rows = $pdo->query("SELECT id, first_name, last_name, birth_date, age_years, age_months, category, experience_level, requested_days_json, requested_time_start, requested_time_end, payment_status, monthly_fee_cents, is_active, student_code, playoff_ref, special_need, extra_data_json, notes FROM mod_swim_students WHERE id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $out[$id] = [
                'id' => $id,
                'code' => (string) ($row['student_code'] ?: ('STU-' . (1000 + $id))),
                'first_name' => (string) $row['first_name'],
                'last_name' => (string) $row['last_name'],
                'name' => trim((string) $row['first_name'] . ' ' . (string) $row['last_name']),
                'category' => (string) $row['category'],
                'age_label' => swim_age_label($row),
                'age_months' => swim_age_months($row),
                'experience' => (string) $row['experience_level'],
                'payment_status' => (string) $row['payment_status'],
                'is_active' => (int) $row['is_active'] === 1,
                'playoff_ref' => (string) ($row['playoff_ref'] ?? ''),
                'has_special_need' => trim((string) ($row['special_need'] ?? '')) !== '',
                'special_need' => $sensitive ? (string) ($row['special_need'] ?? '') : '',
                'extra' => $sensitive ? swim_json_decode((string) ($row['extra_data_json'] ?? ''), []) : [],
                'links' => [],
                'contacts' => [],
            ];
        }
        $links = $pdo->query("SELECT student_id, linked_student_id, relation_type FROM mod_swim_student_links WHERE student_id IN ($in) OR linked_student_id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($links as $link) {
            $a = (int) $link['student_id'];
            $b = (int) $link['linked_student_id'];
            if (isset($out[$a])) {
                $out[$a]['links'][] = ['id' => $b, 'relation' => (string) $link['relation_type']];
            }
            if (isset($out[$b])) {
                $out[$b]['links'][] = ['id' => $a, 'relation' => (string) $link['relation_type']];
            }
        }
        if ($sensitive) {
            $contacts = $pdo->query("SELECT student_id, role, contact_name, phone, email, is_primary FROM mod_swim_student_contacts WHERE student_id IN ($in) ORDER BY is_primary DESC, id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($contacts as $c) {
                $sid = (int) $c['student_id'];
                if (isset($out[$sid])) {
                    $out[$sid]['contacts'][] = ['role' => (string) $c['role'], 'name' => (string) $c['contact_name'], 'phone' => (string) ($c['phone'] ?? ''), 'email' => (string) ($c['email'] ?? ''), 'primary' => (int) $c['is_primary'] === 1];
                }
            }
        }
    }
    return $out;
}

function swim_next_student_code(PDO $pdo, int $studentId): string
{
    return 'STU-' . (1000 + $studentId);
}

/* ───────────────────────── Horario curso: franjas encadenadas ───────────────────────── */

/** Fecha de referencia para contar alumnos vigentes de un periodo. */
function swim_reference_date(array $period): string
{
    $today = swim_today();
    if ($today < $period['starts_on']) {
        return (string) $period['starts_on'];
    }
    if ($today > $period['ends_on']) {
        return (string) $period['ends_on'];
    }
    return $today;
}

/**
 * Alumnos vigentes por franja en una fecha.
 * @param list<int> $slotIds
 * @return array<int, list<array{student_id:int,valid_from:string,valid_until:?string,source:string}>>
 */
function swim_slot_students_on(PDO $pdo, array $slotIds, string $date): array
{
    $slotIds = array_values(array_filter(array_map('intval', $slotIds)));
    $out = array_fill_keys($slotIds, []);
    if ($slotIds === []) {
        return [];
    }
    foreach (array_chunk($slotIds, 500) as $chunk) {
        $in = implode(',', $chunk);
        $st = $pdo->prepare("SELECT slot_id, student_id, valid_from, valid_until, source FROM mod_swim_slot_students WHERE slot_id IN ($in) AND valid_from <= :d1 AND (valid_until IS NULL OR valid_until >= :d2) ORDER BY id");
        $st->execute([':d1' => $date, ':d2' => $date]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['slot_id']][] = ['student_id' => (int) $row['student_id'], 'valid_from' => (string) $row['valid_from'], 'valid_until' => $row['valid_until'] ?: null, 'source' => (string) $row['source']];
        }
    }
    return $out;
}

/**
 * Recalcula en cascada las horas de las franjas de un profesor/día:
 * duración = regla(nº alumnos vigentes) + ajuste manual; cada franja empieza donde acaba la anterior.
 * Rellena con franjas vacías hasta la hora de fin del profesor y elimina las vacías sobrantes al final.
 */
function swim_recompute_teacher_day(PDO $pdo, array $period, int $teacherId, string $day): void
{
    $dayCfg = $pdo->prepare('SELECT start_time, end_time FROM mod_swim_period_teacher_days WHERE period_id = :p AND user_id = :u AND day = :d');
    $dayCfg->execute([':p' => $period['id'], ':u' => $teacherId, ':d' => $day]);
    $cfg = $dayCfg->fetch(PDO::FETCH_ASSOC) ?: ['start_time' => '16:00', 'end_time' => '21:00'];
    $start = swim_minutes((string) $cfg['start_time']);
    $end = swim_minutes((string) $cfg['end_time']);

    $st = $pdo->prepare('SELECT id, manual_delta_min, category_code FROM mod_swim_course_slots WHERE period_id = :p AND teacher_user_id = :u AND day = :d ORDER BY position, id');
    $st->execute([':p' => $period['id'], ':u' => $teacherId, ':d' => $day]);
    $slots = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $refDate = swim_reference_date($period);
    $students = swim_slot_students_on($pdo, array_map(static fn($s) => (int) $s['id'], $slots), $refDate);

    $update = $pdo->prepare('UPDATE mod_swim_course_slots SET position = :pos, start_time = :st, end_time = :et, duration_min = :dur, category_code = :cat, updated_at = :now WHERE id = :id');
    $cursor = $start;
    $position = 0;
    $kept = [];
    foreach ($slots as $slot) {
        $id = (int) $slot['id'];
        $count = count($students[$id] ?? []);
        $duration = max(5, swim_rule_duration($period, $count) + swim_clamp_delta($period, (int) $slot['manual_delta_min']));
        // La categoría se conserva (p. ej. un «Añadir Bloque» con categoría); solo se libera en swim_remove_student
        // cuando la franja se queda sin ninguna alta vigente o futura.
        $category = (string) $slot['category_code'] ?: null;
        $update->execute([':pos' => $position, ':st' => swim_time_from_minutes($cursor), ':et' => swim_time_from_minutes($cursor + $duration), ':dur' => $duration, ':cat' => $category, ':now' => swim_now(), ':id' => $id]);
        $kept[] = ['id' => $id, 'start' => $cursor, 'end' => $cursor + $duration, 'empty' => $count === 0];
        $cursor += $duration;
        $position++;
    }
    // Rellenar hasta el fin de la jornada con franjas vacías.
    $emptyDuration = swim_rule_duration($period, 0);
    $insert = $pdo->prepare('INSERT INTO mod_swim_course_slots (period_id, teacher_user_id, day, position, start_time, end_time, duration_min, manual_delta_min, category_code, created_at, updated_at) VALUES (:p, :u, :d, :pos, :st, :et, :dur, 0, NULL, :now1, :now2)');
    while ($cursor + $emptyDuration <= $end) {
        $insert->execute([':p' => $period['id'], ':u' => $teacherId, ':d' => $day, ':pos' => $position, ':st' => swim_time_from_minutes($cursor), ':et' => swim_time_from_minutes($cursor + $emptyDuration), ':dur' => $emptyDuration, ':now1' => swim_now(), ':now2' => swim_now()]);
        $cursor += $emptyDuration;
        $position++;
    }
    // Si una clase con alumnos desborda la jornada, compactar quitando franjas vacías sin historial
    // anteriores a ella (así las clases vuelven dentro del horario del profesor) y recalcular.
    static $depth = 0;
    $lastFull = null;
    foreach ($kept as $k) {
        if (!$k['empty']) {
            $lastFull = $k;
        }
    }
    if ($lastFull !== null && $lastFull['end'] > $end && $depth < 40) {
        $hist = $pdo->prepare('SELECT (SELECT COUNT(*) FROM mod_swim_slot_students WHERE slot_id = :a) + (SELECT COUNT(*) FROM mod_swim_daily_marks WHERE slot_id = :b)');
        foreach (array_reverse($kept) as $k) {
            if ($k['empty'] && $k['start'] < $lastFull['start']) {
                $hist->execute([':a' => $k['id'], ':b' => $k['id']]);
                if ((int) $hist->fetchColumn() === 0) {
                    $pdo->prepare('DELETE FROM mod_swim_course_slots WHERE id = :id')->execute([':id' => $k['id']]);
                    $depth++;
                    swim_recompute_teacher_day($pdo, $period, $teacherId, $day);
                    $depth--;
                    return;
                }
            }
        }
    }
    // Quitar franjas vacías (sin ningún alumno, ni histórico) que desbordan la jornada.
    $delete = $pdo->prepare('DELETE FROM mod_swim_course_slots WHERE id = :id');
    $hasAny = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students WHERE slot_id = :s');
    $hasMarks = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_daily_marks WHERE slot_id = :s');
    for ($i = count($kept) - 1; $i >= 0; $i--) {
        $slot = $kept[$i];
        if ($slot['end'] <= $end || !$slot['empty']) {
            break;
        }
        $hasAny->execute([':s' => $slot['id']]);
        $hasMarks->execute([':s' => $slot['id']]);
        if ((int) $hasAny->fetchColumn() > 0 || (int) $hasMarks->fetchColumn() > 0) {
            break;
        }
        $delete->execute([':id' => $slot['id']]);
    }
}

/**
 * Horario curso de un periodo para un día: profesores activos con sus franjas y alumnos vigentes.
 * @return list<array{teacher:array,slots:list<array<string,mixed>>}>
 */
function swim_course_day(PDO $pdo, array $period, string $day, ?string $date = null): array
{
    $date ??= swim_reference_date($period);
    $categories = swim_categories($pdo, $period['id']);
    $teachers = swim_period_teachers($pdo, $period['id']);
    $st = $pdo->prepare('SELECT * FROM mod_swim_course_slots WHERE period_id = :p AND day = :d ORDER BY teacher_user_id, position, id');
    $st->execute([':p' => $period['id'], ':d' => $day]);
    $slots = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $students = swim_slot_students_on($pdo, array_map(static fn($s) => (int) $s['id'], $slots), $date);
    $byTeacher = [];
    foreach ($slots as $slot) {
        $id = (int) $slot['id'];
        $list = $students[$id] ?? [];
        $byTeacher[(int) $slot['teacher_user_id']][] = [
            'id' => $id,
            'position' => (int) $slot['position'],
            'start_time' => (string) $slot['start_time'],
            'end_time' => (string) $slot['end_time'],
            'duration_min' => (int) $slot['duration_min'],
            'manual_delta_min' => (int) $slot['manual_delta_min'],
            'category_code' => $slot['category_code'] ?: null,
            'capacity' => swim_slot_capacity($period, $categories, $slot['category_code'] ?: null),
            'student_ids' => array_map(static fn($r) => $r['student_id'], $list),
        ];
    }
    $out = [];
    foreach ($teachers as $teacher) {
        $cfg = $teacher['days'][$day] ?? null;
        if (!$cfg || !$cfg['is_active']) {
            continue;
        }
        // Cascada en memoria con los alumnos vigentes en $date: la duración (20/30/40…) y las horas
        // reflejan las altas y bajas con fecha sin reescribir el horario guardado.
        $list = $byTeacher[$teacher['user_id']] ?? [];
        usort($list, static fn($a, $b) => [$a['position'], $a['id']] <=> [$b['position'], $b['id']]);
        $cursor = swim_minutes((string) $cfg['start_time']);
        foreach ($list as &$s) {
            $dur = max(5, swim_rule_duration($period, count($s['student_ids'])) + swim_clamp_delta($period, (int) $s['manual_delta_min']));
            $s['start_time'] = swim_time_from_minutes($cursor);
            $s['end_time'] = swim_time_from_minutes($cursor + $dur);
            $s['duration_min'] = $dur;
            $s['overtime'] = $s['student_ids'] !== [] && $cursor + $dur > swim_minutes((string) $cfg['end_time']);
            $cursor += $dur;
        }
        unset($s);
        $out[] = ['teacher' => $teacher + ['day' => $cfg], 'slots' => $list];
    }
    return $out;
}

/**
 * Da de alta a un alumno en una franja del horario curso desde $validFrom.
 * Valida categoría del profesor, mezcla de categorías y cupo. Devuelve error legible o null.
 */
function swim_place_student(PDO $pdo, array $period, int $slotId, int $studentId, ?string $validFrom = null, string $source = 'manual', bool $force = false): ?string
{
    $slotSt = $pdo->prepare('SELECT * FROM mod_swim_course_slots WHERE id = :id AND period_id = :p');
    $slotSt->execute([':id' => $slotId, ':p' => $period['id']]);
    $slot = $slotSt->fetch(PDO::FETCH_ASSOC);
    if (!$slot) {
        return 'La franja no existe en este periodo.';
    }
    $student = swim_students_brief($pdo, [$studentId])[$studentId] ?? null;
    if (!$student) {
        return 'El alumno no existe.';
    }
    $categories = swim_categories($pdo, $period['id']);
    $cat = $student['category'];
    if (!$force && !$student['is_active']) {
        return 'El alumno está de baja: reactívalo antes de darle clase.';
    }
    if (!$force && isset($categories[$cat]) && !$categories[$cat]['enabled']) {
        return 'La categoría ' . swim_category_label($categories, $cat) . ' no está habilitada en este periodo.';
    }
    $teacher = null;
    foreach (swim_period_teachers($pdo, $period['id']) as $t) {
        if ($t['user_id'] === (int) $slot['teacher_user_id']) {
            $teacher = $t;
        }
    }
    if (!$teacher) {
        return 'El profesor no pertenece a este periodo.';
    }
    if (!$force && $teacher['specialties'] !== [] && !in_array($cat, $teacher['specialties'], true)) {
        return $teacher['name'] . ' no da clases de ' . swim_category_label($categories, $cat) . '.';
    }
    $validFrom = swim_valid_date($validFrom) ?? max(swim_today(), (string) $period['starts_on']);
    // Filas vigentes desde $validFrom en adelante (incluye altas futuras) para validar mezcla y cupo.
    $overlap = $pdo->prepare('SELECT DISTINCT ss.student_id, s.category FROM mod_swim_slot_students ss INNER JOIN mod_swim_students s ON s.id = ss.student_id WHERE ss.slot_id = :slot AND (ss.valid_until IS NULL OR ss.valid_until >= :vf)');
    $overlap->execute([':slot' => $slotId, ':vf' => $validFrom]);
    $current = $overlap->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($current as $row) {
        if ((int) $row['student_id'] === $studentId) {
            return 'El alumno ya está en esta franja.';
        }
    }
    foreach ($force ? [] : $current as $row) {
        if ((string) $row['category'] !== $cat) {
            return 'La franja es de ' . swim_category_label($categories, (string) $row['category']) . ': no se mezclan categorías.';
        }
    }
    $capacity = swim_slot_capacity($period, $categories, $cat);
    if (!$force && count($current) >= $capacity) {
        return 'La clase está llena (máx. ' . $capacity . ').';
    }
    if (!$force) {
        // Reservas futuras (apoyos, cambios puntuales, recuperaciones) que ya ocupan plaza en fechas concretas.
        $res = $pdo->prepare("SELECT mark_date, COUNT(*) AS n FROM mod_swim_daily_marks WHERE slot_id = :s AND is_extra = 1 AND mark_date >= :vf GROUP BY mark_date");
        $res->execute([':s' => $slotId, ':vf' => $validFrom]);
        foreach ($res->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $onDate = swim_slot_students_on($pdo, [$slotId], (string) $r['mark_date'])[$slotId] ?? [];
            $freeing = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_daily_marks WHERE slot_id = :s AND mark_date = :d AND is_extra = 0 AND status IN ('avisada','cambio')");
            $freeing->execute([':s' => $slotId, ':d' => $r['mark_date']]);
            if (count($onDate) - (int) $freeing->fetchColumn() + (int) $r['n'] + 1 > $capacity) {
                return 'La clase está llena el ' . date('d/m/Y', (int) strtotime((string) $r['mark_date'])) . ' por reasignaciones reservadas (máx. ' . $capacity . '). Elige una fecha de alta posterior o quita la reserva.';
            }
        }
    }
    $ins = $pdo->prepare('INSERT INTO mod_swim_slot_students (slot_id, student_id, valid_from, valid_until, source, created_by_user_id, created_at) VALUES (:s, :st, :vf, NULL, :src, :u, :now)');
    $ins->execute([':s' => $slotId, ':st' => $studentId, ':vf' => $validFrom, ':src' => $source, ':u' => swim_user_id() ?: null, ':now' => swim_now()]);
    $pdo->prepare('UPDATE mod_swim_course_slots SET category_code = :c, updated_at = :now WHERE id = :id')->execute([':c' => $cat, ':now' => swim_now(), ':id' => $slotId]);
    swim_recompute_teacher_day($pdo, $period, (int) $slot['teacher_user_id'], (string) $slot['day']);
    return null;
}

/** Baja de un alumno de una franja a partir de una fecha (el día anterior queda como último día). */
function swim_remove_student(PDO $pdo, array $period, int $slotId, int $studentId, ?string $fromDate = null): void
{
    $fromDate = swim_valid_date($fromDate) ?? swim_today();
    $lastDay = date('Y-m-d', strtotime($fromDate . ' -1 day'));
    // Altas que aún no habían empezado: se borran. Vigentes: se cierran.
    $pdo->prepare('DELETE FROM mod_swim_slot_students WHERE slot_id = :s AND student_id = :st AND valid_from >= :d')->execute([':s' => $slotId, ':st' => $studentId, ':d' => $fromDate]);
    $pdo->prepare('UPDATE mod_swim_slot_students SET valid_until = :last WHERE slot_id = :s AND student_id = :st AND (valid_until IS NULL OR valid_until >= :d)')->execute([':last' => $lastDay, ':s' => $slotId, ':st' => $studentId, ':d' => $fromDate]);
    $left = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students WHERE slot_id = :s AND (valid_until IS NULL OR valid_until >= :d)');
    $left->execute([':s' => $slotId, ':d' => $fromDate]);
    if ((int) $left->fetchColumn() === 0) {
        $pdo->prepare('UPDATE mod_swim_course_slots SET category_code = NULL, updated_at = :now WHERE id = :id')->execute([':now' => swim_now(), ':id' => $slotId]);
    }
    $slot = $pdo->prepare('SELECT teacher_user_id, day FROM mod_swim_course_slots WHERE id = :id');
    $slot->execute([':id' => $slotId]);
    if ($row = $slot->fetch(PDO::FETCH_ASSOC)) {
        swim_recompute_teacher_day($pdo, $period, (int) $row['teacher_user_id'], (string) $row['day']);
    }
}

/* ───────────────────────── Horario de uso diario ───────────────────────── */

/** Estados de marca diaria. */
function swim_mark_statuses(): array
{
    return [
        'presente' => 'Presente',
        'ausente' => 'Ausente',
        'justificado' => 'Justificado',
        'retraso' => 'Retraso',
        'avisada' => 'No asistencia avisada',
        'cambio' => 'Cambio puntual (sale)',
        'reservado' => 'Reservado (apoyo / cambio)',
    ];
}

/** Estados que liberan la plaza del alumno habitual ese día. */
function swim_freeing_statuses(): array
{
    return ['avisada', 'cambio'];
}

/**
 * Proyección del horario de un día concreto: franjas de todos los profesores activos,
 * alumnos habituales (con su marca), extras (apoyo / cambio puntual) y plazas libres.
 * @return array{date:string,day:?string,period:?array,teachers:list<array<string,mixed>>,totals:array<string,int>}
 */
function swim_day_projection(PDO $pdo, string $date): array
{
    $date = swim_valid_date($date) ?? swim_today();
    $day = swim_day_letter_for_date($date);
    $result = ['date' => $date, 'day' => $day, 'period' => null, 'teachers' => [], 'totals' => ['slots' => 0, 'regulares' => 0, 'avisadas' => 0, 'libres' => 0, 'extras' => 0, 'presentes' => 0, 'ausentes' => 0, 'pendientes' => 0]];
    $period = swim_period_for_date($pdo, $date);
    if (!$period || $day === null || !in_array($day, $period['weekdays_list'], true)) {
        $result['period'] = $period;
        return $result;
    }
    $closed = swim_period_closed_dates($period);
    if (isset($closed[$date])) {
        $result['period'] = $period;
        $result['closed'] = $closed[$date] !== '' ? $closed[$date] : 'Día no lectivo';
        return $result;
    }
    $result['period'] = $period;
    $categories = swim_categories($pdo, $period['id']);
    $course = swim_course_day($pdo, $period, $day, $date);
    $slotIds = [];
    foreach ($course as $col) {
        foreach ($col['slots'] as $slot) {
            $slotIds[] = $slot['id'];
        }
    }
    $marks = [];
    if ($slotIds !== []) {
        $in = implode(',', array_map('intval', $slotIds));
        $st = $pdo->prepare("SELECT * FROM mod_swim_daily_marks WHERE mark_date = :d AND slot_id IN ($in)");
        $st->execute([':d' => $date]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $m) {
            $marks[(int) $m['slot_id']][(int) $m['student_id']] = $m;
        }
    }
    foreach ($course as $col) {
        $teacher = $col['teacher'];
        $absent = swim_teacher_absent_on($pdo, $teacher['user_id'], $date);
        // Disponibilidad de esta semana (2.2.0): día libre o jornada distinta a la del periodo.
        $cfgOn = swim_teacher_cfg_on($pdo, $period, $teacher, $date);
        $weekOff = $cfgOn === null;
        $absent = $absent || $weekOff;
        $teacher['week_override'] = $cfgOn['week_override'] ?? $weekOff;
        $teacher['week_hours'] = $cfgOn !== null ? [$cfgOn['start_time'], $cfgOn['end_time']] : null;
        $teacher['week_off'] = $weekOff;
        $teacher['week_notes'] = $cfgOn['week_notes'] ?? ($weekOff ? (string) (swim_week_overrides($pdo, (int) $period['id'], swim_week_start($date))[$teacher['user_id']][$day]['notes'] ?? '') : '');
        $slotsOut = [];
        foreach ($col['slots'] as $slot) {
            $outside = $cfgOn !== null && !empty($cfgOn['week_override'])
                && (swim_minutes($slot['start_time']) < swim_minutes((string) $cfgOn['start_time']) || swim_minutes($slot['end_time']) > swim_minutes((string) $cfgOn['end_time']));
            $slotMarks = $marks[$slot['id']] ?? [];
            $regular = [];
            $occupied = 0;
            foreach ($slot['student_ids'] as $sid) {
                $mark = $slotMarks[$sid] ?? null;
                $status = $mark ? (string) $mark['status'] : 'pendiente';
                if (!in_array($status, swim_freeing_statuses(), true)) {
                    $occupied++;
                }
                $regular[] = ['student_id' => $sid, 'status' => $status, 'notes' => (string) ($mark['notes'] ?? '')];
                unset($slotMarks[$sid]);
            }
            $extras = [];
            foreach ($slotMarks as $sid => $mark) {
                if ((int) $mark['is_extra'] === 1) {
                    $extras[] = ['student_id' => (int) $sid, 'status' => (string) $mark['status'], 'kind' => (string) ($mark['extra_kind'] ?? 'apoyo'), 'proposal_id' => $mark['proposal_id'] !== null ? (int) $mark['proposal_id'] : null, 'origin_slot_id' => $mark['origin_slot_id'] !== null ? (int) $mark['origin_slot_id'] : null];
                    $occupied++;
                }
            }
            $capacity = $slot['category_code'] ? swim_slot_capacity($period, $categories, $slot['category_code']) : $period['default_capacity'];
            $free = ($slot['student_ids'] === [] && $extras === []) || $outside || $absent ? 0 : max(0, $capacity - $occupied);
            $avisadas = count(array_filter($regular, static fn($r) => in_array($r['status'], swim_freeing_statuses(), true)));
            $slotsOut[] = $slot + ['regular' => $regular, 'extras' => $extras, 'free' => $free, 'freed_by_notice' => $avisadas, 'capacity' => $capacity, 'outside_week_hours' => $outside];
            if ($slot['student_ids'] !== [] || $extras !== []) {
                $result['totals']['slots']++;
            }
            $result['totals']['regulares'] += count($regular);
            $result['totals']['avisadas'] += $avisadas;
            $result['totals']['extras'] += count($extras);
            $result['totals']['libres'] += $free;
            foreach (array_merge($regular, $extras) as $r) {
                if ($r['status'] === 'presente' || $r['status'] === 'retraso') {
                    $result['totals']['presentes']++;
                } elseif ($r['status'] === 'ausente') {
                    $result['totals']['ausentes']++;
                } elseif ($r['status'] === 'pendiente' || $r['status'] === 'reservado') {
                    $result['totals']['pendientes']++;
                }
            }
        }
        $result['teachers'][] = ['teacher' => $teacher, 'absent' => $absent, 'slots' => $slotsOut];
    }
    return $result;
}

/**
 * Guarda (upsert) una marca diaria. $extra: is_extra, extra_kind, proposal_id, origin_slot_id, notes, source.
 */
function swim_mark_set(PDO $pdo, string $date, int $slotId, int $studentId, string $status, array $extra = []): void
{
    $sel = $pdo->prepare('SELECT id FROM mod_swim_daily_marks WHERE mark_date = :d AND slot_id = :s AND student_id = :st');
    $sel->execute([':d' => $date, ':s' => $slotId, ':st' => $studentId]);
    $id = (int) ($sel->fetchColumn() ?: 0);
    $params = [
        ':status' => $status,
        ':is_extra' => (int) ($extra['is_extra'] ?? 0),
        ':kind' => $extra['extra_kind'] ?? null,
        ':proposal' => isset($extra['proposal_id']) ? (int) $extra['proposal_id'] : null,
        ':origin' => isset($extra['origin_slot_id']) ? (int) $extra['origin_slot_id'] : null,
        ':notes' => isset($extra['notes']) ? mb_substr((string) $extra['notes'], 0, 500) : null,
        ':source' => (string) ($extra['source'] ?? 'staff'),
        ':user' => swim_user_id() ?: null,
        ':now' => swim_now(),
    ];
    if ($id > 0) {
        $keepExtra = array_key_exists('is_extra', $extra);
        $sql = 'UPDATE mod_swim_daily_marks SET status = :status, notes = COALESCE(:notes, notes), source = :source, recorded_by_user_id = :user, updated_at = :now'
            . ($keepExtra ? ', is_extra = :is_extra, extra_kind = :kind, proposal_id = :proposal, origin_slot_id = :origin' : '')
            . ' WHERE id = :id';
        if (!$keepExtra) {
            unset($params[':is_extra'], $params[':kind'], $params[':proposal'], $params[':origin']);
        }
        $params[':id'] = $id;
        $pdo->prepare($sql)->execute($params);
        return;
    }
    $params[':d'] = $date;
    $params[':s'] = $slotId;
    $params[':st'] = $studentId;
    $params[':now2'] = swim_now();
    $pdo->prepare('INSERT INTO mod_swim_daily_marks (mark_date, slot_id, student_id, status, is_extra, extra_kind, proposal_id, origin_slot_id, notes, source, recorded_by_user_id, created_at, updated_at) VALUES (:d, :s, :st, :status, :is_extra, :kind, :proposal, :origin, :notes, :source, :user, :now, :now2)')->execute($params);
}

function swim_mark_delete(PDO $pdo, string $date, int $slotId, int $studentId): void
{
    $pdo->prepare('DELETE FROM mod_swim_daily_marks WHERE mark_date = :d AND slot_id = :s AND student_id = :st')->execute([':d' => $date, ':s' => $slotId, ':st' => $studentId]);
}

/** Franja habitual de un alumno para una fecha (null si no tiene clase ese día). */
function swim_student_slot_on(PDO $pdo, int $studentId, string $date): ?array
{
    $period = swim_period_for_date($pdo, $date);
    $day = swim_day_letter_for_date($date);
    if (!$period || !$day) {
        return null;
    }
    $st = $pdo->prepare('SELECT cs.* FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE ss.student_id = :st AND cs.period_id = :p AND cs.day = :d AND ss.valid_from <= :d1 AND (ss.valid_until IS NULL OR ss.valid_until >= :d2) LIMIT 1');
    $st->execute([':st' => $studentId, ':p' => $period['id'], ':d' => $day, ':d1' => $date, ':d2' => $date]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Plazas libres (huecos) en una fecha, opcionalmente filtradas por categoría compatible.
 * @return list<array{slot_id:int,teacher_user_id:int,teacher:string,color:string,start_time:string,end_time:string,category_code:?string,free:int,freed_by_notice:int}>
 */
function swim_free_spots(PDO $pdo, string $date, ?string $categoryCode = null): array
{
    $proj = swim_day_projection($pdo, $date);
    $out = [];
    foreach ($proj['teachers'] as $col) {
        if ($col['absent']) {
            continue;
        }
        foreach ($col['slots'] as $slot) {
            if ($slot['free'] <= 0) {
                continue;
            }
            if ($categoryCode !== null && $categoryCode !== '' && $slot['category_code'] && $slot['category_code'] !== $categoryCode) {
                continue;
            }
            if ($categoryCode && $col['teacher']['specialties'] !== [] && !in_array($categoryCode, $col['teacher']['specialties'], true)) {
                continue;
            }
            $out[] = [
                'slot_id' => $slot['id'], 'teacher_user_id' => $col['teacher']['user_id'], 'teacher' => $col['teacher']['name'], 'color' => $col['teacher']['color'],
                'start_time' => $slot['start_time'], 'end_time' => $slot['end_time'], 'category_code' => $slot['category_code'],
                'free' => $slot['free'], 'freed_by_notice' => $slot['freed_by_notice'],
            ];
        }
    }
    return $out;
}

/* ───────────────────────── Cribado (pre-horario) ───────────────────────── */

/**
 * Clases por bloque del cribado. Como en el prototipo «Pre-horario y Cribado», cada bloque
 * (profesor × franja maestra) es UNA clase: admite como máximo el cupo de su categoría y no mezcla.
 */
function swim_slots_per_franja(array $period, string $hora, string $fin): int
{
    return 1;
}

/**
 * ¿Cabe un alumno más de la categoría $cat en un bloque (profesor, día, franja) con estos recuentos?
 * Cada categoría ocupa ceil(n/cupo) franjas de clase; el total no puede superar las que caben.
 * @param array<string,int> $countsByCategory
 */
function swim_franja_fits(array $period, array $categories, array $countsByCategory, string $cat, int $slotsAvailable): bool
{
    foreach ($countsByCategory as $code => $n) {
        if ((string) $code !== $cat && (int) $n > 0) {
            return false; // no se mezclan categorías en un bloque
        }
    }
    $cap = swim_slot_capacity($period, $categories, $cat);
    return (int) ($countsByCategory[$cat] ?? 0) + 1 <= $cap * max(1, $slotsAvailable);
}

/**
 * Motor de autoasignación del cribado.
 * Pendientes = alumnos del periodo con días pedidos sin asignar. Para cada día pedido busca
 * profesor activo ese día, con la especialidad, contrato vigente, turno encendido y franja maestra
 * activa; respeta cupo por categoría sin mezclar; elige la franja más cercana a la hora pedida.
 * @return array{assigned:int,students:int,unplaced:int}
 */
function swim_cribado_autoassign(PDO $pdo, array $period, ?int $limit = null, ?string $date = null, ?array $onlyStudentIds = null): array
{
    $date = swim_valid_date($date);
    $only = $onlyStudentIds !== null ? array_flip(array_map('intval', $onlyStudentIds)) : null;
    $categories = swim_categories($pdo, $period['id']);
    $teachers = swim_period_teachers($pdo, $period['id']);
    $pending = $pdo->prepare("SELECT ps.student_id, ps.requested_days, ps.requested_time_start, s.category, s.special_need FROM mod_swim_period_students ps INNER JOIN mod_swim_students s ON s.id = ps.student_id WHERE ps.period_id = :p AND ps.status IN ('pendiente','excedente') AND s.is_active = 1 ORDER BY ps.id");
    $pending->execute([':p' => $period['id']]);
    $rows = $pending->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $assignSt = $pdo->prepare('SELECT a.student_id, a.teacher_user_id, a.day, a.franja, s.category FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p');
    $assignSt->execute([':p' => $period['id']]);
    $load = [];
    $assignedDays = [];
    $placedAt = [];
    foreach ($assignSt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $a) {
        $key = $a['teacher_user_id'] . '|' . $a['day'] . '|' . $a['franja'];
        $load[$key][(string) $a['category']] = ($load[$key][(string) $a['category']] ?? 0) + 1;
        $assignedDays[(int) $a['student_id']][(string) $a['day']] = true;
        $placedAt[(int) $a['student_id']][(string) $a['day']] = $key;
    }
    // Hermanos / vinculados: el motor intenta ponerlos juntos (motor de puntuación del prototipo Vercel).
    $siblings = [];
    foreach ($pdo->query('SELECT student_id, linked_student_id FROM mod_swim_student_links')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $l) {
        $siblings[(int) $l['student_id']][] = (int) $l['linked_student_id'];
        $siblings[(int) $l['linked_student_id']][] = (int) $l['student_id'];
    }
    $centerByDay = [];
    foreach ($period['weekdays_list'] as $d) {
        $centerByDay[$d] = swim_center_slots($pdo, $period, $d);
    }
    $insert = $pdo->prepare("INSERT INTO mod_swim_cribado_assignments (period_id, student_id, teacher_user_id, day, franja, source, created_by_user_id, created_at) VALUES (:p, :s, :t, :d, :f, 'auto', :u, :now)");
    $mark = $pdo->prepare('UPDATE mod_swim_period_students SET status = :st, reject_reason = :r, updated_at = :now WHERE period_id = :p AND student_id = :s');

    $processed = 0;
    $assigned = 0;
    $unplaced = 0;
    $placedStudents = 0;
    foreach ($rows as $row) {
        $sid = (int) $row['student_id'];
        if ($only !== null && !isset($only[$sid])) {
            continue;
        }
        $days = array_values(array_intersect(swim_parse_days((string) $row['requested_days']), $period['weekdays_list']));
        $todo = array_values(array_filter($days, static fn($d) => empty($assignedDays[$sid][$d])));
        if ($todo === []) {
            continue;
        }
        if ($limit !== null && $placedStudents >= $limit) {
            break; // «Asignar N» = N alumnos colocados; los que no caben no consumen el cupo
        }
        $processed++;
        $cat = (string) $row['category'];
        if (isset($categories[$cat]) && !$categories[$cat]['enabled']) {
            $mark->execute([':st' => 'excedente', ':r' => 'Categoría no habilitada en el periodo', ':now' => swim_now(), ':p' => $period['id'], ':s' => $sid]);
            $unplaced++;
            continue;
        }
        $placedBefore = $assigned;
        $wanted = swim_valid_time((string) ($row['requested_time_start'] ?? '')) ?? null;
        $hasNeed = trim((string) ($row['special_need'] ?? '')) !== '';
        $reason = null;
        foreach ($todo as $day) {
            $best = null;
            $bestScore = PHP_INT_MIN;
            $why = 'Sin profesor con la especialidad ese día';
            foreach ($teachers as $t) {
                $cfg = $t['days'][$day] ?? null;
                if (!$cfg || !$cfg['is_active']) {
                    continue;
                }
                if (($t['contract_from'] && $t['contract_from'] > ($date ?? $period['ends_on'])) || ($t['contract_until'] && $t['contract_until'] < ($date ?? $period['starts_on']))) {
                    continue; // contrato no vigente (en la fecha del cuadrante si se indica)
                }
                if ($t['specialties'] !== [] && !in_array($cat, $t['specialties'], true)) {
                    continue;
                }
                $why = 'Cupo máximo saturado en las franjas compatibles';
                foreach ($centerByDay[$day] ?? [] as $franja) {
                    if (!$franja['activa']) {
                        continue;
                    }
                    $fStart = swim_minutes($franja['hora']);
                    $morning = $fStart < 14 * 60;
                    if (($morning && !$cfg['shift_morning']) || (!$morning && !$cfg['shift_afternoon'])) {
                        continue;
                    }
                    if ($fStart < swim_minutes($cfg['start_time']) - 60 || swim_minutes($franja['fin']) > swim_minutes($cfg['end_time']) + 60) {
                        continue;
                    }
                    $key = $t['user_id'] . '|' . $day . '|' . $franja['hora'];
                    $slotsAvailable = swim_slots_per_franja($period, $franja['hora'], $franja['fin']);
                    if (!swim_franja_fits($period, $categories, $load[$key] ?? [], $cat, $slotsAvailable)) {
                        continue;
                    }
                    // Puntuación (mayor es mejor): parte de 100, −8 por alumno ya en el bloque, +20 si la hora pedida
                    // cae en el bloque, +15 por el día pedido, +15 si un hermano está en el mismo bloque (+8 mismo día
                    // y franja con otro profesor), −25 si tiene necesidad especial y el profesor no es de Terapia;
                    // la distancia a la hora pedida desempata.
                    $score = 100 - 8 * array_sum($load[$key] ?? []) + 15;
                    if ($wanted !== null && swim_minutes($wanted) >= $fStart && swim_minutes($wanted) < swim_minutes($franja['fin'])) {
                        $score += 20;
                    }
                    foreach ($siblings[$sid] ?? [] as $sib) {
                        $sibKey = $placedAt[$sib][$day] ?? null;
                        if ($sibKey === $key) {
                            $score += 15;
                            break;
                        }
                        if ($sibKey !== null && str_ends_with($sibKey, '|' . $day . '|' . $franja['hora'])) {
                            $score += 8;
                        } elseif ($sibKey !== null && !str_starts_with($sibKey, $t['user_id'] . '|')) {
                            $score -= 10;
                        }
                    }
                    if ($hasNeed && !in_array('terapia', $t['specialties'], true)) {
                        $score -= 25;
                    }
                    $score = $score * 1000 - ($wanted !== null ? abs($fStart - swim_minutes($wanted)) : 0);
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $best = ['teacher' => $t['user_id'], 'franja' => $franja['hora'], 'key' => $key];
                    }
                }
            }
            if ($best) {
                $insert->execute([':p' => $period['id'], ':s' => $sid, ':t' => $best['teacher'], ':d' => $day, ':f' => $best['franja'], ':u' => swim_user_id() ?: null, ':now' => swim_now()]);
                $load[$best['key']][$cat] = ($load[$best['key']][$cat] ?? 0) + 1;
                $assignedDays[$sid][$day] = true;
                $placedAt[$sid][$day] = $best['key'];
                $assigned++;
            } else {
                $reason = $why . ' (' . (swim_days()[$day] ?? $day) . ')';
            }
        }
        if ($assigned > $placedBefore) {
            $placedStudents++;
        }
        $complete = count(array_filter($days, static fn($d) => !empty($assignedDays[$sid][$d]))) === count($days);
        $mark->execute([':st' => $complete ? 'encuadrado' : ($reason ? 'excedente' : 'pendiente'), ':r' => $complete ? null : $reason, ':now' => swim_now(), ':p' => $period['id'], ':s' => $sid]);
        if (!$complete) {
            $unplaced++;
        }
    }
    return ['assigned' => $assigned, 'students' => $placedStudents, 'processed' => $processed, 'unplaced' => $unplaced];
}

/** Recalcula el estado (pendiente/encuadrado) de un alumno del periodo tras asignar/retirar a mano. */
function swim_refresh_period_student(PDO $pdo, array $period, int $studentId): void
{
    $st = $pdo->prepare('SELECT requested_days FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
    $st->execute([':p' => $period['id'], ':s' => $studentId]);
    $raw = $st->fetchColumn();
    if ($raw === false) {
        return;
    }
    $days = array_values(array_intersect(swim_parse_days((string) $raw), $period['weekdays_list']));
    $a = $pdo->prepare('SELECT day FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s');
    $a->execute([':p' => $period['id'], ':s' => $studentId]);
    $have = array_map('strval', $a->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $complete = $days !== [] && array_diff($days, $have) === [];
    if (!$complete && $have !== [] && $days === []) {
        $complete = true;
    }
    $prev = $pdo->prepare('SELECT status FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
    $prev->execute([':p' => $period['id'], ':s' => $studentId]);
    $prevStatus = (string) ($prev->fetchColumn() ?: '');
    if ($prevStatus === 'baja') {
        return;
    }
    // Un excedente sigue siéndolo (con su motivo) mientras no quede completo.
    $status = $complete ? 'encuadrado' : ($prevStatus === 'excedente' ? 'excedente' : 'pendiente');
    $pdo->prepare('UPDATE mod_swim_period_students SET status = :st, reject_reason = CASE WHEN :st2 = \'encuadrado\' THEN NULL ELSE reject_reason END, updated_at = :now WHERE period_id = :p AND student_id = :s')
        ->execute([':st' => $status, ':st2' => $status, ':now' => swim_now(), ':p' => $period['id'], ':s' => $studentId]);
}

/**
 * Consolida el cribado en el horario curso: cada alumno asignado (profesor, día, franja maestra) se coloca
 * en una franja de clase del profesor cuya hora cae dentro de la franja maestra (misma categoría con hueco
 * o vacía). Es aditivo: no toca alumnos ya colocados.
 * @return array{placed:int,skipped:int,errors:list<string>}
 */
function swim_consolidate_cribado(PDO $pdo, array $period, ?string $validFrom = null): array
{
    $validFrom = swim_valid_date($validFrom) ?? max(swim_today(), (string) $period['starts_on']);
    try {
        $st = $pdo->prepare('SELECT a.student_id, a.teacher_user_id, a.day, a.franja, a.forced, s.category, s.first_name FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p ORDER BY a.teacher_user_id, a.day, a.franja, s.category, a.id');
        $st->execute([':p' => $period['id']]);
    } catch (Throwable) { // sin la migración 000008 no existe la columna forced
        $st = $pdo->prepare('SELECT a.student_id, a.teacher_user_id, a.day, a.franja, 0 AS forced, s.category, s.first_name FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p ORDER BY a.teacher_user_id, a.day, a.franja, s.category, a.id');
        $st->execute([':p' => $period['id']]);
    }
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $placed = 0;
    $skipped = 0;
    $errors = [];
    $already = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE ss.student_id = :s AND cs.period_id = :p AND cs.day = :d AND (ss.valid_until IS NULL OR ss.valid_until >= :vf)');
    $touched = [];
    $centerCache = [];
    $slotsSt = $pdo->prepare('SELECT id, start_time, category_code FROM mod_swim_course_slots WHERE period_id = :p AND teacher_user_id = :t AND day = :d ORDER BY position, id');
    foreach ($rows as $row) {
        $sid = (int) $row['student_id'];
        $tid = (int) $row['teacher_user_id'];
        $day = (string) $row['day'];
        $already->execute([':s' => $sid, ':p' => $period['id'], ':d' => $day, ':vf' => $validFrom]);
        if ((int) $already->fetchColumn() > 0) {
            $skipped++;
            continue;
        }
        if (!isset($touched[$tid . '|' . $day])) {
            swim_recompute_teacher_day($pdo, $period, $tid, $day);
            $touched[$tid . '|' . $day] = true;
        }
        $center = null;
        $centerCache[$day] ??= swim_center_slots($pdo, $period, $day);
        foreach ($centerCache[$day] as $c) {
            if ($c['hora'] === (string) $row['franja']) {
                $center = $c;
            }
        }
        $winStart = swim_minutes((string) $row['franja']);
        $winEnd = $center ? swim_minutes($center['fin']) : $winStart + 120;
        $slotsSt->execute([':p' => $period['id'], ':t' => $tid, ':d' => $day]);
        $slots = $slotsSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $candidates = [];
        foreach ($slots as $slot) {
            $m = swim_minutes((string) $slot['start_time']);
            $inWindow = $m >= $winStart && $m < $winEnd;
            $candidates[] = ['id' => (int) $slot['id'], 'rank' => $inWindow ? 0 : ($m >= $winEnd ? 1 : 2), 'm' => $m, 'cat' => (string) ($slot['category_code'] ?? '')];
        }
        usort($candidates, static fn($a, $b) => [$a['rank'], $a['cat'] === (string) $row['category'] ? 0 : 1, $a['m']] <=> [$b['rank'], $b['cat'] === (string) $row['category'] ? 0 : 1, $b['m']]);
        $ok = false;
        foreach ($candidates as $cand) {
            if (swim_place_student($pdo, $period, $cand['id'], $sid, $validFrom, 'cribado', (int) ($row['forced'] ?? 0) === 1) === null) {
                $ok = true;
                $placed++;
                break;
            }
        }
        if (!$ok) {
            // Añade una franja nueva al final de la jornada y reintenta.
            $pos = count($slots);
            $dur = swim_rule_duration($period, 0);
            $last = end($slots);
            $startAt = $last ? swim_time_add((string) $last['start_time'], 40) : '16:00';
            $pdo->prepare('INSERT INTO mod_swim_course_slots (period_id, teacher_user_id, day, position, start_time, end_time, duration_min, manual_delta_min, category_code, created_at, updated_at) VALUES (:p, :t, :d, :pos, :st, :et, :dur, 0, NULL, :n1, :n2)')
                ->execute([':p' => $period['id'], ':t' => $tid, ':d' => $day, ':pos' => $pos, ':st' => $startAt, ':et' => swim_time_add($startAt, $dur), ':dur' => $dur, ':n1' => swim_now(), ':n2' => swim_now()]);
            $newId = (int) $pdo->lastInsertId();
            $err = swim_place_student($pdo, $period, $newId, $sid, $validFrom, 'cribado', (int) ($row['forced'] ?? 0) === 1);
            if ($err === null) {
                $placed++;
            } else {
                $errors[] = (string) $row['first_name'] . ': ' . $err;
            }
        }
    }
    try {
        $empty = $pdo->prepare('SELECT d.user_id, d.day FROM mod_swim_period_teacher_days d INNER JOIN mod_swim_period_teachers t ON t.period_id = d.period_id AND t.user_id = d.user_id WHERE d.period_id = :p AND d.is_active = 1 AND NOT EXISTS (SELECT 1 FROM mod_swim_course_slots s WHERE s.period_id = d.period_id AND s.teacher_user_id = d.user_id AND s.day = d.day)');
        $empty->execute([':p' => $period['id']]);
        foreach ($empty->fetchAll(PDO::FETCH_ASSOC) ?: [] as $e) {
            if (in_array((string) $e['day'], $period['weekdays_list'], true)) {
                swim_recompute_teacher_day($pdo, $period, (int) $e['user_id'], (string) $e['day']);
            }
        }
    } catch (Throwable $e) {
        error_log('escuela_natacion consolidate empty days: ' . $e->getMessage());
    }
    return ['placed' => $placed, 'skipped' => $skipped, 'errors' => $errors];
}

/* ───────────────────────── Importación de ficheros ───────────────────────── */

/**
 * Lee un fichero de hoja de cálculo o datos y devuelve filas asociativas (cabecera → valor).
 * Soporta .xlsx (primera hoja), .csv/.txt (auto ; , tab), .json (array de objetos) y .xml.
 * @return array{rows:list<array<string,string>>,error:?string}
 */
function swim_parse_file(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    try {
        return match ($ext) {
            'xlsx' => ['rows' => swim_parse_xlsx($path), 'error' => null],
            'csv', 'txt' => ['rows' => swim_parse_csv((string) file_get_contents($path)), 'error' => null],
            'json' => ['rows' => swim_parse_json((string) file_get_contents($path)), 'error' => null],
            'xml' => ['rows' => swim_parse_xml((string) file_get_contents($path)), 'error' => null],
            'xls' => ['rows' => [], 'error' => 'El formato .xls antiguo no está soportado: guarda el fichero como .xlsx o .csv.'],
            default => ['rows' => [], 'error' => 'Formato no soportado. Usa Excel (.xlsx), CSV, JSON o XML.'],
        };
    } catch (Throwable $e) {
        return ['rows' => [], 'error' => 'No se pudo leer el fichero: ' . $e->getMessage()];
    }
}

/** @return list<array<string,string>> */
function swim_rows_from_matrix(array $matrix): array
{
    $matrix = array_values(array_filter($matrix, static fn($r) => is_array($r) && implode('', array_map('strval', $r)) !== ''));
    if (count($matrix) < 2) {
        return [];
    }
    $header = array_map(static fn($h) => trim((string) $h), array_shift($matrix));
    $out = [];
    foreach ($matrix as $row) {
        $assoc = [];
        foreach ($header as $i => $h) {
            if ($h === '') {
                $h = 'col_' . ($i + 1);
            }
            $assoc[$h] = trim((string) ($row[$i] ?? ''));
        }
        $out[] = $assoc;
    }
    return $out;
}

/** @return list<array<string,string>> */
function swim_parse_csv(string $content): array
{
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
    }
    $firstLine = strtok($content, "\n") ?: '';
    $delims = [';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")];
    arsort($delims);
    $delim = (string) array_key_first($delims);
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $content);
    rewind($handle);
    $matrix = [];
    while (($row = fgetcsv($handle, 0, $delim, '"', '')) !== false) {
        $matrix[] = $row;
    }
    fclose($handle);
    return swim_rows_from_matrix($matrix);
}

/** @return list<array<string,string>> */
function swim_parse_json(string $content): array
{
    $data = json_decode($content, true);
    if (is_array($data) && isset($data['alumnos']) && is_array($data['alumnos'])) {
        $data = $data['alumnos'];
    }
    if (!is_array($data)) {
        return [];
    }
    $out = [];
    foreach ($data as $item) {
        if (!is_array($item)) {
            continue;
        }
        $row = [];
        foreach ($item as $k => $v) {
            $k = (string) $k;
            if ($k === 'extraData' && is_array($v)) {
                foreach ($v as $ek => $ev) {
                    $row[(string) $ek] = is_scalar($ev) ? trim((string) $ev) : swim_json($ev);
                }
                continue;
            }
            if ($k === 'contacts' && is_array($v)) {
                $c = is_array($v[0] ?? null) ? $v[0] : [];
                $row['tutor'] = trim((string) ($c['name'] ?? ''));
                $row['telefono'] = trim((string) ($c['phone'] ?? ''));
                $row['email'] = trim((string) ($c['email'] ?? ''));
                continue;
            }
            if ($k === 'linkedIds') {
                continue;
            }
            if (is_array($v)) {
                $flat = array_filter($v, 'is_scalar');
                $row[$k] = count($flat) === count($v) ? implode(',', array_map('strval', $v)) : swim_json($v);
                continue;
            }
            $row[$k] = trim((string) $v);
        }
        if (isset($row['age'], $row['ageUnit']) && str_contains(mb_strtolower($row['ageUnit']), 'mes')) {
            $row['age'] = $row['age'] . ' meses';
            unset($row['ageUnit']);
        }
        $out[] = $row;
    }
    return $out;
}

/** @return list<array<string,string>> */
function swim_parse_xml(string $content): array
{
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NONET);
    libxml_use_internal_errors($prev);
    if (!$xml) {
        return [];
    }
    $out = [];
    foreach (['student', 'alumno', 'row', 'item', 'record', 'inscripcion'] as $tag) {
        foreach ($xml->xpath('//' . $tag) ?: [] as $node) {
            $row = [];
            foreach ($node->attributes() as $k => $v) {
                $row[(string) $k] = trim((string) $v);
            }
            foreach ($node->children() as $child) {
                $row[$child->getName()] = trim((string) $child);
            }
            if ($row !== []) {
                $out[] = $row;
            }
        }
        if ($out !== []) {
            break;
        }
    }
    return $out;
}

/** Lector XLSX mínimo (sin dependencias): primera hoja, cadenas compartidas y valores en línea. @return list<array<string,string>> */
function swim_parse_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive no disponible');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('El fichero no es un Excel válido');
    }
    $shared = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if (is_string($sharedXml)) {
        $sx = simplexml_load_string($sharedXml, 'SimpleXMLElement', LIBXML_NONET);
        if ($sx) {
            foreach ($sx->si as $si) {
                if (isset($si->t)) {
                    $shared[] = (string) $si->t;
                } else {
                    $txt = '';
                    foreach ($si->r as $r) {
                        $txt .= (string) $r->t;
                    }
                    $shared[] = $txt;
                }
            }
        }
    }
    $sheetName = 'xl/worksheets/sheet1.xml';
    $wb = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if (is_string($wb) && is_string($rels)) {
        $wbx = simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NONET);
        $relx = simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET);
        if ($wbx && $relx && isset($wbx->sheets->sheet[0])) {
            $rid = (string) $wbx->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($relx->Relationship as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = ltrim((string) $rel['Target'], '/');
                    $sheetName = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
        }
    }
    $sheet = $zip->getFromName($sheetName);
    $zip->close();
    if (!is_string($sheet)) {
        return [];
    }
    $sx = simplexml_load_string($sheet, 'SimpleXMLElement', LIBXML_NONET);
    if (!$sx) {
        return [];
    }
    $matrix = [];
    foreach ($sx->sheetData->row as $row) {
        $cells = [];
        foreach ($row->c as $c) {
            $ref = (string) $c['r'];
            $col = 0;
            if (preg_match('/^([A-Z]+)/', $ref, $m)) {
                foreach (str_split($m[1]) as $ch) {
                    $col = $col * 26 + (ord($ch) - 64);
                }
                $col--;
            } else {
                $col = count($cells);
            }
            $type = (string) $c['t'];
            if ($type === 's') {
                $val = $shared[(int) $c->v] ?? '';
            } elseif ($type === 'inlineStr') {
                $val = (string) ($c->is->t ?? '');
            } else {
                $val = (string) $c->v;
            }
            $cells[$col] = $val;
        }
        if ($cells !== []) {
            $max = max(array_keys($cells));
            $line = [];
            for ($i = 0; $i <= $max; $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $matrix[] = $line;
        }
    }
    return swim_rows_from_matrix($matrix);
}

/**
 * Normaliza una fila importada a los campos del alumno por coincidencia aproximada de cabeceras
 * (como el prototipo de Cribado). Las columnas no reconocidas van a 'extra'.
 * @return array{ref:string,first_name:string,last_name:string,age_years:?int,age_months:?int,category_text:string,days:list<string>,time_start:?string,time_end:?string,experience:string,special_need:string,phone:string,email:string,tutor:string,extra:array<string,string>}
 */
function swim_map_student_row(array $row): array
{
    $norm = static fn(string $v): string => strtr(mb_strtolower(trim($v), 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', '_' => ' ']);
    $fields = [
        'ref' => ['id playoff', 'playoff', 'referencia', 'ref', 'codigo', 'id alumno', 'id'],
        'last_name' => ['apellidos', 'apellido', 'surname', 'last name'],
        'first_name' => ['nombre', 'name', 'alumno', 'first name', 'nombres'],
        'age' => ['edad', 'age', 'anos'],
        'category_text' => ['categoria', 'category', 'nivel', 'grupo'],
        'time_start' => ['hora inicio', 'hora_inicio', 'requestedtimestart', 'desde', 'start', 'preferencia', 'hora'],
        'time_end' => ['hora fin', 'hora_fin', 'requestedtimeend', 'hasta', 'end'],
        'days' => ['dias solicitados', 'requesteddays', 'dias', 'days', 'disponibilidad'],
        'experience' => ['experiencia', 'experience', 'nivel natacion', 'sabe nadar'],
        'special_need' => ['necesidades', 'necesidad', 'specialneed', 'observaciones medicas', 'observaciones', 'patologia'],
        'phone' => ['telefono', 'movil', 'phone', 'tlf'],
        'estado' => ['estado playoff', 'estado', 'situacion', 'baja'],
        'email' => ['email', 'correo', 'e-mail'],
        'tutor' => ['tutor', 'padre', 'madre', 'padres', 'contacto'],
    ];
    $out = ['ref' => '', 'first_name' => '', 'last_name' => '', 'age' => '', 'category_text' => '', 'time_start' => '', 'time_end' => '', 'days' => '', 'experience' => '', 'special_need' => '', 'phone' => '', 'email' => '', 'tutor' => '', 'estado' => ''];
    $used = [];
    foreach ($fields as $field => $aliases) {
        foreach ($aliases as $alias) {
            foreach ($row as $header => $value) {
                if (isset($used[$header])) {
                    continue;
                }
                $h = $norm((string) $header);
                $match = $alias === 'id' || $alias === 'ref' || $alias === 'hora' ? $h === $alias : str_contains($h, $alias);
                if ($match) {
                    $out[$field] = (string) $value;
                    $used[$header] = true;
                    continue 3;
                }
            }
        }
    }
    $extra = [];
    foreach ($row as $header => $value) {
        if (!isset($used[$header]) && trim((string) $value) !== '') {
            $extra[(string) $header] = (string) $value;
        }
    }
    $ageYears = null;
    $ageMonths = null;
    $ageRaw = mb_strtolower(trim($out['age']), 'UTF-8');
    if ($ageRaw !== '' && preg_match('/(\d+(?:[.,]\d+)?)/', $ageRaw, $m)) {
        $num = (float) str_replace(',', '.', $m[1]);
        if (str_contains($ageRaw, 'mes')) {
            $ageMonths = (int) round($num);
            $ageYears = intdiv($ageMonths, 12);
        } else {
            $ageYears = (int) floor($num);
            $ageMonths = (int) round($num * 12);
        }
    }
    $first = trim($out['first_name']);
    $last = trim($out['last_name']);
    if ($last === '' && str_contains($first, ' ') && $out['first_name'] !== '') {
        [$first, $last] = array_pad(explode(' ', $first, 2), 2, '');
    }
    $exp = $norm($out['experience']);
    $experience = match (true) {
        $exp === '' => 'iniciacion',
        str_contains($exp, 'sin') || $exp === 'no' => 'sin_experiencia',
        str_contains($exp, 'avanz') => 'avanzado',
        str_contains($exp, 'inter') => 'intermedio',
        default => 'iniciacion',
    };
    return [
        'ref' => trim($out['ref']),
        'first_name' => $first,
        'last_name' => trim($last),
        'age_years' => $ageYears,
        'age_months' => $ageMonths,
        'category_text' => trim($out['category_text']),
        'days' => swim_parse_days($out['days']),
        'time_start' => swim_valid_time($out['time_start']),
        'time_end' => swim_valid_time($out['time_end']),
        'experience' => $experience,
        'special_need' => trim($out['special_need']),
        'phone' => trim($out['phone']),
        'email' => trim($out['email']),
        'tutor' => trim($out['tutor']),
        'estado' => trim($out['estado']),
        'is_baja' => (bool) preg_match('/\\b(baja|inactiv|cancelad)/iu', $out['estado']),
        'extra' => $extra,
    ];
}

/**
 * Crea o actualiza un alumno a partir de una fila mapeada y lo inscribe en el periodo (pendiente de cribado).
 * @return array{student_id:int,created:bool}
 */
function swim_upsert_student_from_row(PDO $pdo, array $period, array $mapped, string $source = 'import'): array
{
    $categories = swim_categories($pdo, $period['id']);
    $category = swim_category_from_text($categories, $mapped['category_text'], $mapped['age_months']) ?? 'nino';
    $studentId = 0;
    if ($mapped['ref'] !== '') {
        $st = $pdo->prepare('SELECT id FROM mod_swim_students WHERE playoff_ref = :r LIMIT 1');
        $st->execute([':r' => $mapped['ref']]);
        $studentId = (int) ($st->fetchColumn() ?: 0);
    }
    if ($studentId === 0) {
        $st = $pdo->prepare('SELECT id FROM mod_swim_students WHERE LOWER(first_name) = LOWER(:f) AND LOWER(last_name) = LOWER(:l) LIMIT 1');
        $st->execute([':f' => $mapped['first_name'], ':l' => $mapped['last_name']]);
        $studentId = (int) ($st->fetchColumn() ?: 0);
    }
    $created = false;
    $params = [
        ':f' => mb_substr($mapped['first_name'], 0, 120), ':l' => mb_substr($mapped['last_name'], 0, 160),
        ':ay' => $mapped['age_years'], ':am' => $mapped['age_months'], ':c' => $category, ':e' => $mapped['experience'],
        ':days' => swim_json($mapped['days']), ':ts' => $mapped['time_start'], ':te' => $mapped['time_end'],
        ':sn' => $mapped['special_need'] !== '' ? mb_substr($mapped['special_need'], 0, 500) : null,
        ':x' => $mapped['extra'] !== [] ? swim_json($mapped['extra']) : null, ':ref' => $mapped['ref'] !== '' ? $mapped['ref'] : null,
        ':now' => swim_now(),
    ];
    if ($studentId > 0) {
        if (($period['kind'] ?? 'curso') === 'intensivo') {
            unset($params[':days'], $params[':ts'], $params[':te']);
            $pdo->prepare('UPDATE mod_swim_students SET first_name = :f, last_name = :l, age_years = COALESCE(:ay, age_years), age_months = COALESCE(:am, age_months), category = :c, experience_level = :e, special_need = COALESCE(:sn, special_need), extra_data_json = COALESCE(:x, extra_data_json), playoff_ref = COALESCE(:ref, playoff_ref), is_active = 1, updated_at = :now WHERE id = :id')
                ->execute($params + [':id' => $studentId]);
        } else {
            $pdo->prepare('UPDATE mod_swim_students SET first_name = :f, last_name = :l, age_years = COALESCE(:ay, age_years), age_months = COALESCE(:am, age_months), category = :c, experience_level = :e, requested_days_json = :days, requested_time_start = :ts, requested_time_end = :te, special_need = COALESCE(:sn, special_need), extra_data_json = COALESCE(:x, extra_data_json), playoff_ref = COALESCE(:ref, playoff_ref), is_active = 1, updated_at = :now WHERE id = :id')
                ->execute($params + [':id' => $studentId]);
        }
    } else {
        $params[':u'] = swim_user_id() ?: null;
        $params[':now2'] = swim_now();
        $pdo->prepare('INSERT INTO mod_swim_students (first_name, last_name, age_years, age_months, category, experience_level, requested_days_json, requested_time_start, requested_time_end, special_need, extra_data_json, playoff_ref, payment_status, monthly_fee_cents, is_active, created_by_user_id, created_at, updated_at) VALUES (:f, :l, :ay, :am, :c, :e, :days, :ts, :te, :sn, :x, :ref, \'pendiente\', 0, 1, :u, :now, :now2)')
            ->execute($params);
        $studentId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE mod_swim_students SET student_code = :code WHERE id = :id')->execute([':code' => swim_next_student_code($pdo, $studentId), ':id' => $studentId]);
        $created = true;
    }
    if ($mapped['phone'] !== '' || $mapped['email'] !== '' || $mapped['tutor'] !== '') {
        $has = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_student_contacts WHERE student_id = :s');
        $has->execute([':s' => $studentId]);
        if ((int) $has->fetchColumn() === 0) {
            $pdo->prepare('INSERT INTO mod_swim_student_contacts (student_id, role, contact_name, phone, email, is_primary, created_at, updated_at) VALUES (:s, \'tutor\', :n, :p, :e, 1, :now, :now2)')
                ->execute([':s' => $studentId, ':n' => $mapped['tutor'] !== '' ? $mapped['tutor'] : 'Tutor', ':p' => $mapped['phone'] ?: null, ':e' => $mapped['email'] ?: null, ':now' => swim_now(), ':now2' => swim_now()]);
        }
    }
    swim_enroll_in_period($pdo, $period, $studentId, $mapped['days'], $mapped['time_start'], $mapped['time_end'], $source);
    return ['student_id' => $studentId, 'created' => $created];
}

/** Inscribe (o actualiza la petición de) un alumno en un periodo. */
function swim_enroll_in_period(PDO $pdo, array $period, int $studentId, array $days, ?string $timeStart, ?string $timeEnd, string $source = 'manual'): void
{
    $daysStr = implode('', array_values(array_intersect($days, array_keys(swim_days()))));
    $st = $pdo->prepare('SELECT id FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
    $st->execute([':p' => $period['id'], ':s' => $studentId]);
    $id = (int) ($st->fetchColumn() ?: 0);
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_swim_period_students SET requested_days = :d, requested_time_start = :ts, requested_time_end = :te, updated_at = :now WHERE id = :id')
            ->execute([':d' => $daysStr, ':ts' => $timeStart, ':te' => $timeEnd, ':now' => swim_now(), ':id' => $id]);
        swim_refresh_period_student($pdo, $period, $studentId);
        return;
    }
    $pdo->prepare("INSERT INTO mod_swim_period_students (period_id, student_id, requested_days, requested_time_start, requested_time_end, status, source, created_at, updated_at) VALUES (:p, :s, :d, :ts, :te, 'pendiente', :src, :now, :now2)")
        ->execute([':p' => $period['id'], ':s' => $studentId, ':d' => $daysStr, ':ts' => $timeStart, ':te' => $timeEnd, ':src' => $source, ':now' => swim_now(), ':now2' => swim_now()]);
}

/** Recibe un fichero subido ($_FILES[$field]) y devuelve [ruta temporal, nombre original] o error. */
function swim_uploaded_file(string $field = 'file'): array
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string) ($f['tmp_name'] ?? ''))) {
        return ['path' => null, 'name' => null, 'error' => 'No se ha recibido ningún fichero.'];
    }
    if ((int) ($f['size'] ?? 0) > 8 * 1024 * 1024) {
        return ['path' => null, 'name' => null, 'error' => 'El fichero supera 8 MB.'];
    }
    return ['path' => (string) $f['tmp_name'], 'name' => basename((string) ($f['name'] ?? 'fichero')), 'error' => null];
}

/* ───────────────────────── Actividad reciente (2.2.0) ───────────────────────── */

/** Registra un evento en «Actividad reciente». Nunca lanza (la tabla puede no existir aún). */
function swim_log(PDO $pdo, string $type, string $message, array $payload = [], ?int $periodId = null): void
{
    try {
        $pdo->prepare('INSERT INTO mod_swim_activity_log (event_type, message, payload_json, period_id, user_id, created_at) VALUES (:t, :m, :p, :per, :u, :now)')
            ->execute([':t' => mb_substr($type, 0, 40), ':m' => mb_substr($message, 0, 500), ':p' => $payload !== [] ? swim_json($payload) : null, ':per' => $periodId, ':u' => swim_user_id() ?: null, ':now' => swim_now()]);
    } catch (Throwable $e) {
        error_log('escuela_natacion swim_log: ' . $e->getMessage());
    }
}

/** @return list<array{id:int,event_type:string,message:string,payload:array,user:string,created_at:string}> */
function swim_activity(PDO $pdo, int $limit = 12): array
{
    try {
        $st = $pdo->query('SELECT a.id, a.event_type, a.message, a.payload_json, a.created_at, u.name AS user_name FROM mod_swim_activity_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT ' . max(1, min(200, $limit)));
        return array_map(static fn($r) => ['id' => (int) $r['id'], 'event_type' => (string) $r['event_type'], 'message' => (string) $r['message'], 'payload' => swim_json_decode((string) ($r['payload_json'] ?? ''), []), 'user' => (string) ($r['user_name'] ?? ''), 'created_at' => (string) $r['created_at']], $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
    } catch (Throwable) {
        return [];
    }
}

/* ───────────────────────── Disponibilidad por semana (2.2.0) ───────────────────────── */

/** Lunes de la semana de una fecha (Y-m-d). */
function swim_week_start(string $date): string
{
    $ts = strtotime($date) ?: time();
    return date('Y-m-d', strtotime('monday this week', $ts));
}

/**
 * Cambios de disponibilidad de una semana: [user_id][day] => {id,is_active,start_time,end_time,notes}.
 * @return array<int, array<string, array<string,mixed>>>
 */
function swim_week_overrides(PDO $pdo, int $periodId, string $weekStart): array
{
    $out = [];
    try {
        $st = $pdo->prepare('SELECT id, user_id, day, is_active, start_time, end_time, notes FROM mod_swim_teacher_week_overrides WHERE period_id = :p AND week_start = :w');
        $st->execute([':p' => $periodId, ':w' => $weekStart]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(int) $r['user_id']][(string) $r['day']] = ['id' => (int) $r['id'], 'is_active' => (int) $r['is_active'] === 1, 'start_time' => swim_valid_time((string) $r['start_time']), 'end_time' => swim_valid_time((string) $r['end_time']), 'notes' => (string) ($r['notes'] ?? '')];
        }
    } catch (Throwable) {
    }
    return $out;
}

/**
 * Configuración efectiva de un profesor un día concreto: la del periodo con el cambio de esa semana aplicado.
 * Devuelve null si ese día no trabaja. Añade 'week_override' => bool.
 */
function swim_teacher_cfg_on(PDO $pdo, array $period, array $teacher, string $date): ?array
{
    $day = swim_day_letter_for_date($date);
    $cfg = $day !== null ? ($teacher['days'][$day] ?? null) : null;
    static $cache = [];
    $key = $period['id'] . '|' . swim_week_start($date);
    $cache[$key] ??= swim_week_overrides($pdo, (int) $period['id'], swim_week_start($date));
    $ov = $day !== null ? ($cache[$key][$teacher['user_id']][$day] ?? null) : null;
    if ($ov === null) {
        return $cfg && $cfg['is_active'] ? $cfg + ['week_override' => false] : null;
    }
    if (!$ov['is_active']) {
        return null;
    }
    $base = $cfg ?? ['is_active' => true, 'start_time' => '16:00', 'end_time' => '21:00', 'shift_morning' => true, 'shift_afternoon' => true];
    return array_merge($base, ['is_active' => true, 'start_time' => $ov['start_time'] ?? $base['start_time'], 'end_time' => $ov['end_time'] ?? $base['end_time'], 'week_override' => true, 'week_notes' => $ov['notes']]);
}

/* ───────────────────────── Forzar y auditoría del cribado (2.2.0) ───────────────────────── */

/**
 * Asigna un alumno a un bloque (profesor, día, franja) SIN comprobar cupo, mezcla ni especialidad.
 * Queda marcado como forzado para la auditoría y la consolidación lo respeta.
 */
function swim_cribado_force(PDO $pdo, array $period, int $studentId, int $teacherId, string $day, string $franja, string $reason = ''): ?string
{
    if (!in_array($day, $period['weekdays_list'], true)) {
        return 'El día no es lectivo en este periodo.';
    }
    $known = false;
    foreach (swim_period_teachers($pdo, $period['id']) as $t) {
        $known = $known || $t['user_id'] === $teacherId;
    }
    if (!$known) {
        return 'El profesor no pertenece a este periodo.';
    }
    $franja = swim_valid_time($franja) ?? '';
    $ok = false;
    foreach (swim_center_slots($pdo, $period, $day) as $c) {
        $ok = $ok || $c['hora'] === $franja;
    }
    if (!$ok) {
        return 'La franja no existe.';
    }
    $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s AND day = :d')->execute([':p' => $period['id'], ':s' => $studentId, ':d' => $day]);
    $pdo->prepare("INSERT INTO mod_swim_cribado_assignments (period_id, student_id, teacher_user_id, day, franja, source, forced, force_reason, created_by_user_id, created_at) VALUES (:p, :s, :t, :d, :f, 'forzado', 1, :r, :u, :now)")
        ->execute([':p' => $period['id'], ':s' => $studentId, ':t' => $teacherId, ':d' => $day, ':f' => $franja, ':r' => $reason !== '' ? mb_substr($reason, 0, 255) : null, ':u' => swim_user_id() ?: null, ':now' => swim_now()]);
    swim_refresh_period_student($pdo, $period, $studentId);
    return null;
}

/**
 * Auditoría del cribado y del horario curso (prototipo Gemini «Engine de Cribado & Ratios»).
 * Códigos: RATIO_BREACH (pre-horario por encima del cupo de la categoría), TEACHER_SHIFT_MISMATCH (turno,
 * día o franja apagados), SPECIALTY_MISMATCH (el profesor no da esa categoría), COURSE_RATIO_BREACH (clase
 * del horario curso por encima del cupo) y FORCED (asignaciones forzadas, informativas).
 * @return list<array{code:string,severity:string,message:string,day:string,franja:string,teacher_user_id:int,student_ids:list<int>,slot_id:?int,fixable:bool}>
 */
function swim_cribado_audit(PDO $pdo, array $period): array
{
    $categories = swim_categories($pdo, $period['id']);
    $teachers = [];
    foreach (swim_period_teachers($pdo, $period['id']) as $t) {
        $teachers[$t['user_id']] = $t;
    }
    try {
        $st = $pdo->prepare('SELECT a.id, a.student_id, a.teacher_user_id, a.day, a.franja, a.forced, s.category, s.first_name, s.last_name FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p ORDER BY a.id');
        $st->execute([':p' => $period['id']]);
    } catch (Throwable) {
        $st = $pdo->prepare('SELECT a.id, a.student_id, a.teacher_user_id, a.day, a.franja, 0 AS forced, s.category, s.first_name, s.last_name FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p ORDER BY a.id');
        $st->execute([':p' => $period['id']]);
    }
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $days = swim_days();
    $issues = [];
    $blocks = [];
    $center = [];
    foreach ($period['weekdays_list'] as $d) {
        foreach (swim_center_slots($pdo, $period, $d) as $c) {
            $center[$d][$c['hora']] = $c;
        }
    }
    foreach ($rows as $r) {
        $blocks[$r['teacher_user_id'] . '|' . $r['day'] . '|' . $r['franja']][] = $r;
    }
    foreach ($blocks as $key => $list) {
        [$tid, $day, $franja] = explode('|', $key);
        $tid = (int) $tid;
        $t = $teachers[$tid] ?? null;
        $tname = $t['name'] ?? ('Profesor #' . $tid);
        $where = ($days[$day] ?? $day) . ' ' . $franja;
        $c = $center[$day][$franja] ?? null;
        $cfg = $t['days'][$day] ?? null;
        $morning = swim_minutes($franja) < 14 * 60;
        $normal = array_values(array_filter($list, static fn($r) => (int) $r['forced'] !== 1));
        $forced = array_values(array_filter($list, static fn($r) => (int) $r['forced'] === 1));
        $shiftProblem = null;
        if (!$t) {
            $shiftProblem = 'el profesor ya no está en el periodo';
        } elseif (!$cfg || !$cfg['is_active']) {
            $shiftProblem = $tname . ' no trabaja el ' . ($days[$day] ?? $day);
        } elseif ($morning && !$cfg['shift_morning']) {
            $shiftProblem = $tname . ' tiene apagado el turno de mañana';
        } elseif (!$morning && !$cfg['shift_afternoon']) {
            $shiftProblem = $tname . ' tiene apagado el turno de tarde';
        } elseif ($c && !$c['activa']) {
            $shiftProblem = 'la franja de las ' . $franja . ' está desactivada ese día';
        }
        if ($shiftProblem !== null && $normal !== []) {
            $issues[] = ['code' => 'TEACHER_SHIFT_MISMATCH', 'severity' => 'danger', 'message' => 'Incompatibilidad de turno: ' . count($normal) . ' alumno(s) asignados con ' . $tname . ' el ' . $where . ', pero ' . $shiftProblem . '.', 'day' => $day, 'franja' => $franja, 'teacher_user_id' => $tid, 'student_ids' => array_map(static fn($r) => (int) $r['student_id'], $normal), 'slot_id' => null, 'fixable' => true];
        }
        if ($t && $t['specialties'] !== []) {
            $wrong = array_values(array_filter($normal, static fn($r) => !in_array((string) $r['category'], $t['specialties'], true)));
            if ($wrong !== []) {
                $issues[] = ['code' => 'SPECIALTY_MISMATCH', 'severity' => 'danger', 'message' => 'Especialidad: ' . $tname . ' no da ' . implode(', ', array_unique(array_map(static fn($r) => swim_category_label($categories, (string) $r['category']), $wrong))) . ' (' . $where . ', ' . count($wrong) . ' alumno/s).', 'day' => $day, 'franja' => $franja, 'teacher_user_id' => $tid, 'student_ids' => array_map(static fn($r) => (int) $r['student_id'], $wrong), 'slot_id' => null, 'fixable' => true];
            }
        }
        // Cupo por categoría: cada categoría ocupa ceil(n/cupo) clases y no caben más de las del bloque.
        $available = swim_slots_per_franja($period, $franja, $c['fin'] ?? swim_time_add($franja, 120));
        $byCat = [];
        foreach ($normal as $r) {
            $byCat[(string) $r['category']][] = $r;
        }
        $needed = 0;
        foreach ($byCat as $code => $group) {
            $needed += (int) ceil(count($group) / max(1, swim_slot_capacity($period, $categories, (string) $code)));
        }
        if ($needed > $available) {
            // Exceso: los últimos asignados de las categorías que no caben.
            $excess = [];
            $fitted = 0;
            uasort($byCat, static fn($a, $b) => count($b) <=> count($a));
            foreach ($byCat as $code => $group) {
                $cap = max(1, swim_slot_capacity($period, $categories, (string) $code));
                $classes = (int) ceil(count($group) / $cap);
                $allowed = max(0, min($classes, $available - $fitted));
                $fitted += $allowed;
                $excess = array_merge($excess, array_slice($group, $allowed * $cap));
            }
            $detail = [];
            foreach ($byCat as $code => $group) {
                $detail[] = count($group) . ' ' . swim_category_label($categories, (string) $code) . ' (máx. ' . swim_slot_capacity($period, $categories, (string) $code) . ' por clase)';
            }
            $issues[] = ['code' => 'RATIO_BREACH', 'severity' => 'danger', 'message' => (count($byCat) > 1 ? 'Mezcla de categorías en el bloque de ' . $tname . ' · ' . $where . ': ' . implode(', ', $detail) . ' (un bloque es una sola clase y no mezcla).' : 'Exceso de Ratio en ' . implode(', ', $detail) . ' en el bloque de ' . $tname . ' · ' . $where . '.'), 'day' => $day, 'franja' => $franja, 'teacher_user_id' => $tid, 'student_ids' => array_map(static fn($r) => (int) $r['student_id'], $excess), 'slot_id' => null, 'fixable' => true];
        }
        foreach ($forced as $r) {
            $issues[] = ['code' => 'FORCED', 'severity' => 'info', 'message' => 'Asignación forzada: ' . trim($r['first_name'] . ' ' . $r['last_name']) . ' con ' . $tname . ' · ' . $where . '.', 'day' => $day, 'franja' => $franja, 'teacher_user_id' => $tid, 'student_ids' => [(int) $r['student_id']], 'slot_id' => null, 'fixable' => false];
        }
    }
    // Horario curso: clases por encima del cupo de su categoría (p. ej. tras bajar un ratio).
    $ref = swim_reference_date($period);
    $slotsSt = $pdo->prepare('SELECT id, teacher_user_id, day, start_time, category_code FROM mod_swim_course_slots WHERE period_id = :p');
    $slotsSt->execute([':p' => $period['id']]);
    $slots = $slotsSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $students = swim_slot_students_on($pdo, array_map(static fn($s) => (int) $s['id'], $slots), $ref);
    foreach ($slots as $s) {
        $list = $students[(int) $s['id']] ?? [];
        $cap = swim_slot_capacity($period, $categories, $s['category_code'] ?: null);
        if (count($list) > $cap) {
            $tname = $teachers[(int) $s['teacher_user_id']]['name'] ?? ('Profesor #' . $s['teacher_user_id']);
            $issues[] = ['code' => 'COURSE_RATIO_BREACH', 'severity' => 'warning', 'message' => 'Horario curso: la clase de ' . $tname . ' · ' . ($days[$s['day']] ?? $s['day']) . ' ' . $s['start_time'] . ' tiene ' . count($list) . ' alumnos de ' . swim_category_label($categories, $s['category_code']) . ' (máx. ' . $cap . ').', 'day' => (string) $s['day'], 'franja' => (string) $s['start_time'], 'teacher_user_id' => (int) $s['teacher_user_id'], 'student_ids' => array_map(static fn($r) => $r['student_id'], array_slice($list, $cap)), 'slot_id' => (int) $s['id'], 'fixable' => true];
        }
    }
    foreach ($period['weekdays_list'] as $d) {
        foreach (swim_course_day($pdo, $period, $d, $ref) as $col) {
            foreach ($col['slots'] as $s) {
                if (!empty($s['overtime'])) {
                    $issues[] = ['code' => 'COURSE_OVERTIME', 'severity' => 'warning', 'message' => 'Horario curso: la clase de ' . $col['teacher']['name'] . ' · ' . ($days[$d] ?? $d) . ' ' . $s['start_time'] . '–' . $s['end_time'] . ' termina después de su jornada (' . $col['teacher']['day']['end_time'] . ').', 'day' => $d, 'franja' => $s['start_time'], 'teacher_user_id' => (int) $col['teacher']['user_id'], 'student_ids' => [], 'slot_id' => (int) $s['id'], 'fixable' => false];
                }
            }
        }
    }
    $order = ['danger' => 0, 'warning' => 1, 'info' => 2];
    usort($issues, static fn($a, $b) => $order[$a['severity']] <=> $order[$b['severity']]);
    return $issues;
}

/**
 * «Auto-Corregir» una incidencia de la auditoría.
 * - Pre-horario: retira del bloque a los alumnos afectados y los vuelve a pasar por el motor.
 * - Horario curso: mueve los alumnos sobrantes a otra clase compatible del mismo profesor y día (desde hoy).
 * @return array{fixed:int,unplaced:int,message:string}
 */
function swim_cribado_audit_fix(PDO $pdo, array $period, array $issue): array
{
    $ids = array_values(array_unique(array_map('intval', $issue['student_ids'] ?? [])));
    if ($ids === []) {
        return ['fixed' => 0, 'unplaced' => 0, 'message' => 'No hay alumnos que corregir.'];
    }
    if (($issue['code'] ?? '') === 'COURSE_RATIO_BREACH') {
        $slotId = (int) ($issue['slot_id'] ?? 0);
        $from = max(swim_today(), (string) $period['starts_on']);
        $fixed = 0;
        $st = $pdo->prepare('SELECT id FROM mod_swim_course_slots WHERE period_id = :p AND teacher_user_id = :t AND day = :d AND id <> :s ORDER BY position');
        $st->execute([':p' => $period['id'], ':t' => (int) $issue['teacher_user_id'], ':d' => (string) $issue['day'], ':s' => $slotId]);
        $others = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
        foreach ($ids as $sid) {
            foreach ($others as $other) {
                if (swim_place_student($pdo, $period, $other, $sid, $from, 'auditoria') === null) {
                    swim_remove_student($pdo, $period, $slotId, $sid, $from);
                    $fixed++;
                    continue 2;
                }
            }
        }
        return ['fixed' => $fixed, 'unplaced' => count($ids) - $fixed, 'message' => $fixed . ' alumno(s) movidos a otra clase de ' . swim_days()[$issue['day']] . ($fixed < count($ids) ? '; ' . (count($ids) - $fixed) . ' sin hueco compatible (revísalos en el Horario curso)' : '') . '.'];
    }
    $del = $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s AND day = :d AND teacher_user_id = :t AND franja = :f');
    foreach ($ids as $sid) {
        $del->execute([':p' => $period['id'], ':s' => $sid, ':d' => (string) $issue['day'], ':t' => (int) $issue['teacher_user_id'], ':f' => (string) $issue['franja']]);
        $pdo->prepare("UPDATE mod_swim_period_students SET status = 'pendiente', reject_reason = NULL, updated_at = :now WHERE period_id = :p AND student_id = :s AND status <> 'baja'")->execute([':now' => swim_now(), ':p' => $period['id'], ':s' => $sid]);
    }
    $before = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_cribado_assignments WHERE period_id = :p AND day = :d AND student_id IN (' . implode(',', $ids) . ')');
    swim_cribado_autoassign($pdo, $period, null);
    $before->execute([':p' => $period['id'], ':d' => (string) $issue['day']]);
    $replaced = (int) $before->fetchColumn();
    return ['fixed' => $replaced, 'unplaced' => count($ids) - $replaced, 'message' => $replaced . ' de ' . count($ids) . ' alumno(s) recolocados en un bloque compatible' . ($replaced < count($ids) ? '; el resto queda en Pendientes/Excedentes' : '') . '.'];
}

/**
 * «Vista General de Bloques y Ratios»: por franja maestra y día, los bloques del pre-horario.
 * @return array{franjas:list<string>,days:list<string>,cells:array<string,array<string,list<array{teacher:string,color:string,category:string,count:int,cap:int,breach:bool}>>>}
 */
function swim_cribado_blocks_overview(PDO $pdo, array $period): array
{
    $categories = swim_categories($pdo, $period['id']);
    $teachers = [];
    foreach (swim_period_teachers($pdo, $period['id']) as $t) {
        $teachers[$t['user_id']] = $t;
    }
    $st = $pdo->prepare('SELECT a.teacher_user_id, a.day, a.franja, s.category, COUNT(*) AS n FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p GROUP BY a.teacher_user_id, a.day, a.franja, s.category ORDER BY a.franja, a.day');
    $st->execute([':p' => $period['id']]);
    $cells = [];
    $franjas = [];
    $need = [];
    $avail = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $franja = substr((string) $r['franja'], 0, 5);
        $franjas[$franja] = true;
        $cap = swim_slot_capacity($period, $categories, (string) $r['category']);
        $fin = swim_time_add($franja, 120);
        foreach (swim_center_slots($pdo, $period, (string) $r['day']) as $c) {
            if ($c['hora'] === $franja) {
                $fin = $c['fin'];
            }
        }
        $classes = swim_slots_per_franja($period, $franja, $fin);
        $blockCap = $cap * $classes;
        $bkey = $r['teacher_user_id'] . '|' . $r['day'] . '|' . $franja;
        $need[$bkey] = ($need[$bkey] ?? 0) + (int) ceil((int) $r['n'] / max(1, $cap));
        $avail[$bkey] = $classes;
        $cells[$franja][(string) $r['day']][] = ['teacher_user_id' => (int) $r['teacher_user_id'], 'teacher' => $teachers[(int) $r['teacher_user_id']]['name'] ?? ('#' . $r['teacher_user_id']), 'color' => $teachers[(int) $r['teacher_user_id']]['color'] ?? '#64748b', 'category' => (string) $r['category'], 'count' => (int) $r['n'], 'cap' => $blockCap, 'breach' => (int) $r['n'] > $blockCap, 'bkey' => $bkey];
    }
    // Exceso por bloque (mezcla de categorías): suma de clases necesarias frente a las que caben.
    foreach ($cells as $f => $byDay) {
        foreach ($byDay as $d => $list) {
            foreach ($list as $i => $c) {
                $cells[$f][$d][$i]['breach'] = $c['breach'] || ($need[$c['bkey']] ?? 0) > ($avail[$c['bkey']] ?? PHP_INT_MAX);
                unset($cells[$f][$d][$i]['bkey']);
            }
        }
    }
    ksort($franjas);
    return ['franjas' => array_keys($franjas), 'days' => $period['weekdays_list'], 'cells' => $cells];
}

/** Devuelve el resultado de una acción y, si fue bien, lo anota en «Actividad reciente». */
function swim_logged(?PDO $pdo, string $type, mixed $result, ?int $periodId = null): mixed
{
    if ($pdo instanceof PDO && is_array($result) && !empty($result['ok']) && isset($result['message'])) {
        $payload = array_filter($result, static fn($v, $k) => $k !== 'ok' && $k !== 'message' && is_scalar($v), ARRAY_FILTER_USE_BOTH);
        $pid = $periodId ?? (isset($result['period_id']) ? (int) $result['period_id'] : (isset($_POST['period_id']) ? (int) $_POST['period_id'] : null));
        swim_log($pdo, $type, (string) $result['message'], $payload, $pid ?: null);
    }
    return $result;
}

/**
 * Días no lectivos del periodo (festivos, cierres): [Y-m-d => motivo]. Columna de la migración 000009.
 * @return array<string,string>
 */
function swim_period_closed_dates(array $period): array
{
    $raw = swim_json_decode((string) ($period['closed_dates_json'] ?? ''), []);
    $out = [];
    foreach (is_array($raw) ? $raw : [] as $k => $v) {
        if (is_array($v)) {
            $d = swim_valid_date((string) ($v['date'] ?? ''));
            if ($d) {
                $out[$d] = (string) ($v['reason'] ?? '');
            }
        } elseif (($d = swim_valid_date((string) $k))) {
            $out[$d] = (string) $v;
        } elseif (($d = swim_valid_date((string) $v))) {
            $out[$d] = '';
        }
    }
    ksort($out);
    return $out;
}
