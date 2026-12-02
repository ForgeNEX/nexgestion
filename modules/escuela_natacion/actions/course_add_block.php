<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/course_add_block.php  (ids course_add_block | daily_add_block)
// «Añadir Bloque» (Horario curso y Horario de uso diario): crea una franja de clase VACÍA en el horario
// curso del periodo, en la posición que corresponde a la hora pedida dentro de la cascada del profesor.
// Las clases con alumnos NO se mueven: el bloque sustituye a las franjas vacías (sin historial) que pisa
// y los huecos se rellenan con franjas vacías ajustadas (±delta) para que cada clase conserve su hora.
// Si la hora queda fuera de su jornada ese día, amplía la jornada (o activa el día).
// POST: period_id (opcional si viene date), date (opcional: toma su periodo), user_id, day (L..S),
//       start_time (HH:MM), category_code (opcional; se valida con las especialidades del profesor).

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/horario_curso_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
try {
    $period = null;
    if (swim_hc_post_int('period_id') > 0) {
        $period = swim_period($pdo, swim_hc_post_int('period_id'));
    } elseif (($d = swim_valid_date(swim_hc_post('date'))) !== null) {
        $period = swim_period_for_date($pdo, $d);
    }
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    if ((string) $period['status'] === 'cerrado') {
        return ['ok' => false, 'error' => 'El periodo está cerrado.'];
    }
    $userId = swim_hc_post_int('user_id');
    $teacher = null;
    foreach (swim_period_teachers($pdo, (int) $period['id']) as $t) {
        if ($t['user_id'] === $userId) {
            $teacher = $t;
        }
    }
    if (!$teacher) {
        return ['ok' => false, 'error' => 'Elige un profesor del periodo.'];
    }
    $day = strtoupper(swim_hc_post('day'));
    if (!isset(swim_days()[$day]) || !in_array($day, $period['weekdays_list'], true)) {
        return ['ok' => false, 'error' => 'El día no es lectivo en este periodo.'];
    }
    $time = swim_valid_time(swim_hc_post('start_time'));
    if ($time === null) {
        return ['ok' => false, 'error' => 'Indica la hora de inicio (HH:MM).'];
    }
    $categories = swim_categories($pdo, (int) $period['id']);
    $cat = swim_hc_post('category_code');
    if ($cat !== '') {
        if (!isset($categories[$cat])) {
            return ['ok' => false, 'error' => 'La categoría no existe.'];
        }
        if (!$categories[$cat]['enabled']) {
            return ['ok' => false, 'error' => 'La categoría ' . swim_category_label($categories, $cat) . ' no está habilitada en este periodo.'];
        }
        if ($teacher['specialties'] !== [] && !in_array($cat, $teacher['specialties'], true)) {
            return ['ok' => false, 'error' => '⛔ ' . $teacher['name'] . ' no trabaja la categoría "' . swim_category_label($categories, $cat) . '".'];
        }
    }

    $base = swim_rule_duration($period, 0);
    $dur = $base;
    $step = max(1, (int) $period['step_minutes']);
    $tMin = intdiv(swim_minutes($time), $step) * $step;
    $tEnd = $tMin + $dur;
    if ($tEnd > 24 * 60) {
        return ['ok' => false, 'error' => 'El bloque terminaría después de medianoche.'];
    }
    $cfg = $teacher['days'][$day] ?? null;
    $active = $cfg && !empty($cfg['is_active']);
    $start = $active ? swim_minutes((string) $cfg['start_time']) : $tMin;
    $end = $active ? swim_minutes((string) $cfg['end_time']) : $tEnd;
    $newStart = min($start, $tMin);
    $newEnd = max($end, $tEnd);
    $extended = !$active || $newStart !== $start || $newEnd !== $end;

    // Franjas actuales del profesor ese día (horas reales con los alumnos de la fecha de referencia).
    $current = [];
    if ($active) {
        foreach (swim_course_day($pdo, $period, $day, swim_reference_date($period)) as $col) {
            if ((int) $col['teacher']['user_id'] === $userId) {
                $current = $col['slots'];
            }
        }
    }
    $hist = $pdo->prepare('SELECT (SELECT COUNT(*) FROM mod_swim_slot_students WHERE slot_id = :a) + (SELECT COUNT(*) FROM mod_swim_daily_marks WHERE slot_id = :b)');
    $keep = [];
    $drop = [];
    foreach ($current as $sl) {
        $s0 = swim_minutes((string) $sl['start_time']);
        $e0 = swim_minutes((string) $sl['end_time']);
        if ($s0 < $tEnd && $tMin < $e0) {
            $hist->execute([':a' => (int) $sl['id'], ':b' => (int) $sl['id']]);
            if ($sl['student_ids'] !== [] || (int) $hist->fetchColumn() > 0) {
                return ['ok' => false, 'error' => 'A esa hora ' . $teacher['name'] . ' ya tiene la franja ' . $sl['start_time'] . '–' . $sl['end_time'] . ($sl['student_ids'] !== [] ? ' con ' . count($sl['student_ids']) . ' alumno' . (count($sl['student_ids']) === 1 ? '' : 's') : ' con historial') . ': elige otra hora.'];
            }
            $drop[] = (int) $sl['id'];
            continue;
        }
        $keep[] = ['id' => (int) $sl['id'], 's' => $s0, 'e' => $e0];
    }
    $keep[] = ['id' => 0, 's' => $tMin, 'e' => $tEnd];
    usort($keep, static fn($x, $y) => $x['s'] <=> $y['s']);

    // Huecos → franjas vacías con ajuste manual para que todo conserve su hora.
    $minF = max(5, $base + (int) $period['delta_min']);
    $maxF = $base + (int) $period['delta_max'];
    $fill = static function (int $gap) use ($base, $minF, $maxF): array {
        $out = [];
        while ($gap > $maxF) {
            $out[] = $base;
            $gap -= $base;
        }
        if ($gap > 0 && $gap < $minF && $out !== []) {
            $gap += array_pop($out);
            $out[] = $gap - $minF;
            $gap = $minF;
        }
        if ($gap > 0) {
            $out[] = $gap;
        }
        return $out;
    };
    $layout = [];
    $cursor = $newStart;
    foreach ($keep as $k) {
        foreach ($fill($k['s'] - $cursor) as $f) {
            $layout[] = ['id' => null, 'dur' => $f];
        }
        $layout[] = ['id' => $k['id'], 'dur' => $k['e'] - $k['s']];
        $cursor = $k['e'];
    }

    $pdo->beginTransaction();
    swim_upsert_teacher_day($pdo, (int) $period['id'], $userId, $day, [
        'is_active' => 1,
        'start_time' => swim_time_from_minutes($newStart),
        'end_time' => swim_time_from_minutes($newEnd),
        'shift_morning' => $cfg ? (!empty($cfg['shift_morning']) ? 1 : 0) : 1,
        'shift_afternoon' => $cfg ? (!empty($cfg['shift_afternoon']) ? 1 : 0) : 1,
    ]);
    $del = $pdo->prepare('DELETE FROM mod_swim_course_slots WHERE id = :id');
    foreach ($drop as $id) {
        $del->execute([':id' => $id]);
    }
    $upd = $pdo->prepare('UPDATE mod_swim_course_slots SET position = :pos, updated_at = :now WHERE id = :id');
    $ins = $pdo->prepare('INSERT INTO mod_swim_course_slots (period_id, teacher_user_id, day, position, start_time, end_time, duration_min, manual_delta_min, category_code, created_at, updated_at) VALUES (:p, :u, :d, :pos, :st, :et, :dur, :delta, NULL, :now1, :now2)');
    $newId = 0;
    $inserted = [];
    $cursor = $newStart;
    foreach ($layout as $pos => $item) {
        if ($item['id'] !== null && $item['id'] > 0) {
            $upd->execute([':pos' => $pos, ':now' => swim_now(), ':id' => $item['id']]);
        } else {
            $ins->execute([':p' => (int) $period['id'], ':u' => $userId, ':d' => $day, ':pos' => $pos, ':st' => swim_time_from_minutes($cursor), ':et' => swim_time_from_minutes($cursor + $item['dur']), ':dur' => $item['dur'], ':delta' => $item['dur'] - $base, ':now1' => swim_now(), ':now2' => swim_now()]);
            $lastId = (int) $pdo->lastInsertId();
            $inserted[] = $lastId;
            if ($item['id'] === 0) {
                $newId = $lastId;
            }
        }
        $cursor += $item['dur'];
    }
    // Franjas que no estaban en la cascada (día inactivo con franjas antiguas): detrás, en su orden.
    $placed = array_merge(array_values(array_filter(array_map(static fn($i) => (int) ($i['id'] ?? 0), $layout))), $inserted);
    $rest = $pdo->prepare('SELECT id FROM mod_swim_course_slots WHERE period_id = :p AND teacher_user_id = :u AND day = :d ORDER BY position, id');
    $rest->execute([':p' => (int) $period['id'], ':u' => $userId, ':d' => $day]);
    $pos = count($layout);
    foreach ($rest->fetchAll(PDO::FETCH_COLUMN) ?: [] as $rid) {
        if ((int) $rid !== $newId && !in_array((int) $rid, $placed, true) && !in_array((int) $rid, $drop, true)) {
            $upd->execute([':pos' => $pos++, ':now' => swim_now(), ':id' => (int) $rid]);
        }
    }
    swim_recompute_teacher_day($pdo, $period, $userId, $day);

    $fresh = $newId > 0 ? swim_hc_slot($pdo, (int) $period['id'], $newId) : null;
    if (!$fresh || swim_minutes((string) $fresh['start_time']) !== $tMin) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'No se pudo encajar el bloque a esa hora en la jornada del profesor.'];
    }
    if ($cat !== '') {
        // swim_recompute_teacher_day deja sin categoría las franjas vacías: se fija después.
        $pdo->prepare('UPDATE mod_swim_course_slots SET category_code = :c, updated_at = :now WHERE id = :id')
            ->execute([':c' => $cat, ':now' => swim_now(), ':id' => $newId]);
    }
    $pdo->commit();

    $range = substr((string) $fresh['start_time'], 0, 5) . '–' . substr((string) $fresh['end_time'], 0, 5);
    $msg = 'Bloque añadido al Horario del Curso · ' . $teacher['name'] . ' · ' . (swim_days()[$day] ?? $day) . ' ' . $range
        . ($cat !== '' ? ' · ' . swim_category_label($categories, $cat) : '')
        . ($extended ? ' (jornada ' . swim_time_from_minutes($newStart) . '–' . swim_time_from_minutes($newEnd) . ')' : '') . '.';
    return swim_logged($pdo, 'horario_bloque', [
        'ok' => true,
        'message' => $msg,
        'slot_id' => $newId,
        'user_id' => $userId,
        'day' => $day,
        'start_time' => substr((string) $fresh['start_time'], 0, 5),
        'end_time' => substr((string) $fresh['end_time'], 0, 5),
        'extended' => $extended,
        'period_id' => (int) $period['id'],
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion course_add_block: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo añadir el bloque.'];
}
