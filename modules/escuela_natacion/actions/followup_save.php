<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/followup_save.php  (id followup_save, permiso datos_sensibles)
// «Seguimiento de Llamada»: guarda si se ha contactado con la familia y la nota de la llamada.
// POST: period_id, student_id, called (0|1), notes.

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
    $periodId = (int) ($_POST['period_id'] ?? 0);
    $called = in_array((string) ($_POST['called'] ?? '0'), ['1', 'true', 'on', 'si'], true) ? 1 : 0;
    $notes = trim((string) ($_POST['notes'] ?? ''));
    if (mb_strlen($notes, 'UTF-8') > 2000) {
        $notes = mb_substr($notes, 0, 2000, 'UTF-8');
    }
    $period = $periodId > 0 ? swim_period($pdo, $periodId) : null;
    if (!$period) {
        return ['ok' => false, 'error' => 'Periodo no válido.'];
    }
    $st = $pdo->prepare('SELECT id FROM mod_swim_students WHERE id = :id');
    $st->execute([':id' => $studentId]);
    if ($studentId <= 0 || !$st->fetchColumn()) {
        return ['ok' => false, 'error' => 'El alumno no existe.'];
    }
    $sel = $pdo->prepare('SELECT id, called, called_at FROM mod_swim_followups WHERE student_id = :s AND period_id = :p');
    $sel->execute([':s' => $studentId, ':p' => $periodId]);
    $row = $sel->fetch(PDO::FETCH_ASSOC);
    $now = swim_now();
    // Cada guardado con «contactado» registra la hora de esa llamada (el prototipo la renueva siempre).
    $calledAt = $called ? $now : null;
    if ($row) {
        $pdo->prepare('UPDATE mod_swim_followups SET called = :c, called_at = :ca, notes = :n, called_by_user_id = :u, updated_at = :now WHERE id = :id')
            ->execute([':c' => $called, ':ca' => $calledAt, ':n' => $notes !== '' ? $notes : null, ':u' => swim_user_id() ?: null, ':now' => $now, ':id' => (int) $row['id']]);
    } else {
        $pdo->prepare('INSERT INTO mod_swim_followups (student_id, period_id, called, called_at, notes, called_by_user_id, updated_at) VALUES (:s, :p, :c, :ca, :n, :u, :now)')
            ->execute([':s' => $studentId, ':p' => $periodId, ':c' => $called, ':ca' => $calledAt, ':n' => $notes !== '' ? $notes : null, ':u' => swim_user_id() ?: null, ':now' => $now]);
    }
    return swim_logged($pdo, 'seguimiento_llamada', ['ok' => true, 'message' => 'Estado de llamada guardado correctamente', 'called' => $called, 'called_at' => $calledAt, 'student_id' => $studentId], $periodId);
} catch (Throwable $e) {
    error_log('escuela_natacion followup_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el seguimiento.'];
}
