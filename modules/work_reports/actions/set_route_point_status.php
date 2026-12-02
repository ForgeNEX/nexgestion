<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.ver_todos'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../auth.php';

header('Content-Type: application/json');
global $pdo;

$user = auth_get_current_user($pdo);
if (!$user) {
    echo json_encode(['status' => 'error', 'message' => 'Sesion expirada']);
    exit;
}

$pointId = (int) ($_POST['point_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? 'pending')));
$allowed = ['pending', 'assigned', 'in_progress', 'completed', 'blocked'];
if ($pointId <= 0 || !in_array($status, $allowed, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Parametros invalidos.']);
    exit;
}

try {
    if ($status === 'completed') {
        $stmt = $pdo->prepare("UPDATE work_route_plan_points SET status = ?, completed_at = CURRENT_TIMESTAMP, completed_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$status, (int) $user['id'], $pointId]);
    } else {
        $stmt = $pdo->prepare("UPDATE work_route_plan_points SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$status, $pointId]);
    }
    echo json_encode(['status' => 'success']);
    exit;
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}
