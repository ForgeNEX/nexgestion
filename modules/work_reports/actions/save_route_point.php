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

$planId = (int) ($_POST['plan_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));
$lat = (float) ($_POST['lat'] ?? 0);
$lng = (float) ($_POST['lng'] ?? 0);
$priority = strtolower(trim((string) ($_POST['priority'] ?? 'medium')));
$assigneeUserId = (int) ($_POST['assignee_user_id'] ?? 0);
$markerIcon = strtolower(trim((string) ($_POST['marker_icon'] ?? 'map-pin')));
$markerColor = strtolower(trim((string) ($_POST['marker_color'] ?? '#2563eb')));

if ($planId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Plan invalido.']);
    exit;
}
if ($title === '') {
    echo json_encode(['status' => 'error', 'message' => 'Titulo obligatorio.']);
    exit;
}
if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    echo json_encode(['status' => 'error', 'message' => 'Coordenadas invalidas.']);
    exit;
}
if (!in_array($priority, ['low', 'medium', 'high', 'critical'], true)) {
    $priority = 'medium';
}
if (!preg_match('/^[a-z0-9-]{2,40}$/', $markerIcon)) {
    $markerIcon = 'map-pin';
}
if (!preg_match('/^#[0-9a-f]{6}$/i', $markerColor)) {
    $markerColor = '#2563eb';
}

try {
    if ($clientId > 0) {
        $stmtClient = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
        $stmtClient->execute([$clientId]);
        if (!$stmtClient->fetchColumn()) {
            echo json_encode(['status' => 'error', 'message' => 'El cliente seleccionado no existe.']);
            exit;
        }
    }
    if ($assigneeUserId > 0) {
        $stmtAssignee = $pdo->prepare('
            SELECT 1
            FROM work_route_plan_members
            WHERE plan_id = ? AND user_id = ?
            LIMIT 1
        ');
        $stmtAssignee->execute([$planId, $assigneeUserId]);
        if (!$stmtAssignee->fetchColumn()) {
            echo json_encode(['status' => 'error', 'message' => 'El responsable debe formar parte del equipo asignado a la tarea.']);
            exit;
        }
    }

    if (function_exists('column_exists') && !column_exists($pdo, DB_DRIVER, 'work_route_plan_points', 'marker_icon')) {
        $sql = strtolower((string) DB_DRIVER) === 'sqlite'
            ? "ALTER TABLE work_route_plan_points ADD COLUMN marker_icon VARCHAR(40) NULL"
            : "ALTER TABLE work_route_plan_points ADD COLUMN marker_icon VARCHAR(40) NULL AFTER sort_order";
        $pdo->exec($sql);
    }
    if (function_exists('column_exists') && !column_exists($pdo, DB_DRIVER, 'work_route_plan_points', 'marker_color')) {
        $sql = strtolower((string) DB_DRIVER) === 'sqlite'
            ? "ALTER TABLE work_route_plan_points ADD COLUMN marker_color VARCHAR(7) NULL"
            : "ALTER TABLE work_route_plan_points ADD COLUMN marker_color VARCHAR(7) NULL AFTER marker_icon";
        $pdo->exec($sql);
    }

    $stmtOrder = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM work_route_plan_points WHERE plan_id = ?");
    $stmtOrder->execute([$planId]);
    $sortOrder = (int) ($stmtOrder->fetchColumn() ?: 1);

    $stmtExisting = $pdo->prepare("
        SELECT p.*, c.name AS client_name, u.name AS assignee_name
        FROM work_route_plan_points p
        LEFT JOIN clients c ON c.id = p.client_id
        LEFT JOIN users u ON u.id = p.assignee_user_id
        WHERE p.plan_id = ?
          AND p.title = ?
          AND ((p.address IS NULL AND ? = '') OR p.address = ?)
          AND ABS(p.lat - ?) < 0.00001
          AND ABS(p.lng - ?) < 0.00001
          AND p.priority = ?
          AND ((p.client_id IS NULL AND ? = 0) OR p.client_id = ?)
          AND ((p.assignee_user_id IS NULL AND ? = 0) OR p.assignee_user_id = ?)
          AND COALESCE(p.marker_icon, 'map-pin') = ?
          AND COALESCE(p.marker_color, '#2563eb') = ?
        ORDER BY p.id DESC
        LIMIT 1
    ");
    $stmtExisting->execute([
        $planId,
        $title,
        $address,
        $address,
        $lat,
        $lng,
        $priority,
        $clientId,
        $clientId,
        $assigneeUserId,
        $assigneeUserId,
        $markerIcon,
        $markerColor
    ]);
    $existingPoint = $stmtExisting->fetch(PDO::FETCH_ASSOC) ?: null;
    if (is_array($existingPoint)) {
        $createdAt = strtotime((string) ($existingPoint['created_at'] ?? ''));
        if ($createdAt !== false && $createdAt >= (time() - 15)) {
            echo json_encode(['status' => 'success', 'point' => $existingPoint, 'existing' => true]);
            exit;
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO work_route_plan_points
          (plan_id, client_id, title, address, lat, lng, priority, status, assignee_user_id, sort_order, marker_icon, marker_color)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?)
    ");
    $stmt->execute([
        $planId,
        $clientId > 0 ? $clientId : null,
        $title,
        $address !== '' ? $address : null,
        $lat,
        $lng,
        $priority,
        $assigneeUserId > 0 ? $assigneeUserId : null,
        $sortOrder,
        $markerIcon,
        $markerColor
    ]);
    $pointId = (int) $pdo->lastInsertId();

    $stmtGet = $pdo->prepare("
        SELECT p.*, c.name AS client_name, u.name AS assignee_name
        FROM work_route_plan_points p
        LEFT JOIN clients c ON c.id = p.client_id
        LEFT JOIN users u ON u.id = p.assignee_user_id
        WHERE p.id = ? LIMIT 1
    ");
    $stmtGet->execute([$pointId]);
    $point = $stmtGet->fetch(PDO::FETCH_ASSOC) ?: null;

    echo json_encode(['status' => 'success', 'point' => $point, 'existing' => false]);
    exit;
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}
