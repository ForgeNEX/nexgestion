<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/absence_notice.php
// Ids: attendance_notice (natacion_asistencia) | panel_notice (natacion_coordinacion).
// POST: student_id, date_from, date_to (opcional = date_from), notes.
// Marca 'avisada' en cada fecha del rango en que el alumno tenga franja habitual: la plaza queda libre
// en el horario de uso diario. No pisa una marca de asistencia de un día ya pasado.

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/asistencia_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$pdo = swim_as_pdo($pdo ?? null);
if (!$pdo) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

try {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $from = swim_valid_date((string) ($_POST['date_from'] ?? ''));
    $toRaw = trim((string) ($_POST['date_to'] ?? ''));
    $to = $toRaw === '' ? $from : swim_valid_date($toRaw);
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if ($studentId <= 0) {
        return ['ok' => false, 'error' => 'Selecciona un alumno.'];
    }
    if ($from === null || $to === null) {
        return ['ok' => false, 'error' => 'Fechas no válidas.'];
    }
    if ($to < $from) {
        return ['ok' => false, 'error' => 'La fecha «hasta» no puede ser anterior a «desde».'];
    }
    $days = (int) ((strtotime($to) - strtotime($from)) / 86400);
    if ($days > 180) {
        return ['ok' => false, 'error' => 'El rango máximo es de 180 días.'];
    }
    $st = $pdo->prepare('SELECT id, first_name, last_name, is_active FROM mod_swim_students WHERE id = :id');
    $st->execute([':id' => $studentId]);
    $student = $st->fetch(PDO::FETCH_ASSOC);
    if (!$student || (int) $student['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'El alumno no existe o está de baja.'];
    }
    $name = trim((string) $student['first_name'] . ' ' . (string) $student['last_name']);
    $today = swim_today();
    $attendance = ['presente', 'ausente', 'justificado', 'retraso'];
    $sel = $pdo->prepare('SELECT status FROM mod_swim_daily_marks WHERE mark_date = :d AND slot_id = :s AND student_id = :st');

    $count = 0;
    $skipped = 0;
    $pdo->beginTransaction();
    for ($i = 0; $i <= $days; $i++) {
        $date = date('Y-m-d', strtotime($from . ' +' . $i . ' day'));
        $slot = swim_student_slot_on($pdo, $studentId, $date);
        if (!$slot) {
            continue;
        }
        $sel->execute([':d' => $date, ':s' => (int) $slot['id'], ':st' => $studentId]);
        $current = $sel->fetchColumn();
        if ($current !== false && $date < $today && in_array((string) $current, $attendance, true)) {
            $skipped++;
            continue;
        }
        $extra = ['source' => 'aviso'];
        if ($notes !== '') {
            $extra['notes'] = $notes;
        }
        swim_mark_set($pdo, $date, (int) $slot['id'], $studentId, 'avisada', $extra);
        $count++;
    }
    $pdo->commit();

    if ($count === 0) {
        return ['ok' => false, 'error' => $skipped > 0
            ? 'Esas fechas ya tienen la asistencia pasada: no se ha cambiado nada.'
            : $name . ' no tiene clase en esas fechas.', 'count' => 0];
    }
    $msg = 'Ausencia avisada de ' . $name . ' en ' . $count . ' clase' . ($count === 1 ? '' : 's') . ': la plaza queda libre en el horario diario.';
    if ($skipped > 0) {
        $msg .= ' (' . $skipped . ' día' . ($skipped === 1 ? '' : 's') . ' con asistencia ya pasada sin cambios)';
    }
    return swim_logged($pdo, 'ausencia_avisada', ['ok' => true, 'message' => $msg, 'count' => $count]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion absence_notice: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar la ausencia avisada.'];
}
