<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/remove_period_teacher.php
// Quita un profesor de un periodo. POST: period_id, user_id, confirm (1 para confirmar si tiene carga).
// Si tiene alumnos en el horario curso o asignaciones de cribado y no llega confirm=1, devuelve
// {ok:false, needs_confirm:true, course, cribado, error} explicando cuántos.
// Al quitarlo: sus asignaciones de cribado se borran y esos alumnos vuelven a «pendiente»; sus alumnos del
// horario curso causan baja desde hoy (o desde el inicio del periodo si aún no ha empezado; el historial se
// conserva); se borran sus franjas vacías (sin alumnos ni asistencia) y su configuración de días.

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
    $period = swim_period($pdo, (int) swim_par_post('period_id'));
    if (!$period) {
        return ['ok' => false, 'error' => 'El periodo no existe.'];
    }
    $userId = (int) swim_par_post('user_id');
    $st = $pdo->prepare('SELECT t.id, u.name FROM mod_swim_period_teachers t LEFT JOIN users u ON u.id = t.user_id WHERE t.period_id = :p AND t.user_id = :u');
    $st->execute([':p' => $period['id'], ':u' => $userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'error' => 'Ese profesor no está en el periodo.'];
    }
    $name = (string) ($row['name'] ?: ('Profesor #' . $userId));
    $fromDate = max(swim_today(), (string) $period['starts_on']);
    $load = swim_par_teacher_load($pdo, (int) $period['id'], $fromDate)[$userId] ?? ['course' => 0, 'cribado' => 0];
    if (($load['course'] > 0 || $load['cribado'] > 0) && swim_par_post('confirm') !== '1') {
        $parts = [];
        if ($load['course'] > 0) { $parts[] = $load['course'] . ' alumnos en su horario curso (causarán baja de su clase desde ' . date('d/m/Y', strtotime($fromDate)) . ')'; }
        if ($load['cribado'] > 0) { $parts[] = $load['cribado'] . ' asignaciones de cribado (esos alumnos vuelven a pendientes)'; }
        return ['ok' => false, 'needs_confirm' => true, 'course' => $load['course'], 'cribado' => $load['cribado'],
            'error' => $name . ' tiene ' . implode(' y ', $parts) . '. Confirma para quitarlo.'];
    }

    $pdo->beginTransaction();
    // 1) Cribado → alumnos a pendientes.
    $a = $pdo->prepare('SELECT DISTINCT student_id FROM mod_swim_cribado_assignments WHERE period_id = :p AND teacher_user_id = :u');
    $a->execute([':p' => $period['id'], ':u' => $userId]);
    $cribadoStudents = array_map('intval', $a->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p AND teacher_user_id = :u')->execute([':p' => $period['id'], ':u' => $userId]);
    foreach ($cribadoStudents as $sid) {
        swim_refresh_period_student($pdo, $period, $sid);
    }
    // 2) Horario curso: baja de sus alumnos desde $fromDate (sin borrar historial).
    $lastDay = date('Y-m-d', strtotime($fromDate . ' -1 day'));
    $slots = $pdo->prepare('SELECT id FROM mod_swim_course_slots WHERE period_id = :p AND teacher_user_id = :u');
    $slots->execute([':p' => $period['id'], ':u' => $userId]);
    $slotIds = array_map('intval', $slots->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $delFuture = $pdo->prepare('DELETE FROM mod_swim_slot_students WHERE slot_id = :s AND valid_from >= :d');
    $close = $pdo->prepare('UPDATE mod_swim_slot_students SET valid_until = :last WHERE slot_id = :s AND (valid_until IS NULL OR valid_until >= :d)');
    $anyStudent = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_slot_students WHERE slot_id = :s');
    $anyMark = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_daily_marks WHERE slot_id = :s OR origin_slot_id = :s2');
    $delSlot = $pdo->prepare('DELETE FROM mod_swim_course_slots WHERE id = :id');
    $deleted = 0;
    foreach ($slotIds as $sid) {
        $delFuture->execute([':s' => $sid, ':d' => $fromDate]);
        $close->execute([':last' => $lastDay, ':s' => $sid, ':d' => $fromDate]);
        $anyStudent->execute([':s' => $sid]);
        $anyMark->execute([':s' => $sid, ':s2' => $sid]);
        if ((int) $anyStudent->fetchColumn() === 0 && (int) $anyMark->fetchColumn() === 0) {
            $delSlot->execute([':id' => $sid]);
            $deleted++;
        }
    }
    // 3) Configuración del profesor en el periodo.
    $pdo->prepare('DELETE FROM mod_swim_period_teacher_days WHERE period_id = :p AND user_id = :u')->execute([':p' => $period['id'], ':u' => $userId]);
    $pdo->prepare('DELETE FROM mod_swim_period_teachers WHERE period_id = :p AND user_id = :u')->execute([':p' => $period['id'], ':u' => $userId]);
    $pdo->commit();

    $msg = $name . ' ya no está en «' . $period['name'] . '».';
    if ($cribadoStudents !== []) { $msg .= ' ' . count($cribadoStudents) . ' alumnos vuelven a pendientes del cribado.'; }
    if ($load['course'] > 0) { $msg .= ' ' . $load['course'] . ' alumnos quedan sin clase en el horario curso.'; }
    return swim_logged($pdo, 'profesor_baja', ['ok' => true, 'message' => $msg, 'deleted_slots' => $deleted, 'released_students' => count($cribadoStudents), 'course_students' => $load['course']]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion remove_period_teacher: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo quitar el profesor del periodo.'];
}
