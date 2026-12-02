<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: retira a un alumno de su clase de un día (vuelve a Pendientes).
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/cribado_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;
/** @var PDO $pdo */
try {
    $period = swim_cb_period_from_post($pdo);
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $day = strtoupper(trim((string) ($_POST['day'] ?? '')));
    if ($studentId <= 0 || !isset(swim_days()[$day])) {
        return ['ok' => false, 'error' => 'Faltan datos del alumno o del día.'];
    }
    $who = $pdo->prepare('SELECT a.teacher_user_id, a.franja, s.first_name, s.last_name FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p AND a.student_id = :s AND a.day = :d');
    $who->execute([':p' => $period['id'], ':s' => $studentId, ':d' => $day]);
    $row = $who->fetch(PDO::FETCH_ASSOC) ?: null;
    $pdo->beginTransaction();
    $del = $pdo->prepare('DELETE FROM mod_swim_cribado_assignments WHERE period_id = :p AND student_id = :s AND day = :d');
    $del->execute([':p' => $period['id'], ':s' => $studentId, ':d' => $day]);
    if ($del->rowCount() === 0) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'El alumno no tenía clase asignada ese día.'];
    }
    swim_refresh_period_student($pdo, $period, $studentId);
    // Como el pre-horario de Vercel: el alumno vuelve a la bandeja con el motivo de la retirada.
    $pdo->prepare("UPDATE mod_swim_period_students SET reject_reason = :r, updated_at = :now WHERE period_id = :p AND student_id = :s AND status <> 'encuadrado'")
        ->execute([':r' => 'Ubicación removida manualmente', ':now' => swim_now(), ':p' => $period['id'], ':s' => $studentId]);
    $pdo->commit();
    $name = $row ? trim((string) $row['first_name'] . ' ' . (string) $row['last_name']) : 'Alumno #' . $studentId;
    $teacher = $row ? swim_cb_teacher($pdo, (int) $period['id'], (int) $row['teacher_user_id']) : null;
    swim_logged($pdo, 'cribado_retirada', ['ok' => true, 'message' => $name . ' retirado de la clase' . ($teacher ? ' de ' . $teacher['name'] : '') . ' · ' . swim_days()[$day] . ($row ? ' ' . $row['franja'] : ''), 'student_id' => $studentId, 'day' => $day], (int) $period['id']);
    return ['ok' => true, 'tone' => 'info', 'message' => 'Alumno retirado de la clase'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_unassign: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo retirar el alumno.'];
}
