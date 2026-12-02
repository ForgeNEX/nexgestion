<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/course_add_student.php
// Horario curso: alta de un alumno en una franja de clase desde una fecha (valid_from).
// POST: period_id, slot_id, student_id, valid_from (opcional = max(hoy, inicio del periodo)).
// Valida especialidad del profesor, mezcla de categorías y cupo (swim_place_student) y que el
// alumno no tenga ya otra clase ese mismo día. Rechaza alumnos de baja. Si el alumno no está inscrito
// en el periodo (mod_swim_period_students), lo inscribe con ese día y lo deja 'encuadrado'.
// Devuelve avisos (otros días solicitados, vinculados).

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
    $slot = swim_hc_slot($pdo, (int) $period['id'], swim_hc_post_int('slot_id'));
    if (!$slot) {
        return ['ok' => false, 'error' => 'La franja no existe en este periodo.'];
    }
    $studentId = swim_hc_post_int('student_id');
    $name = swim_hc_student_name($pdo, $studentId);
    if ($name === null) {
        return ['ok' => false, 'error' => 'El alumno no existe.'];
    }
    if (swim_hc_student_active($pdo, $studentId) === false) {
        return ['ok' => false, 'error' => $name . ' está de baja: reactívalo antes de darle clase.'];
    }
    [$validFrom, $dateError] = swim_hc_date_in_period($period, swim_hc_post('valid_from'), 'La fecha de alta');
    if ($dateError !== null) {
        return ['ok' => false, 'error' => $dateError];
    }
    $day = (string) $slot['day'];
    $other = swim_hc_same_day_slot($pdo, (int) $period['id'], $studentId, $day, (string) $validFrom, (int) $slot['id']);
    if ($other !== null) {
        return ['ok' => false, 'error' => $name . ' ya tiene clase el ' . (swim_days()[$day] ?? $day) . ' a las ' . $other['start_time'] . ' con ' . $other['teacher_name'] . '. Arrástralo para cambiarlo de franja.'];
    }

    $mix = swim_hc_future_mix($pdo, $period, (int) $slot['id'], $studentId, (string) $validFrom);
    if ($mix !== null) {
        return ['ok' => false, 'error' => $mix];
    }

    $pdo->beginTransaction();
    $error = swim_place_student($pdo, $period, (int) $slot['id'], $studentId, $validFrom, 'manual');
    if ($error !== null) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $error];
    }
    $enrolled = false;
    $inPeriod = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
    $inPeriod->execute([':p' => (int) $period['id'], ':s' => $studentId]);
    if ((int) $inPeriod->fetchColumn() === 0) {
        swim_enroll_in_period($pdo, $period, $studentId, [$day], null, null, 'manual');
        $pdo->prepare("UPDATE mod_swim_period_students SET status = 'encuadrado', reject_reason = NULL, updated_at = :now WHERE period_id = :p AND student_id = :s")
            ->execute([':now' => swim_now(), ':p' => (int) $period['id'], ':s' => $studentId]);
        $enrolled = true;
    }
    $pdo->commit();

    $teacherName = swim_hc_teacher_name($pdo, (int) $slot['teacher_user_id']);
    $first = explode(' ', $name)[0];
    return swim_logged($pdo, 'horario_alta', [
        'ok' => true,
        'message' => $first . ' inscrito con ' . $teacherName . ($validFrom > swim_today() ? ' desde el ' . swim_hc_fmt_date((string) $validFrom) : '') . ($enrolled ? '. Inscrito también en ' . $period['name'] . '.' : '.'),
        'slot_id' => (int) $slot['id'],
        'student_id' => $studentId,
        'valid_from' => $validFrom,
        'enrolled' => $enrolled,
        'notices' => swim_hc_notices($pdo, $period, $studentId, $day, max((string) $validFrom, swim_reference_date($period))),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion course_add_student: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo inscribir al alumno en la franja.'];
}
