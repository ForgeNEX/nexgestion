<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/course_remove_student.php
// Horario curso: baja de un alumno de una franja A PARTIR DE una fecha (no borra el historial).
// POST: period_id, slot_id, student_id, from_date (opcional = max(hoy, inicio del periodo)).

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
    [$fromDate, $dateError] = swim_hc_date_in_period($period, swim_hc_post('from_date'), 'La fecha de baja');
    if ($dateError !== null) {
        return ['ok' => false, 'error' => $dateError];
    }
    if (!swim_hc_in_slot($pdo, (int) $slot['id'], $studentId, (string) $fromDate)) {
        return ['ok' => false, 'error' => $name . ' no está en esta franja a partir del ' . swim_hc_fmt_date((string) $fromDate) . '.'];
    }

    $pdo->beginTransaction();
    swim_remove_student($pdo, $period, (int) $slot['id'], $studentId, $fromDate);
    $pdo->commit();

    return swim_logged($pdo, 'horario_baja', [
        'ok' => true,
        'message' => explode(' ', $name)[0] . ' sale de la franja ' . substr((string) $slot['start_time'], 0, 5) . ' a partir del ' . swim_hc_fmt_date((string) $fromDate) . '.',
        'slot_id' => (int) $slot['id'],
        'student_id' => $studentId,
        'from_date' => $fromDate,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion course_remove_student: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo dar de baja al alumno de la franja.'];
}
