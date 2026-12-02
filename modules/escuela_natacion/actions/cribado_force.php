<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: «Forzar» (pre-horario de Vercel). Coloca al alumno en un bloque ignorando cupo, mezcla y
// especialidad. POST: period_id, student_id, teacher_user_id, day, franja y reason (opcional).
// Queda marcado como forzado (auditoría FORCED) y la consolidación lo respeta.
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
    if ((string) ($period['status'] ?? '') === 'cerrado') {
        return ['ok' => false, 'error' => 'El periodo está cerrado.'];
    }
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $teacherId = (int) ($_POST['teacher_user_id'] ?? 0);
    $day = strtoupper(trim((string) ($_POST['day'] ?? '')));
    $franja = swim_valid_time((string) ($_POST['franja'] ?? ''));
    $reason = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['reason'] ?? '')) ?? '');
    if ($studentId <= 0 || $teacherId <= 0 || $franja === null) {
        return ['ok' => false, 'error' => 'Elige día, profesor y franja.'];
    }
    if (!isset(swim_days()[$day]) || !in_array($day, $period['weekdays_list'], true)) {
        return ['ok' => false, 'error' => 'El día no es lectivo en este periodo.'];
    }
    if (mb_strlen($reason) > 255) {
        return ['ok' => false, 'error' => 'El motivo no puede superar 255 caracteres.'];
    }
    $st = $pdo->prepare('SELECT ps.status, s.first_name, s.last_name, s.is_active FROM mod_swim_period_students ps INNER JOIN mod_swim_students s ON s.id = ps.student_id WHERE ps.period_id = :p AND ps.student_id = :s');
    $st->execute([':p' => $period['id'], ':s' => $studentId]);
    $student = $st->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        return ['ok' => false, 'error' => 'El alumno no está inscrito en este periodo.'];
    }
    if ((string) $student['status'] === 'baja' || (int) $student['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'El alumno está de baja.'];
    }
    $teacher = swim_cb_teacher($pdo, (int) $period['id'], $teacherId);
    if (!$teacher) {
        return ['ok' => false, 'error' => 'El profesor no pertenece a este periodo.'];
    }
    $cfg = $teacher['days'][$day] ?? null;
    if (!$cfg || !$cfg['is_active']) {
        return ['ok' => false, 'error' => $teacher['name'] . ' no trabaja el ' . swim_days()[$day] . ' en este periodo.'];
    }
    $pdo->beginTransaction();
    $err = swim_cribado_force($pdo, $period, $studentId, $teacherId, $day, $franja, $reason);
    if ($err !== null) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => $err];
    }
    $pdo->commit();
    $name = trim((string) $student['first_name'] . ' ' . (string) $student['last_name']);
    $msg = '⚡ ' . $name . ' forzado con ' . $teacher['name'] . ' · ' . swim_days()[$day] . ' ' . $franja . ' (queda marcado en la auditoría)';
    swim_log($pdo, 'cribado_forzado', $msg . ($reason !== '' ? ' — ' . $reason : ''), ['student_id' => $studentId, 'teacher_user_id' => $teacherId, 'day' => $day, 'franja' => $franja, 'reason' => $reason], (int) $period['id']);
    return ['ok' => true, 'message' => $msg, 'student_id' => $studentId];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_force: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo forzar la asignación (¿está aplicada la migración 2.2.0?).'];
}
