<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_mantenimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/maintenance_ops.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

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
$status = trim((string) ($_POST['status'] ?? 'activo'));
$notes = trim((string) ($_POST['notes'] ?? ''));

// brand_model se conserva por compatibilidad con las pantallas y busquedas
// que ya existian (companion, filtros de mantenimiento): se deriva de
// fabricante + modelo para no duplicar la captura del dato.
$brandModel = trim($manufacturer . ' ' . $model);

if ($clientId <= 0 || $assetType === '' || $assetName === '') {
    return ['ok' => false, 'error' => 'Cliente, tipo y nombre del activo son obligatorios.', 'selected_client_id' => $clientId];
}

$allowedStatus = array_keys(it_inventory_asset_status_catalog());
if (!in_array($status, $allowedStatus, true)) {
    $status = 'activo';
}

$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
if ($purchaseDate !== '' && !preg_match($datePattern, $purchaseDate)) {
    return ['ok' => false, 'error' => 'La fecha de compra no es válida.', 'selected_client_id' => $clientId];
}
if ($warrantyExpiresAt !== '' && !preg_match($datePattern, $warrantyExpiresAt)) {
    return ['ok' => false, 'error' => 'La fecha de fin de garantía no es válida.', 'selected_client_id' => $clientId];
}

$purchaseCost = null;
if ($purchaseCostRaw !== '') {
    if (!is_numeric($purchaseCostRaw) || (float) $purchaseCostRaw < 0) {
        return ['ok' => false, 'error' => 'El coste de compra no es válido.', 'selected_client_id' => $clientId];
    }
    $purchaseCost = round((float) $purchaseCostRaw, 2);
}

try {
    it_maintenance_ensure_schema($pdo);
    it_inventory_ensure_schema($pdo);
    it_inventory_ensure_asset_columns($pdo);

    if ($assignedUserId > 0) {
        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $userCheck->execute([':id' => $assignedUserId]);
        if (!$userCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable indicado no existe.', 'selected_client_id' => $clientId];
        }
    }
    if ($supplierId > 0) {
        $supplierCheck = $pdo->prepare('SELECT id FROM mod_it_suppliers WHERE id = :id LIMIT 1');
        $supplierCheck->execute([':id' => $supplierId]);
        if (!$supplierCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El proveedor indicado no existe.', 'selected_client_id' => $clientId];
        }
    }

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_assets
        (client_id, asset_type, asset_name, brand_model, manufacturer, model, asset_tag, serial_number,
         ip_address, mac_address, location_text, system_version, purchase_date, purchase_cost,
         warranty_expires_at, assigned_user_id, supplier_id, status, notes, created_at, updated_at)
        VALUES
        (:client_id, :asset_type, :asset_name, :brand_model, :manufacturer, :model, :asset_tag, :serial_number,
         :ip_address, :mac_address, :location_text, :system_version, :purchase_date, :purchase_cost,
         :warranty_expires_at, :assigned_user_id, :supplier_id, :status, :notes, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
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
    ]);
    return ['ok' => true, 'selected_client_id' => $clientId, 'message' => 'Activo registrado en el inventario.'];
} catch (Throwable $e) {
    error_log('Error it create_asset: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el activo.', 'selected_client_id' => $clientId];
}
