<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/course_teacher_hours.php
// Horario curso: hora de inicio y fin de la jornada de un profesor en un día del periodo
// (mod_swim_period_teacher_days) y recálculo en cascada de sus franjas.
// POST: period_id, user_id, day (L..S), start_time, end_time.
// Si al acortar la jornada quedan alumnos después de la nueva hora de fin, no guarda nada (error).
// Borra las franjas vacías sin historial que quedan fuera de [inicio, fin]. También sirve para
// «Generar franjas» en una jornada activa sin ninguna (se llama con sus horas actuales).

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
    $period = swim_period($pdo, swim_hc_post_int('period_id'));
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
        return ['ok' => false, 'error' => 'El profesor no pertenece a este periodo.'];
    }
    $day = strtoupper(swim_hc_post('day'));
    if (!isset(swim_days()[$day]) || !in_array($day, $period['weekdays_list'], true)) {
        return ['ok' => false, 'error' => 'El día no es lectivo en este periodo.'];
    }
    $cfg = $teacher['days'][$day] ?? ['is_active' => true, 'start_time' => $day === 'S' ? '09:00' : '16:00', 'end_time' => $day === 'S' ? '13:00' : '21:00', 'shift_morning' => true, 'shift_afternoon' => true];
    $start = swim_hc_post('start_time') !== '' ? swim_valid_time(swim_hc_post('start_time')) : $cfg['start_time'];
    $end = swim_hc_post('end_time') !== '' ? swim_valid_time(swim_hc_post('end_time')) : $cfg['end_time'];
    if ($start === null || $end === null) {
        return ['ok' => false, 'error' => 'Las horas no son válidas (HH:MM).'];
    }
    if (swim_minutes($end) - swim_minutes($start) < swim_rule_duration($period, 0)) {
        return ['ok' => false, 'error' => 'La hora de fin debe ser posterior a la de inicio (mínimo una franja de ' . swim_rule_duration($period, 0) . ' min).'];
    }

    $oldStart = swim_minutes((string) $cfg['start_time']);
    $oldEnd = swim_minutes((string) $cfg['end_time']);
    $shrinks = swim_minutes($end) < $oldEnd || swim_minutes($start) > $oldStart || empty($cfg['is_active']);

    $countSlots = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_course_slots WHERE period_id = :p AND teacher_user_id = :u AND day = :d');
    $countSlots->execute([':p' => (int) $period['id'], ':u' => $userId, ':d' => $day]);
    $before = (int) $countSlots->fetchColumn();

    // Al acortar: ¿quedarían clases con alumnos después de la nueva hora de fin? Se simula la cascada
    // actual (sin compactar) desde la nueva hora de inicio: no se mueven clases en silencio.
    $lateCount = static function () use ($pdo, $period, $day, $userId, $start, $end): int {
        $late = 0;
        foreach (swim_course_day($pdo, $period, $day, swim_reference_date($period)) as $col) {
            if ((int) $col['teacher']['user_id'] !== $userId) {
                continue;
            }
            $cursor = swim_minutes($start);
            foreach ($col['slots'] as $sl) {
                $cursor += (int) $sl['duration_min'];
                if ($sl['student_ids'] !== [] && $cursor > swim_minutes($end)) {
                    $late += count($sl['student_ids']);
                }
            }
        }
        return $late;
    };
    if ($shrinks && ($late = $lateCount()) > 0) {
        return ['ok' => false, 'error' => 'Hay ' . $late . ' alumno' . ($late === 1 ? '' : 's') . ' después de las ' . $end . ': muévelos antes de acortar la jornada.'];
    }

    $pdo->beginTransaction();
    swim_upsert_teacher_day($pdo, (int) $period['id'], $userId, $day, [
        'is_active' => 1,
        'start_time' => $start,
        'end_time' => $end,
        'shift_morning' => !empty($cfg['shift_morning']) ? 1 : 0,
        'shift_afternoon' => !empty($cfg['shift_afternoon']) ? 1 : 0,
    ]);
    swim_recompute_teacher_day($pdo, $period, $userId, $day);

    // ¿Quedan alumnos después de la nueva hora de fin? (con la cascada ya compactada)
    if ($shrinks) {
        $late = 0;
        foreach (swim_course_day($pdo, $period, $day, swim_reference_date($period)) as $col) {
            if ((int) $col['teacher']['user_id'] !== $userId) {
                continue;
            }
            foreach ($col['slots'] as $sl) {
                if (!empty($sl['overtime'])) {
                    $late += count($sl['student_ids']);
                }
            }
        }
        if ($late > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Hay ' . $late . ' alumno' . ($late === 1 ? '' : 's') . ' después de las ' . $end . ': muévelos antes de acortar la jornada.'];
        }
    }

    // Franjas vacías y sin historial fuera de [inicio, fin]: se borran.
    $startMin = swim_minutes($start);
    $endMin = swim_minutes($end);
    $rows = $pdo->prepare('SELECT id, start_time, end_time FROM mod_swim_course_slots WHERE period_id = :p AND teacher_user_id = :u AND day = :d ORDER BY position, id');
    $rows->execute([':p' => (int) $period['id'], ':u' => $userId, ':d' => $day]);
    $hist = $pdo->prepare('SELECT (SELECT COUNT(*) FROM mod_swim_slot_students WHERE slot_id = :a) + (SELECT COUNT(*) FROM mod_swim_daily_marks WHERE slot_id = :b)');
    $del = $pdo->prepare('DELETE FROM mod_swim_course_slots WHERE id = :id');
    $removed = 0;
    foreach ($rows->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        if (swim_minutes((string) $r['start_time']) >= $startMin && swim_minutes((string) $r['end_time']) <= $endMin) {
            continue;
        }
        $hist->execute([':a' => (int) $r['id'], ':b' => (int) $r['id']]);
        if ((int) $hist->fetchColumn() === 0) {
            $del->execute([':id' => (int) $r['id']]);
            $removed++;
        }
    }
    if ($removed > 0) {
        swim_recompute_teacher_day($pdo, $period, $userId, $day);
    }
    $pdo->commit();

    $countSlots->execute([':p' => (int) $period['id'], ':u' => $userId, ':d' => $day]);
    $after = (int) $countSlots->fetchColumn();
    $msg = $teacher['name'] . ' · ' . (swim_days()[$day] ?? $day) . ': ' . $start . ' – ' . $end;
    if ($before === 0 && $after > 0) {
        $msg .= ' · ' . $after . ' franja' . ($after === 1 ? '' : 's') . ' generada' . ($after === 1 ? '' : 's');
    }

    return swim_logged($pdo, 'horario_jornada', [
        'ok' => true,
        'message' => $msg . '.',
        'user_id' => $userId,
        'day' => $day,
        'start_time' => $start,
        'end_time' => $end,
        'slots' => $after,
        'removed' => $removed,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion course_teacher_hours: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el horario del profesor.'];
}
