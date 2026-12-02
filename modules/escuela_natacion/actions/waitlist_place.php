<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/waitlist_place.php
// Lista de Espera · «Asignar»: da de alta al alumno de la cola en una franja del horario curso desde
// una fecha (swim_place_student valida especialidad, mezcla de categorías y cupo). Si con ello quedan
// cubiertos todos los días que pidió, su inscripción del periodo pasa a 'encuadrado'.
// POST: period_id, student_id, slot_id, valid_from (opcional = hoy o inicio del periodo).

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/lista_espera_helpers.php';

$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}

/** @var PDO $pdo */
try {
    $period = swim_period($pdo, swim_le_post_int('period_id'));
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    if ((string) $period['status'] === 'cerrado') {
        return ['ok' => false, 'error' => 'El periodo está cerrado.'];
    }
    $pid = (int) $period['id'];
    $studentId = swim_le_post_int('student_id');
    $st = $pdo->prepare('SELECT requested_days, status FROM mod_swim_period_students WHERE period_id = :p AND student_id = :s');
    $st->execute([':p' => $pid, ':s' => $studentId]);
    $enroll = $st->fetch(PDO::FETCH_ASSOC);
    if ($studentId <= 0 || !$enroll) {
        return ['ok' => false, 'error' => 'El alumno no está inscrito en este periodo.'];
    }
    if ((string) $enroll['status'] === 'baja') {
        return ['ok' => false, 'error' => 'El alumno está de baja en este periodo.'];
    }
    $slotId = swim_le_post_int('slot_id');
    $sl = $pdo->prepare('SELECT id, teacher_user_id, day FROM mod_swim_course_slots WHERE id = :id AND period_id = :p');
    $sl->execute([':id' => $slotId, ':p' => $pid]);
    $slot = $sl->fetch(PDO::FETCH_ASSOC);
    if (!$slot) {
        return ['ok' => false, 'error' => 'La franja no existe en este periodo.'];
    }
    [$validFrom, $dateError] = swim_le_valid_from($period, swim_le_post('valid_from'));
    if ($dateError !== null) {
        return ['ok' => false, 'error' => $dateError];
    }
    $validFrom = (string) $validFrom;
    $day = (string) $slot['day'];
    $dayNames = swim_days();
    $student = swim_students_brief($pdo, [$studentId])[$studentId] ?? null;
    $name = $student ? $student['name'] : 'El alumno';
    $first = explode(' ', $name)[0];
    if ($student && (string) $student['category'] === '') {
        return ['ok' => false, 'error' => $name . ' no tiene categoría: asígnale una en Alumnos.'];
    }
    $already = swim_le_covered_days($pdo, $pid, $validFrom, [$studentId])[$studentId][$day] ?? null;
    if ($already !== null && $already['slot_id'] !== $slotId) {
        return ['ok' => false, 'error' => $first . ' ya tiene clase el ' . ($dayNames[$day] ?? $day) . ' a las ' . $already['start_time'] . '. Para cambiarla usa el Horario curso.'];
    }

    $pdo->beginTransaction();
    $error = swim_place_student($pdo, $period, $slotId, $studentId, $validFrom, 'lista_espera');
    if ($error !== null) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $error];
    }
    $requested = swim_le_requested_days($period, (string) $enroll['requested_days']);
    $covered = array_keys(swim_le_covered_days($pdo, $pid, $validFrom, [$studentId])[$studentId] ?? []);
    $pending = array_values(array_diff($requested, $covered));
    $status = (string) $enroll['status'];
    if ($pending === []) {
        $status = 'encuadrado';
        $pdo->prepare('UPDATE mod_swim_period_students SET status = :st, reject_reason = NULL, updated_at = :now WHERE period_id = :p AND student_id = :s')
            ->execute([':st' => $status, ':now' => swim_now(), ':p' => $pid, ':s' => $studentId]);
    }
    $pdo->commit();

    $sd = $pdo->prepare('SELECT cs.start_time, u.name FROM mod_swim_course_slots cs LEFT JOIN users u ON u.id = cs.teacher_user_id WHERE cs.id = :id');
    $sd->execute([':id' => $slotId]);
    $info = $sd->fetch(PDO::FETCH_ASSOC) ?: ['start_time' => '', 'name' => ''];
    $pendingNames = array_map(static fn($d) => $dayNames[$d] ?? $d, $pending);
    $message = 'Plaza asignada a ' . $first . ' el ' . ($dayNames[$day] ?? $day) . ' a las ' . substr((string) $info['start_time'], 0, 5)
        . (trim((string) $info['name']) !== '' ? ' con ' . trim((string) $info['name']) : '')
        . ($validFrom > swim_today() ? ' desde el ' . swim_le_fmt_date($validFrom) : '') . '.'
        . ($pending === [] ? ' Sale de la lista de espera.' : ' También solicitó ' . implode(' y ', $pendingNames) . '.');
    return swim_logged($pdo, 'lista_espera', [
        'ok' => true,
        'message' => $message,
        'student_id' => $studentId,
        'slot_id' => $slotId,
        'valid_from' => $validFrom,
        'covered' => $covered,
        'pending' => $pending,
        'also_requested' => $pendingNames,
        'status' => $status,
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion waitlist_place: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo asignar la franja.'];
}
