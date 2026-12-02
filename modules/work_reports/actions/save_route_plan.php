<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_planner.crear'], ['POST']);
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

$planDate = trim((string) ($_POST['plan_date'] ?? ''));
$planId = max(0, (int) ($_POST['plan_id'] ?? 0));
$clientId = max(0, (int) ($_POST['client_id'] ?? 0));
$title = trim((string) ($_POST['title'] ?? 'Plan diario'));
$notes = trim((string) ($_POST['notes'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $planDate)) {
    echo json_encode(['status' => 'error', 'message' => 'Fecha invalida.']);
    exit;
}
if ($title === '') $title = 'Plan diario';

try {
    if ($clientId > 0) {
        $client = $pdo->prepare('SELECT 1 FROM clients WHERE id = ? LIMIT 1');
        $client->execute([$clientId]);
        if (!$client->fetchColumn()) throw new RuntimeException('El cliente seleccionado no existe.');
    }
    if ($planId > 0) {
        $stmt = $pdo->prepare('UPDATE work_route_plans SET plan_date = ?, client_id = ?, title = ?, notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $stmt->execute([$planDate, $clientId ?: null, $title, $notes, $planId]);
        if ($stmt->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT 1 FROM work_route_plans WHERE id = ? LIMIT 1');
            $exists->execute([$planId]);
            if (!$exists->fetchColumn()) throw new RuntimeException('La tarea no existe.');
        }
    } else {
        $driver = defined('DB_DRIVER') ? strtolower((string) DB_DRIVER) : '';
        $recentCondition = $driver === 'sqlite'
            ? "created_at >= datetime('now', '-30 seconds')"
            : "created_at >= (CURRENT_TIMESTAMP - INTERVAL 30 SECOND)";
        $existing = $pdo->prepare("
            SELECT id
            FROM work_route_plans
            WHERE created_by = ?
              AND plan_date = ?
              AND title = ?
              AND COALESCE(notes, '') = ?
              AND status = 'draft'
              AND {$recentCondition}
            ORDER BY id DESC
            LIMIT 1
        ");
        $existing->execute([(int) $user['id'], $planDate, $title, $notes]);
        $existingPlanId = (int) ($existing->fetchColumn() ?: 0);
        if ($existingPlanId > 0) {
            echo json_encode(['status' => 'success', 'plan_id' => $existingPlanId, 'existing' => true]);
            exit;
        }
        $stmt = $pdo->prepare('INSERT INTO work_route_plans (plan_date, client_id, title, notes, created_by) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$planDate, $clientId ?: null, $title, $notes, (int) $user['id']]);
        $planId = (int) $pdo->lastInsertId();
    }
    echo json_encode(['status' => 'success', 'plan_id' => $planId, 'existing' => false]);
    exit;
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}
