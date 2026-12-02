<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/student_quick_delete.php  (id attendance_student_delete)
// «¿Eliminar alumno?»: baja lógica (is_active = 0) y cierre de sus franjas del horario curso desde hoy.
// No borra el historial (asistencias pasadas, seguimientos, altas anteriores).
// POST: student_id.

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
    $st = $pdo->prepare('SELECT id, first_name, last_name, is_active FROM mod_swim_students WHERE id = :id');
    $st->execute([':id' => $studentId]);
    $student = $studentId > 0 ? $st->fetch(PDO::FETCH_ASSOC) : false;
    if (!$student) {
        return ['ok' => false, 'error' => 'El alumno no existe.'];
    }
    $name = trim((string) $student['first_name'] . ' ' . (string) $student['last_name']);
    $today = swim_today();
    $now = swim_now();

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE mod_swim_students SET is_active = 0, updated_at = :now WHERE id = :id')->execute([':now' => $now, ':id' => $studentId]);
    // Franjas abiertas (vigentes o futuras) → se cierran desde hoy con recálculo en cascada del día del profesor.
    $open = $pdo->prepare('SELECT DISTINCT cs.id AS slot_id, cs.period_id FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE ss.student_id = :s AND (ss.valid_until IS NULL OR ss.valid_until >= :d)');
    $open->execute([':s' => $studentId, ':d' => $today]);
    $closed = 0;
    $periods = [];
    foreach ($open->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $pid = (int) $row['period_id'];
        $periods[$pid] ??= swim_period($pdo, $pid);
        if (!$periods[$pid]) {
            continue;
        }
        swim_remove_student($pdo, $periods[$pid], (int) $row['slot_id'], $studentId, $today);
        $closed++;
    }
    // Baja en los periodos no terminados (sale de la bandeja del cribado) y fuera del pre-horario.
    $pids = $pdo->prepare('SELECT ps.period_id FROM mod_swim_period_students ps INNER JOIN mod_swim_periods p ON p.id = ps.period_id WHERE ps.student_id = :s AND p.ends_on >= :d');
    $pids->execute([':s' => $studentId, ':d' => $today]);
    $upd = $pdo->prepare("UPDATE mod_swim_period_students SET status = 'baja', updated_at = :now WHERE period_id = :p AND student_id = :s");
    $delAssign = $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s');
    foreach (array_map('intval', $pids->fetchAll(PDO::FETCH_COLUMN) ?: []) as $pid) {
        $upd->execute([':now' => $now, ':p' => $pid, ':s' => $studentId]);
        $delAssign->execute([':p' => $pid, ':s' => $studentId]);
    }
    // Marcas futuras (avisos, reservas de apoyo): ya no aplican. Las de hoy y anteriores se conservan.
    $pdo->prepare('DELETE FROM mod_swim_daily_marks WHERE student_id = :s AND mark_date > :d')->execute([':s' => $studentId, ':d' => $today]);
    $pdo->commit();

    // Texto del prototipo (la vista lo muestra en rojo). Es una baja lógica: el historial se conserva.
    return swim_logged($pdo, 'alumno_baja', ['ok' => true, 'message' => 'Alumno eliminado de la base de datos',
        'note' => 'Baja registrada: ' . $name . ($closed > 0 ? ', retirado de ' . $closed . ' franja' . ($closed === 1 ? '' : 's') . ' del horario curso' : '') . '. El historial se conserva.',
        'student_id' => $studentId, 'closed_slots' => $closed]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion student_quick_delete: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo dar de baja al alumno.'];
}
