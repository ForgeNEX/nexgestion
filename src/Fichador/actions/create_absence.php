<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/fichador/actions/create_absence.php - Crear reporte de ausencia/baja

/** @var PDO $pdo */
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_validation.php';

require_once __DIR__ . '/_guard.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_panel.fichar', 'fichador_reportes.solicitar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

fichador_ensure_schema($pdo);

$userId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    return ['ok' => false, 'error' => 'No hay sesión activa para reportar ausencia.'];
}

$type = strtolower(trim((string) ($_POST['absence_type'] ?? '')));
$startDate = trim((string) ($_POST['start_date'] ?? ''));
$startTime = trim((string) ($_POST['start_time'] ?? ''));
$endDate = trim((string) ($_POST['end_date'] ?? ''));
$endTime = trim((string) ($_POST['end_time'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

if (!in_array($type, ['baja', 'ausencia', 'vacaciones', 'permiso'], true)) {
    return ['ok' => false, 'error' => 'Tipo de ausencia inválido.'];
}
if (!fichador_valid_absence_range($startDate, $endDate, $startTime, $endTime)) {
    return ['ok' => false, 'error' => 'Indica un rango de fechas y horas válido. Deja ambas horas vacías para días completos.'];
}

try {
    $stmt = $pdo->prepare('
        INSERT INTO time_clock_absences (user_id, absence_type, start_date, start_time, end_date, end_time, notes, status)
        VALUES (:user_id, :absence_type, :start_date, :start_time, :end_date, :end_time, :notes, :status)
    ');
    $stmt->execute([
        ':user_id' => $userId,
        ':absence_type' => $type,
        ':start_date' => $startDate,
        ':start_time' => $startTime !== '' ? $startTime : null,
        ':end_date' => $endDate,
        ':end_time' => $endTime !== '' ? $endTime : null,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 500, 'UTF-8') : null,
        ':status' => 'pending',
    ]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al crear ausencia: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo registrar la ausencia.'];
}
