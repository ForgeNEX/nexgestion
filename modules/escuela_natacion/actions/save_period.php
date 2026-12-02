<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/save_period.php
// Crea o actualiza un periodo (curso o intensivo) con sus parámetros editables.
// POST: period_id (0 = nuevo), section = period|slots.
//  - period: name, kind (curso|intensivo), starts_on, ends_on, weekdays ("LMXJ" o days[]), status (activo|borrador|cerrado),
//    default_capacity (1..20), step_minutes, delta_min, delta_max, slot_rules (JSON [{max,min}]), center_slots (JSON opcional).
//  - slots: center_slots (JSON [{hora,fin,activa}]) → solo franjas maestras.
// Si cambian las reglas de duración, los días lectivos o los ajustes, recalcula el horario curso del periodo.

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/parametros_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

try {
    $periodId = (int) swim_par_post('period_id');
    $section = swim_par_post('section') === 'slots' ? 'slots' : 'period';
    $current = $periodId > 0 ? swim_period($pdo, $periodId) : null;
    if ($periodId > 0 && !$current) {
        return ['ok' => false, 'error' => 'El periodo no existe.'];
    }

    // Franjas maestras (sección propia o dentro del formulario completo).
    $centerSlots = null;
    if (array_key_exists('center_slots', $_POST)) {
        $raw = swim_par_post_json('center_slots');
        if ($raw === null) {
            return ['ok' => false, 'error' => 'Las franjas maestras no tienen un formato válido.'];
        }
        $v = swim_par_validate_center_slots($raw);
        if ($v['error'] !== null) {
            return ['ok' => false, 'error' => $v['error']];
        }
        if ($v['slots'] === []) {
            return ['ok' => false, 'error' => 'Deja al menos una franja maestra.'];
        }
        $centerSlots = $v['slots'];
    }

    if ($section === 'slots') {
        if (!$current) {
            return ['ok' => false, 'error' => 'Elige un periodo para guardar sus franjas maestras.'];
        }
        if ($centerSlots === null) {
            return ['ok' => false, 'error' => 'No llegaron franjas maestras.'];
        }
        $pdo->prepare('UPDATE mod_swim_periods SET center_slots_json = :c, updated_at = :now WHERE id = :id')
            ->execute([':c' => swim_json($centerSlots), ':now' => swim_now(), ':id' => $periodId]);
        $active = count(array_filter($centerSlots, static fn($s) => $s['activa']));
        return swim_logged($pdo, 'periodo', ['ok' => true, 'message' => 'Franjas maestras guardadas (' . $active . ' activas de ' . count($centerSlots) . ').', 'period_id' => $periodId]);
    }

    // ── Formulario completo del periodo ──
    $name = mb_substr(swim_par_post('name'), 0, 120, 'UTF-8');
    if ($name === '') {
        return ['ok' => false, 'error' => 'Pon un nombre al periodo.'];
    }
    $kind = swim_par_post('kind') ?: ($current['kind'] ?? 'curso');
    if (!in_array($kind, ['curso', 'intensivo'], true)) {
        return ['ok' => false, 'error' => 'Tipo de periodo no válido (curso o intensivo).'];
    }
    $startsOn = swim_valid_date(swim_par_post('starts_on'));
    $endsOn = swim_valid_date(swim_par_post('ends_on'));
    if ($startsOn === null || $endsOn === null) {
        return ['ok' => false, 'error' => 'Indica fechas de inicio y fin válidas.'];
    }
    if ($endsOn < $startsOn) {
        return ['ok' => false, 'error' => 'La fecha de fin no puede ser anterior a la de inicio.'];
    }

    $dayLetters = swim_par_post_list('days');
    if ($dayLetters === []) {
        $txt = strtoupper(swim_par_post('weekdays'));
        $dayLetters = $txt === '' ? [] : str_split($txt);
    }
    $valid = array_keys(swim_days());
    foreach ($dayLetters as $d) {
        if (!in_array(strtoupper($d), $valid, true)) {
            return ['ok' => false, 'error' => 'Día lectivo no válido: «' . $d . '». Usa L, M, X, J, V o S.'];
        }
    }
    $weekdays = implode('', array_values(array_filter($valid, static fn($d) => in_array($d, array_map('strtoupper', $dayLetters), true))));
    if ($weekdays === '') {
        if ($current === null) {
            $weekdays = $kind === 'intensivo' ? 'LMXJ' : 'LMXJVS';
        } else {
            return ['ok' => false, 'error' => 'Marca al menos un día lectivo.'];
        }
    }

    $status = swim_par_post('status') ?: ($current['status'] ?? 'borrador');
    if (!in_array($status, ['activo', 'borrador', 'cerrado'], true)) {
        return ['ok' => false, 'error' => 'Estado no válido (activo, borrador o cerrado).'];
    }

    $int = static function (string $key, int $default): ?int {
        $raw = swim_par_post($key);
        if ($raw === '') {
            return $default;
        }
        $v = filter_var($raw, FILTER_VALIDATE_INT);
        return $v === false ? null : (int) $v;
    };
    $capacity = $int('default_capacity', (int) ($current['default_capacity'] ?? 6));
    if ($capacity === null || $capacity < 1 || $capacity > 20) {
        return ['ok' => false, 'error' => 'El cupo por defecto debe estar entre 1 y 20 alumnos.'];
    }
    $step = $int('step_minutes', (int) ($current['step_minutes'] ?? 5));
    if ($step === null || $step < 1 || $step > 30) {
        return ['ok' => false, 'error' => 'El paso de ajuste debe estar entre 1 y 30 minutos.'];
    }
    $deltaMin = $int('delta_min', (int) ($current['delta_min'] ?? -15));
    $deltaMax = $int('delta_max', (int) ($current['delta_max'] ?? 20));
    if ($deltaMin === null || $deltaMax === null || $deltaMin > 0 || $deltaMin < -60 || $deltaMax < 0 || $deltaMax > 60) {
        return ['ok' => false, 'error' => 'El ajuste mínimo debe estar entre -60 y 0 y el máximo entre 0 y 60 minutos.'];
    }

    $rulesRaw = swim_par_post_json('slot_rules');
    if ($rulesRaw === null) {
        $rules = $current['slot_rules'] ?? [['max' => 1, 'min' => 20], ['max' => 3, 'min' => 30], ['max' => 99, 'min' => 40]];
    } else {
        $vr = swim_par_validate_rules($rulesRaw);
        if ($vr['error'] !== null) {
            return ['ok' => false, 'error' => $vr['error']];
        }
        $rules = $vr['rules'];
    }
    $rulesJson = swim_json(array_map(static fn($r) => ['max' => (int) $r['max'], 'min' => (int) $r['min']], $rules));

    // Solapes con otro periodo del mismo tipo (aviso duro: un día solo puede tener un curso y un intensivo).
    $ov = $pdo->prepare('SELECT name FROM mod_swim_periods WHERE kind = :k AND id <> :id AND starts_on <= :e AND ends_on >= :s LIMIT 1');
    $ov->execute([':k' => $kind, ':id' => $periodId, ':e' => $endsOn, ':s' => $startsOn]);
    $clash = $ov->fetchColumn();
    if ($clash !== false) {
        return ['ok' => false, 'error' => 'Las fechas se solapan con «' . $clash . '», del mismo tipo.'];
    }

    $pdo->beginTransaction();
    $recomputed = 0;
    if ($current === null) {
        $code = swim_par_unique_code($pdo, 'mod_swim_periods', swim_par_slug($name));
        $sort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM mod_swim_periods')->fetchColumn() + 1;
        $center = $centerSlots ?? swim_period_normalize(['id' => 0, 'center_slots_json' => ''])['center_slots'];
        $pdo->prepare('INSERT INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, slot_rules_json, center_slots_json, step_minutes, delta_min, delta_max, status, sort_order, created_at, updated_at) VALUES (:code, :name, :kind, :s, :e, :w, :cap, :rules, :center, :step, :dmin, :dmax, :status, :sort, :now1, :now2)')
            ->execute([':code' => $code, ':name' => $name, ':kind' => $kind, ':s' => $startsOn, ':e' => $endsOn, ':w' => $weekdays, ':cap' => $capacity, ':rules' => $rulesJson,
                ':center' => swim_json($center), ':step' => $step, ':dmin' => $deltaMin, ':dmax' => $deltaMax, ':status' => $status, ':sort' => $sort, ':now1' => swim_now(), ':now2' => swim_now()]);
        $periodId = (int) $pdo->lastInsertId();
        // Ratios por categoría: copia del catálogo.
        $ins = $pdo->prepare('INSERT INTO mod_swim_period_categories (period_id, category_code, max_per_slot, is_enabled) VALUES (:p, :c, :m, 1)');
        foreach (swim_categories($pdo) as $code2 => $cat) {
            $ins->execute([':p' => $periodId, ':c' => $code2, ':m' => $cat['max']]);
        }
        $message = 'Periodo «' . $name . '» creado.';
    } else {
        $fields = 'name = :name, kind = :kind, starts_on = :s, ends_on = :e, weekdays = :w, default_capacity = :cap, slot_rules_json = :rules, step_minutes = :step, delta_min = :dmin, delta_max = :dmax, status = :status, updated_at = :now';
        $params = [':name' => $name, ':kind' => $kind, ':s' => $startsOn, ':e' => $endsOn, ':w' => $weekdays, ':cap' => $capacity, ':rules' => $rulesJson, ':step' => $step,
            ':dmin' => $deltaMin, ':dmax' => $deltaMax, ':status' => $status, ':now' => swim_now(), ':id' => $periodId];
        if ($centerSlots !== null) {
            $fields .= ', center_slots_json = :center';
            $params[':center'] = swim_json($centerSlots);
        }
        $pdo->prepare('UPDATE mod_swim_periods SET ' . $fields . ' WHERE id = :id')->execute($params);

        $timingChanged = swim_json($current['slot_rules']) !== swim_json(swim_json_decode($rulesJson, []))
            || (int) $current['delta_min'] !== $deltaMin || (int) $current['delta_max'] !== $deltaMax
            || (string) $current['starts_on'] !== $startsOn || (string) $current['ends_on'] !== $endsOn;
        $removedDays = array_diff($current['weekdays_list'], str_split($weekdays));
        if ($removedDays !== []) {
            // Días que dejan de ser lectivos: el profesor queda inactivo ese día (no se borran sus franjas).
            $off = $pdo->prepare('UPDATE mod_swim_period_teacher_days SET is_active = 0, updated_at = :now WHERE period_id = :p AND day = :d');
            foreach ($removedDays as $d) {
                $off->execute([':now' => swim_now(), ':p' => $periodId, ':d' => $d]);
            }
        }
        if ($timingChanged) {
            $updated = swim_period($pdo, $periodId);
            $st = $pdo->prepare('SELECT user_id, day FROM mod_swim_period_teacher_days WHERE period_id = :p AND is_active = 1');
            $st->execute([':p' => $periodId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                swim_recompute_teacher_day($pdo, $updated, (int) $r['user_id'], (string) $r['day']);
                $recomputed++;
            }
        }
        $message = 'Periodo «' . $name . '» guardado.' . ($recomputed > 0 ? ' Horario curso recalculado en ' . $recomputed . ' jornadas de profesor.' : '')
            . ($removedDays !== [] ? ' Profesores desactivados los días ' . implode(', ', $removedDays) . '.' : '');
    }
    $pdo->commit();
    return swim_logged($pdo, 'periodo', ['ok' => true, 'message' => $message, 'period_id' => $periodId, 'recomputed' => $recomputed]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion save_period: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el periodo.'];
}
