<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/course_move_student.php
// Horario curso: cambio de franja/profesor desde una fecha = baja en el origen + alta en el destino
// con la misma fecha, en una transacción (si el alta falla, no se toca nada).
// POST: period_id, from_slot_id, to_slot_id, student_id, from_date (opcional = max(hoy, inicio)),
// until (opcional): cambio TEMPORAL (p. ej. mientras dura la ausencia del profesor). El alumno queda en el
// destino hasta `until` y vuelve a su franja de origen desde el día siguiente.
// Conserva la baja programada (valid_until) de la fila de origen. Rechaza alumnos de baja.
// Devuelve `notices` con dónde están sus hermanos o vinculados (aviso del prototipo).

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
    $from = swim_hc_slot($pdo, (int) $period['id'], swim_hc_post_int('from_slot_id'));
    $to = swim_hc_slot($pdo, (int) $period['id'], swim_hc_post_int('to_slot_id'));
    if (!$from || !$to) {
        return ['ok' => false, 'error' => 'La franja de origen o de destino no existe en este periodo.'];
    }
    if ((int) $from['id'] === (int) $to['id']) {
        return ['ok' => false, 'error' => 'El alumno ya está en esa franja.'];
    }
    $studentId = swim_hc_post_int('student_id');
    $name = swim_hc_student_name($pdo, $studentId);
    if ($name === null) {
        return ['ok' => false, 'error' => 'El alumno no existe.'];
    }
    if (swim_hc_student_active($pdo, $studentId) === false) {
        return ['ok' => false, 'error' => $name . ' está de baja: reactívalo antes de moverlo de franja.'];
    }
    [$fromDate, $dateError] = swim_hc_date_in_period($period, swim_hc_post('from_date'), 'La fecha del cambio');
    if ($dateError !== null) {
        return ['ok' => false, 'error' => $dateError];
    }
    $until = null;
    if (swim_hc_post('until') !== '') {
        [$until, $untilError] = swim_hc_date_in_period($period, swim_hc_post('until'), 'La fecha de vuelta');
        if ($untilError !== null) {
            return ['ok' => false, 'error' => $untilError];
        }
        if ($until < $fromDate) {
            return ['ok' => false, 'error' => 'La fecha de fin del cambio no puede ser anterior al ' . swim_hc_fmt_date((string) $fromDate) . '.'];
        }
    }
    $origin = swim_hc_row_on($pdo, (int) $from['id'], $studentId, (string) $fromDate);
    if ($origin === null) {
        return ['ok' => false, 'error' => $name . ' no está en la franja de origen a partir del ' . swim_hc_fmt_date((string) $fromDate) . '.'];
    }
    $originUntil = $origin['valid_until'] !== null && $origin['valid_until'] !== '' ? (string) $origin['valid_until'] : null;
    if ($until !== null && $originUntil !== null && $until >= $originUntil) {
        $until = null; // la baja programada llega antes que la vuelta: es un cambio hasta su baja
    }
    if ((string) $to['day'] !== (string) $from['day']) {
        $other = swim_hc_same_day_slot($pdo, (int) $period['id'], $studentId, (string) $to['day'], (string) $fromDate, (int) $to['id']);
        if ($other !== null) {
            return ['ok' => false, 'error' => $name . ' ya tiene clase ese día a las ' . $other['start_time'] . ' con ' . $other['teacher_name'] . '.'];
        }
    }

    $mix = swim_hc_future_mix($pdo, $period, (int) $to['id'], $studentId, (string) $fromDate);
    if ($mix !== null) {
        return ['ok' => false, 'error' => $mix];
    }

    $pdo->beginTransaction();
    swim_remove_student($pdo, $period, (int) $from['id'], $studentId, $fromDate);
    $error = swim_place_student($pdo, $period, (int) $to['id'], $studentId, $fromDate, 'manual');
    if ($error !== null) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $error];
    }
    $destUntil = $until ?? $originUntil;
    if ($destUntil !== null) {
        swim_hc_set_until($pdo, (int) $to['id'], $studentId, (string) $fromDate, $destUntil);
    }
    $back = null;
    if ($until !== null) {
        $back = date('Y-m-d', (int) strtotime($until . ' +1 day'));
        if ($back <= (string) $period['ends_on']) {
            $err2 = swim_place_student($pdo, $period, (int) $from['id'], $studentId, $back, (string) ($origin['source'] ?: 'manual'), true);
            if ($err2 !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'No se pudo programar la vuelta a la franja de origen: ' . $err2];
            }
            if ($originUntil !== null) {
                swim_hc_set_until($pdo, (int) $from['id'], $studentId, $back, $originUntil);
            }
        } else {
            $back = null;
        }
    }
    swim_recompute_teacher_day($pdo, $period, (int) $to['teacher_user_id'], (string) $to['day']);
    swim_recompute_teacher_day($pdo, $period, (int) $from['teacher_user_id'], (string) $from['day']);
    $pdo->commit();

    $teacherName = swim_hc_teacher_name($pdo, (int) $to['teacher_user_id']);
    $toSlot = swim_hc_slot($pdo, (int) $period['id'], (int) $to['id']);
    $notices = [];
    $sib = swim_hc_sibling_notice($pdo, $period, $studentId, max((string) $fromDate, swim_reference_date($period)));
    if ($sib !== null) {
        $notices[] = $sib;
    }
    $msg = explode(' ', $name)[0] . ' → ' . $teacherName . ' (' . substr((string) ($toSlot['start_time'] ?? $to['start_time']), 0, 5) . ')';
    if ($until !== null) {
        $msg .= ' del ' . swim_hc_fmt_date((string) $fromDate) . ' al ' . swim_hc_fmt_date($until) . ($back !== null ? '; vuelve a su franja el ' . swim_hc_fmt_date($back) : '');
    } elseif ($fromDate > swim_today()) {
        $msg .= ' desde el ' . swim_hc_fmt_date((string) $fromDate);
    }
    if ($originUntil !== null && $until === null) {
        $msg .= ' · mantiene su baja del ' . swim_hc_fmt_date(date('Y-m-d', (int) strtotime($originUntil . ' +1 day')));
    }
    return swim_logged($pdo, 'horario_cambio', [
        'ok' => true,
        'message' => $msg . '.',
        'student_id' => $studentId,
        'slot_id' => (int) $to['id'],
        'from_date' => $fromDate,
        'until' => $until,
        'back_from' => $back,
        'notices' => $notices,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion course_move_student: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo mover al alumno.'];
}
