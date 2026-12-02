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

$raw = (string) ($_POST['ordered_ids'] ?? '');
$planId = max(0, (int) ($_POST['plan_id'] ?? 0));
if ($raw === '') {
    echo json_encode(['status' => 'error', 'message' => 'No se recibio el orden.']);
    exit;
}
if ($planId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'No se recibió la ruta a ordenar.']);
    exit;
}

$ids = array_values(array_unique(array_filter(array_map(static function ($value) {
    return (int) trim((string) $value);
}, explode(',', $raw)), static function ($id) {
    return $id > 0;
})));

if (count($ids) === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Orden invalido.']);
    exit;
}

try {
    $maxAttempts = 3;
    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        try {
            $pdo->beginTransaction();
            $plan = $pdo->prepare('SELECT id FROM work_route_plans WHERE id = ? LIMIT 1 FOR UPDATE');
            $plan->execute([$planId]);
            if (!$plan->fetchColumn()) {
                throw new RuntimeException('La tarea ya no existe.');
            }
            $current = $pdo->prepare('SELECT id FROM work_route_plan_points WHERE plan_id = ? ORDER BY id ASC FOR UPDATE');
            $current->execute([$planId]);
            $currentIds = array_map('intval', $current->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $orderedIds = $ids;
            sort($currentIds, SORT_NUMERIC);
            $comparisonIds = $orderedIds;
            sort($comparisonIds, SORT_NUMERIC);
            if ($currentIds !== $comparisonIds) {
                throw new RuntimeException('La ruta ha cambiado. Recarga la tarea antes de reordenarla.');
            }
            $stmt = $pdo->prepare("UPDATE work_route_plan_points SET sort_order = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $order = 1;
            foreach ($ids as $id) {
                $stmt->execute([$order, $id]);
                $order++;
            }
            $pdo->commit();
            echo json_encode(['status' => 'success']);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = (string) $e->getMessage();
            $isRetryable = str_contains($message, 'Deadlock found when trying to get lock')
                || str_contains($message, 'Serialization failure')
                || str_contains($message, 'Record has changed since last read');
            if (!$isRetryable || $attempt >= $maxAttempts) {
                throw $e;
            }
            usleep(150000);
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}
