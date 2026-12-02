<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/daily_mark.php  (ids daily_mark | attendance_mark)
// POST: date, slot_id, student_id, status (presente|ausente|justificado|retraso|avisada|reservado|pendiente), notes.
// 'pendiente' borra la marca (en un extra la devuelve a 'reservado'). En fechas futuras solo 'avisada' y 'pendiente'.

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/diario_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
$pdo = swimd_action_pdo($pdo ?? null);
if (!$pdo) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

try {
    $date = swim_valid_date((string) ($_POST['date'] ?? ''));
    $slotId = (int) ($_POST['slot_id'] ?? 0);
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $status = strtolower(trim((string) ($_POST['status'] ?? '')));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if ($date === null) {
        return ['ok' => false, 'error' => 'Fecha no válida.'];
    }
    if ($slotId <= 0 || $studentId <= 0) {
        return ['ok' => false, 'error' => 'Faltan la franja o el alumno.'];
    }
    $statuses = swim_mark_statuses();
    if ($status !== 'pendiente' && !isset($statuses[$status])) {
        return ['ok' => false, 'error' => 'Estado de asistencia no válido.'];
    }
    $future = $date > swim_today();

    $projection = swim_day_projection($pdo, $date);
    if (($why = swimd_non_lective_reason($projection)) !== null) {
        return ['ok' => false, 'error' => 'El ' . swimd_fmt_date($date) . ' ' . $why];
    }
    $found = swimd_find_slot($projection, $slotId);
    if (!$found) {
        return ['ok' => false, 'error' => 'La franja no pertenece al horario de ese día.'];
    }
    $slot = $found['slot'];
    $regular = null;
    foreach ($slot['regular'] as $r) {
        if ((int) $r['student_id'] === $studentId) {
            $regular = $r;
        }
    }
    $extra = null;
    foreach ($slot['extras'] as $x) {
        if ((int) $x['student_id'] === $studentId) {
            $extra = $x;
        }
    }
    if (!$regular && !$extra) {
        return ['ok' => false, 'error' => 'El alumno no es habitual de esa franja en esa fecha ni está reasignado a ella.'];
    }
    $student = swim_students_brief($pdo, [$studentId])[$studentId] ?? ['name' => 'El alumno'];

    if ($extra) {
        // Alumno extra (apoyo / cambio puntual / recuperación): se pasa lista el día de la clase.
        if ($status === 'avisada' || $status === 'cambio') {
            return ['ok' => false, 'error' => 'Un alumno reasignado no tiene plaza que liberar: quita la reasignación.'];
        }
        if ($future && $status !== 'pendiente' && $status !== 'reservado') {
            return ['ok' => false, 'error' => 'La asistencia de un alumno reasignado se registra el día de la clase.'];
        }
        $new = $status === 'pendiente' ? 'reservado' : $status;
        $pdo->beginTransaction();
        swim_mark_set($pdo, $date, $slotId, $studentId, $new, $notes !== '' ? ['notes' => $notes] : []);
        if ($extra['proposal_id']) {
            $done = in_array($new, ['presente', 'retraso'], true);
            $pdo->prepare('UPDATE mod_swim_support_students SET status = :st WHERE proposal_id = :p AND student_id = :s AND assigned_date = :d AND assigned_slot_id = :slot')
                ->execute([':st' => $done ? 'realizado' : 'asignado', ':p' => (int) $extra['proposal_id'], ':s' => $studentId, ':d' => $date, ':slot' => $slotId]);
                if (function_exists('swimd_refresh_proposal')) { swimd_refresh_proposal($pdo, (int) $extra['proposal_id']); }
        }
        $pdo->commit();
        return swim_logged($pdo, 'asistencia_marca', ['ok' => true, 'message' => $student['name'] . ': ' . ($statuses[$new] ?? $new) . '.']);
    }

    // Alumno habitual.
    if ($status === 'cambio' || $status === 'reservado') {
        return ['ok' => false, 'error' => 'El cambio puntual se hace con «Reasignar» (elige la franja de destino).'];
    }
    if ($future && !in_array($status, ['avisada', 'pendiente'], true)) {
        return ['ok' => false, 'error' => 'En fechas futuras solo se puede registrar la no asistencia avisada o quitar la marca.'];
    }
    $current = (string) $regular['status'];
    if ($current === 'cambio') {
        return ['ok' => false, 'error' => $student['name'] . ' tiene un cambio puntual ese día: deshazlo antes de marcar su asistencia aquí.'];
    }
    // Si la plaza liberada ya está ocupada por un extra, no se puede recuperar.
    if (in_array($current, swim_freeing_statuses(), true) && !in_array($status, swim_freeing_statuses(), true)) {
        $occupied = 0;
        foreach ($slot['regular'] as $r) {
            if (!in_array($r['status'], swim_freeing_statuses(), true)) {
                $occupied++;
            }
        }
        $occupied += count($slot['extras']);
        if ($occupied + 1 > (int) $slot['capacity']) {
            return ['ok' => false, 'error' => 'La plaza que liberó ' . $student['name'] . ' ya está reasignada. Quita antes la reasignación de esa franja.'];
        }
    }
    if ($status === 'pendiente') {
        swim_mark_delete($pdo, $date, $slotId, $studentId);
        return swim_logged($pdo, 'asistencia_marca', ['ok' => true, 'message' => 'Marca de ' . $student['name'] . ' quitada.']);
    }
    swim_mark_set($pdo, $date, $slotId, $studentId, $status, $notes !== '' ? ['notes' => $notes] : []);
    return swim_logged($pdo, 'asistencia_marca', ['ok' => true, 'message' => $student['name'] . ': ' . $statuses[$status] . ($status === 'avisada' ? ' · plaza liberada.' : '.')]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion daily_mark: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la asistencia.'];
}
