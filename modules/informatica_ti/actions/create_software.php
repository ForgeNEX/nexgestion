<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_software.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
$licenseCatalogId = (int) ($_POST['license_catalog_id'] ?? 0);
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$softwareName = trim((string) ($_POST['software_name'] ?? ''));
$publisher = trim((string) ($_POST['publisher'] ?? ''));
$version = trim((string) ($_POST['version'] ?? ''));
$category = strtolower(trim((string) ($_POST['category'] ?? 'otro')));
$installType = strtolower(trim((string) ($_POST['install_type'] ?? 'perpetua')));
$seatsRaw = trim((string) ($_POST['seats'] ?? '1'));
$expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
$status = strtolower(trim((string) ($_POST['status'] ?? 'activo')));
$notes = trim((string) ($_POST['notes'] ?? ''));
$createdBy = isset($current_user_id) ? (int) $current_user_id : 0;

if ($clientId <= 0 || $softwareName === '') {
    return ['ok' => false, 'error' => 'Cliente y nombre del software son obligatorios.', 'selected_client_id' => $clientId];
}
if (!array_key_exists($category, it_inventory_software_category_catalog())) {
    $category = 'otro';
}
if (!array_key_exists($installType, it_inventory_software_install_type_catalog())) {
    $installType = 'perpetua';
}
if (!array_key_exists($status, it_inventory_software_status_catalog())) {
    $status = 'activo';
}
$seats = max(1, (int) $seatsRaw);
if ($expiresAt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt)) {
    return ['ok' => false, 'error' => 'La fecha de expiración no es válida.', 'selected_client_id' => $clientId];
}

try {
    it_inventory_ensure_schema($pdo);

    $clientCheck = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $clientCheck->execute([':id' => $clientId]);
    if (!$clientCheck->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.', 'selected_client_id' => $clientId];
    }
    if ($assetId > 0) {
        $assetCheck = $pdo->prepare('SELECT id FROM mod_it_assets WHERE id = :id AND client_id = :client_id LIMIT 1');
        $assetCheck->execute([':id' => $assetId, ':client_id' => $clientId]);
        if (!$assetCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El activo indicado no pertenece a este cliente.', 'selected_client_id' => $clientId];
        }
    }
    if ($licenseCatalogId > 0) {
        $catalogCheck = $pdo->prepare('SELECT id FROM mod_it_license_catalog WHERE id = :id LIMIT 1');
        $catalogCheck->execute([':id' => $licenseCatalogId]);
        if (!$catalogCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'La licencia de catálogo indicada no existe.', 'selected_client_id' => $clientId];
        }
    }
    if ($assignedUserId > 0) {
        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $userCheck->execute([':id' => $assignedUserId]);
        if (!$userCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable indicado no existe.', 'selected_client_id' => $clientId];
        }
    }

    $stmt = $pdo->prepare('
        INSERT INTO mod_it_client_software
        (client_id, asset_id, license_catalog_id, assigned_user_id, software_name, publisher, version,
         category, install_type, seats, expires_at, status, notes, created_by, created_at, updated_at)
        VALUES
        (:client_id, :asset_id, :license_catalog_id, :assigned_user_id, :software_name, :publisher, :version,
         :category, :install_type, :seats, :expires_at, :status, :notes, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':asset_id' => $assetId > 0 ? $assetId : null,
        ':license_catalog_id' => $licenseCatalogId > 0 ? $licenseCatalogId : null,
        ':assigned_user_id' => $assignedUserId > 0 ? $assignedUserId : null,
        ':software_name' => mb_substr($softwareName, 0, 180, 'UTF-8'),
        ':publisher' => $publisher !== '' ? mb_substr($publisher, 0, 180, 'UTF-8') : null,
        ':version' => $version !== '' ? mb_substr($version, 0, 80, 'UTF-8') : null,
        ':category' => $category,
        ':install_type' => $installType,
        ':seats' => $seats,
        ':expires_at' => $expiresAt !== '' ? $expiresAt : null,
        ':status' => $status,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':created_by' => $createdBy > 0 ? $createdBy : null,
    ]);
    return ['ok' => true, 'selected_client_id' => $clientId, 'message' => 'Software registrado.'];
} catch (Throwable $e) {
    error_log('Error it create_software: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el software.', 'selected_client_id' => $clientId];
}
