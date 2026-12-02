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
$clientId = max(0, (int) ($_POST['client_id'] ?? 0));
$title = trim((string) ($_POST['title'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));
$lat = (float) ($_POST['lat'] ?? 0);
$lng = (float) ($_POST['lng'] ?? 0);
$priority = strtolower(trim((string) ($_POST['priority'] ?? 'medium')));
$assigneeUserId = max(0, (int) ($_POST['assignee_user_id'] ?? 0));
$markerIcon = strtolower(trim((string) ($_POST['marker_icon'] ?? 'map-pin')));
$markerColor = strtolower(trim((string) ($_POST['marker_color'] ?? '#2563eb')));

if ($pointId <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Punto invalido.']);
    exit;
}
if ($title === '') {
    echo json_encode(['status' => 'error', 'message' => 'Titulo obligatorio.']);
    exit;
}
if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
    echo json_encode(['status' => 'error', 'message' => 'Coordenadas inválidas.']);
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
    $stmtPlan = $pdo->prepare('SELECT plan_id FROM work_route_plan_points WHERE id = ? LIMIT 1');
    $stmtPlan->execute([$pointId]);
    $planId = (int) ($stmtPlan->fetchColumn() ?: 0);
    if ($planId <= 0) {
        throw new RuntimeException('La parada ya no existe.');
    }
    if ($clientId > 0) {
        $client = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
        $client->execute([$clientId]);
        if (!$client->fetchColumn()) throw new RuntimeException('El cliente seleccionado no existe.');
    }
    if ($assigneeUserId > 0) {
        $assignee = $pdo->prepare('
            SELECT 1
            FROM work_route_plan_members
            WHERE plan_id = ? AND user_id = ?
            LIMIT 1
        ');
        $assignee->execute([$planId, $assigneeUserId]);
        if (!$assignee->fetchColumn()) throw new RuntimeException('El responsable debe formar parte del equipo asignado a la tarea.');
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

    $stmt = $pdo->prepare("UPDATE work_route_plan_points SET client_id = ?, title = ?, address = ?, lat = ?, lng = ?, priority = ?, assignee_user_id = ?, marker_icon = ?, marker_color = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->execute([$clientId ?: null, $title, $address !== '' ? $address : null, $lat, $lng, $priority, $assigneeUserId ?: null, $markerIcon, $markerColor, $pointId]);

    $stmtGet = $pdo->prepare("SELECT p.*, c.name AS client_name, u.name AS assignee_name FROM work_route_plan_points p LEFT JOIN clients c ON c.id = p.client_id LEFT JOIN users u ON u.id = p.assignee_user_id WHERE p.id = ? LIMIT 1");
    $stmtGet->execute([$pointId]);
    $point = $stmtGet->fetch(PDO::FETCH_ASSOC) ?: null;

    echo json_encode(['status' => 'success', 'point' => $point]);
    exit;
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}
