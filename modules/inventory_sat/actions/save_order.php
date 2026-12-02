<?php
require_once __DIR__ . '/_guard.php';
$guard = inventory_sat_action_bootstrap(__FILE__, ['sat_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/inventory_sat/actions/save_order.php
require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$deviceType = trim((string) ($_POST['device_type'] ?? ''));
$deviceBrand = trim((string) ($_POST['device_brand'] ?? ''));
$deviceModel = trim((string) ($_POST['device_model'] ?? ''));
$deviceSn = trim((string) ($_POST['device_sn'] ?? ''));
$reportedIssue = trim((string) ($_POST['reported_issue'] ?? ''));
$technicalNotes = trim((string) ($_POST['technical_notes'] ?? ''));
$status = $_POST['status'] ?? 'received';
$laborCost = (float) ($_POST['labor_cost'] ?? 0.00);
$estimatedDelivery = trim((string) ($_POST['estimated_delivery'] ?? ''));

if ($clientId <= 0 || $deviceType === '' || $reportedIssue === '') {
    return ['ok' => false, 'error' => 'Cliente, tipo de equipo y problema reportado son obligatorios.'];
}

$estDelivSql = null;
if ($estimatedDelivery !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $estimatedDelivery)) {
    $estDelivSql = $estimatedDelivery;
}

try {
    if ($id > 0) {
        $update = $pdo->prepare('
            UPDATE mod_sat_orders 
            SET client_id=?, device_type=?, device_brand=?, device_model=?, device_sn=?, reported_issue=?, technical_notes=?, status=?, labor_cost=?, estimated_delivery=?
            WHERE id=?
        ');
        $update->execute([$clientId, $deviceType, $deviceBrand, $deviceModel, $deviceSn, $reportedIssue, $technicalNotes, $status, $laborCost, $estDelivSql, $id]);
    } else {
        $insert = $pdo->prepare('
            INSERT INTO mod_sat_orders (client_id, device_type, device_brand, device_model, device_sn, reported_issue, technical_notes, status, labor_cost, estimated_delivery) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $insert->execute([$clientId, $deviceType, $deviceBrand, $deviceModel, $deviceSn, $reportedIssue, $technicalNotes, $status, $laborCost, $estDelivSql]);
        $id = $pdo->lastInsertId();
    }

    if ($_POST['id'] == 0) {
        // Redirigir a la vista detallada al crear
        header("HX-Redirect: router.php?view=sat_order_form&id=" . $id);
        exit;
    }
    
    $_GET['id'] = $id; // for HTMX view reload if editing in form
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error save_order sat: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la orden de trabajo.'];
}
