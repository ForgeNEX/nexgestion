<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = informatica_ti_action_bootstrap(__FILE__, ['it_companion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/maintenance_ops.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$assetId = (int) ($_POST['asset_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$assetType = trim((string) ($_POST['asset_type'] ?? ''));
$assetName = trim((string) ($_POST['asset_name'] ?? ''));
$manufacturer = trim((string) ($_POST['manufacturer'] ?? ''));
$model = trim((string) ($_POST['model'] ?? ''));
$assetTag = trim((string) ($_POST['asset_tag'] ?? ''));
$serialNumber = trim((string) ($_POST['serial_number'] ?? ''));
$ipAddress = trim((string) ($_POST['ip_address'] ?? ''));
$macAddress = trim((string) ($_POST['mac_address'] ?? ''));
$locationText = trim((string) ($_POST['location_text'] ?? ''));
$systemVersion = trim((string) ($_POST['system_version'] ?? ''));
$purchaseDate = trim((string) ($_POST['purchase_date'] ?? ''));
$purchaseCostRaw = trim((string) ($_POST['purchase_cost'] ?? ''));
$warrantyExpiresAt = trim((string) ($_POST['warranty_expires_at'] ?? ''));
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$supplierId = (int) ($_POST['supplier_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? 'activo')));
$notes = trim((string) ($_POST['notes'] ?? ''));
$brandModel = trim($manufacturer . ' ' . $model);

if ($assetId <= 0 || $clientId <= 0 || $assetType === '' || $assetName === '') {
    return ['ok' => false, 'error' => 'Activo, cliente, tipo y nombre son obligatorios.', 'selected_asset_id' => $assetId];
}
$allowedStatus = array_keys(it_inventory_asset_status_catalog());
if (!in_array($status, $allowedStatus, true)) {
    $status = 'activo';
}
$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
if ($purchaseDate !== '' && !preg_match($datePattern, $purchaseDate)) {
    return ['ok' => false, 'error' => 'La fecha de compra no es válida.', 'selected_asset_id' => $assetId];
}
if ($warrantyExpiresAt !== '' && !preg_match($datePattern, $warrantyExpiresAt)) {
    return ['ok' => false, 'error' => 'La fecha de fin de garantía no es válida.', 'selected_asset_id' => $assetId];
}
$purchaseCost = null;
if ($purchaseCostRaw !== '') {
    if (!is_numeric($purchaseCostRaw) || (float) $purchaseCostRaw < 0) {
        return ['ok' => false, 'error' => 'El coste de compra no es válido.', 'selected_asset_id' => $assetId];
    }
    $purchaseCost = round((float) $purchaseCostRaw, 2);
}

try {
    it_maintenance_ensure_schema($pdo);
    it_inventory_ensure_schema($pdo);
    it_inventory_ensure_asset_columns($pdo);

    $assetStmt = $pdo->prepare('SELECT id, client_id FROM mod_it_assets WHERE id = :asset_id LIMIT 1');
    $assetStmt->execute([':asset_id' => $assetId]);
    $existing = $assetStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!is_array($existing)) {
        return ['ok' => false, 'error' => 'Activo no encontrado.', 'selected_asset_id' => $assetId];
    }

    $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE id = :client_id LIMIT 1');
    $clientStmt->execute([':client_id' => $clientId]);
    if (!$clientStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Cliente no encontrado.', 'selected_asset_id' => $assetId];
    }

    if ($assignedUserId > 0) {
        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $userCheck->execute([':id' => $assignedUserId]);
        if (!$userCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable indicado no existe.', 'selected_asset_id' => $assetId];
        }
    }
    if ($supplierId > 0) {
        $supplierCheck = $pdo->prepare('SELECT id FROM mod_it_suppliers WHERE id = :id LIMIT 1');
        $supplierCheck->execute([':id' => $supplierId]);
        if (!$supplierCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El proveedor indicado no existe.', 'selected_asset_id' => $assetId];
        }
    }

    if ((int) $existing['client_id'] !== $clientId) {
        $deviceStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_it_companion_devices WHERE asset_id = :asset_id');
        $deviceStmt->execute([':asset_id' => $assetId]);
        if ((int) $deviceStmt->fetchColumn() > 0) {
            return [
                'ok' => false,
                'error' => 'No se puede reasignar el cliente mientras el activo conserva un companion. Revócalo y gestiona la reasignación como sustitución.',
                'selected_asset_id' => $assetId,
            ];
        }
        $pairingStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_it_companion_pairings WHERE asset_id = :asset_id AND used_at IS NULL');
        $pairingStmt->execute([':asset_id' => $assetId]);
        if ((int) $pairingStmt->fetchColumn() > 0) {
            return [
                'ok' => false,
                'error' => 'No se puede reasignar el cliente mientras exista un pairing pendiente para este activo.',
                'selected_asset_id' => $assetId,
            ];
        }
    }

    $stmt = $pdo->prepare(
        'UPDATE mod_it_assets SET
            client_id = :client_id, asset_type = :asset_type, asset_name = :asset_name,
            brand_model = :brand_model, manufacturer = :manufacturer, model = :model, asset_tag = :asset_tag,
            serial_number = :serial_number, ip_address = :ip_address, mac_address = :mac_address,
            location_text = :location_text, system_version = :system_version,
            purchase_date = :purchase_date, purchase_cost = :purchase_cost, warranty_expires_at = :warranty_expires_at,
            assigned_user_id = :assigned_user_id, supplier_id = :supplier_id,
            status = :status, notes = :notes,
            updated_at = CURRENT_TIMESTAMP
         WHERE id = :asset_id'
    );
    $stmt->execute([
        ':client_id' => $clientId,
        ':asset_type' => mb_substr($assetType, 0, 60, 'UTF-8'),
        ':asset_name' => mb_substr($assetName, 0, 180, 'UTF-8'),
        ':brand_model' => $brandModel !== '' ? mb_substr($brandModel, 0, 180, 'UTF-8') : null,
        ':manufacturer' => $manufacturer !== '' ? mb_substr($manufacturer, 0, 120, 'UTF-8') : null,
        ':model' => $model !== '' ? mb_substr($model, 0, 120, 'UTF-8') : null,
        ':asset_tag' => $assetTag !== '' ? mb_substr($assetTag, 0, 80, 'UTF-8') : null,
        ':serial_number' => $serialNumber !== '' ? mb_substr($serialNumber, 0, 180, 'UTF-8') : null,
        ':ip_address' => $ipAddress !== '' ? mb_substr($ipAddress, 0, 80, 'UTF-8') : null,
        ':mac_address' => $macAddress !== '' ? mb_substr($macAddress, 0, 80, 'UTF-8') : null,
        ':location_text' => $locationText !== '' ? mb_substr($locationText, 0, 200, 'UTF-8') : null,
        ':system_version' => $systemVersion !== '' ? mb_substr($systemVersion, 0, 120, 'UTF-8') : null,
        ':purchase_date' => $purchaseDate !== '' ? $purchaseDate : null,
        ':purchase_cost' => $purchaseCost,
        ':warranty_expires_at' => $warrantyExpiresAt !== '' ? $warrantyExpiresAt : null,
        ':assigned_user_id' => $assignedUserId > 0 ? $assignedUserId : null,
        ':supplier_id' => $supplierId > 0 ? $supplierId : null,
        ':status' => $status,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':asset_id' => $assetId,
    ]);
    return ['ok' => true, 'selected_asset_id' => $assetId, 'message' => 'Ficha del activo actualizada.'];
} catch (Throwable $e) {
    error_log('Error it update_asset: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la ficha del activo.', 'selected_asset_id' => $assetId];
}
