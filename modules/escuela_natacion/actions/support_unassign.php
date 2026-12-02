<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/support_unassign.php
// POST: proposal_id, student_id. Borra la marca extra de su clase de apoyo y deja al alumno en 'pendiente'.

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
    $proposalId = (int) ($_POST['proposal_id'] ?? 0);
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $st = $pdo->prepare('SELECT ss.status, ss.assigned_date, ss.assigned_slot_id, p.code FROM mod_swim_support_students ss INNER JOIN mod_swim_support_proposals p ON p.id = ss.proposal_id WHERE ss.proposal_id = :p AND ss.student_id = :s');
    $st->execute([':p' => $proposalId, ':s' => $studentId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'error' => 'El alumno no está en esa propuesta.'];
    }
    if ($row['status'] === 'pendiente') {
        return ['ok' => false, 'error' => 'El alumno no tiene ninguna clase de apoyo asignada.'];
    }
    $pdo->beginTransaction();
    $message = 'Asignación deshecha: el alumno vuelve a pendiente.';
    if ($row['assigned_date'] && $row['assigned_slot_id']) {
        $mark = $pdo->prepare('SELECT is_extra FROM mod_swim_daily_marks WHERE mark_date = :d AND slot_id = :s AND student_id = :st AND proposal_id = :p');
        $mark->execute([':d' => (string) $row['assigned_date'], ':s' => (int) $row['assigned_slot_id'], ':st' => $studentId, ':p' => $proposalId]);
        if ($mark->fetchColumn() !== false) {
            $res = swimd_remove_extra($pdo, (string) $row['assigned_date'], (int) $row['assigned_slot_id'], $studentId);
            if (empty($res['ok'])) {
                $pdo->rollBack();
                return $res;
            }
        }
    }
    $pdo->prepare("UPDATE mod_swim_support_students SET status = 'pendiente', assigned_date = NULL, assigned_slot_id = NULL WHERE proposal_id = :p AND student_id = :s")
        ->execute([':p' => $proposalId, ':s' => $studentId]);
    swimd_refresh_proposal($pdo, $proposalId);
    $pdo->commit();
    return swim_logged($pdo, 'apoyo_deshecho', ['ok' => true, 'message' => $row['code'] . ': ' . $message]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion support_unassign: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo deshacer la asignación.'];
}
