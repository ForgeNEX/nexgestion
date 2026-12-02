<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/actions/review_absence.php - Aprobar o rechazar ausencias (admin)

/** @var PDO $pdo */
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_audit.php';

require_once __DIR__ . '/_guard.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

fichador_ensure_schema($pdo);

$reviewerId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
if ($reviewerId <= 0) {
    return ['ok' => false, 'error' => 'No hay sesión activa para revisar ausencias.'];
}

$absenceId = (int) ($_POST['absence_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? '')));
$reviewNotes = trim((string) ($_POST['review_notes'] ?? ''));

if ($absenceId <= 0) {
    return ['ok' => false, 'error' => 'Ausencia inválida.'];
}
if (!in_array($status, ['approved', 'rejected'], true)) {
    return ['ok' => false, 'error' => 'Estado de revisión inválido.'];
}

try {
    $pdo->beginTransaction();
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $beforeStmt = $pdo->prepare('SELECT * FROM time_clock_absences WHERE id = :id LIMIT 1' . ($driver === 'sqlite' ? '' : ' FOR UPDATE'));
    $beforeStmt->execute([':id' => $absenceId]);
    $beforeState = $beforeStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($beforeState === null) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'La ausencia ya no existe.'];
    }
    if ((string) ($beforeState['status'] ?? '') !== 'pending') {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'La ausencia ya fue revisada.'];
    }

    $stmt = $pdo->prepare('
        UPDATE time_clock_absences
        SET status = :status,
            reviewed_by = :reviewed_by,
            reviewed_at = CURRENT_TIMESTAMP,
            review_notes = :review_notes
        WHERE id = :id AND status = :pending_status
    ');
    $stmt->execute([
        ':status' => $status,
        ':reviewed_by' => $reviewerId,
        ':review_notes' => $reviewNotes !== '' ? mb_substr($reviewNotes, 0, 500, 'UTF-8') : null,
        ':id' => $absenceId,
        ':pending_status' => 'pending',
    ]);
    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'La ausencia cambió mientras se estaba revisando.'];
    }

    $afterStmt = $pdo->prepare('SELECT * FROM time_clock_absences WHERE id = :id LIMIT 1');
    $afterStmt->execute([':id' => $absenceId]);
    $afterState = $afterStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    fichador_audit_log(
        $pdo,
        'time_clock_absences',
        (string) $absenceId,
        'review_absence_' . $status,
        $beforeState,
        $afterState,
        $reviewNotes !== '' ? $reviewNotes : 'Revisión administrativa de ausencia',
        $reviewerId > 0 ? $reviewerId : null
    );
    $pdo->commit();

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al revisar ausencia: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la ausencia.'];
}
