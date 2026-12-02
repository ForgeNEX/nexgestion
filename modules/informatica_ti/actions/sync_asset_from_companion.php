<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = informatica_ti_action_bootstrap(__FILE__, ['it_companion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';

$assetId = (int) ($_POST['asset_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
if ($assetId <= 0 || $clientId <= 0) {
    return ['ok' => false, 'error' => 'Cliente y activo son obligatorios.', 'selected_asset_id' => $assetId];
}

try {
    $stmt = $pdo->prepare(
        'SELECT a.asset_name, a.serial_number, a.system_version,
                d.device_name, d.hostname, d.os_name, d.os_version, d.serial_number AS device_serial_number
         FROM mod_it_assets a
         INNER JOIN mod_it_companion_devices d ON d.asset_id = a.id AND d.client_id = a.client_id
         WHERE a.id = :asset_id AND a.client_id = :client_id
         LIMIT 1'
    );
    $stmt->execute([':asset_id' => $assetId, ':client_id' => $clientId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!is_array($row)) {
        return ['ok' => false, 'error' => 'No existe un companion asociado a este activo.', 'selected_asset_id' => $assetId];
    }

    $agentName = trim((string) ($row['device_name'] ?? '')) ?: trim((string) ($row['hostname'] ?? ''));
    $systemVersion = trim(implode(' ', array_filter([
        trim((string) ($row['os_name'] ?? '')),
        trim((string) ($row['os_version'] ?? '')),
    ])));
    $assetName = trim((string) ($row['asset_name'] ?? '')) !== ''
        ? trim((string) $row['asset_name'])
        : $agentName;
    $serialNumber = trim((string) ($row['serial_number'] ?? '')) !== ''
        ? trim((string) $row['serial_number'])
        : trim((string) ($row['device_serial_number'] ?? ''));
    $currentSystem = trim((string) ($row['system_version'] ?? ''));
    if ($systemVersion === '') {
        $systemVersion = $currentSystem;
    }

    $update = $pdo->prepare(
        'UPDATE mod_it_assets SET asset_name = :asset_name, serial_number = :serial_number,
                system_version = :system_version, updated_at = CURRENT_TIMESTAMP
         WHERE id = :asset_id AND client_id = :client_id'
    );
    $update->execute([
        ':asset_name' => mb_substr($assetName !== '' ? $assetName : 'Equipo sin nombre', 0, 180, 'UTF-8'),
        ':serial_number' => $serialNumber !== '' ? mb_substr($serialNumber, 0, 180, 'UTF-8') : null,
        ':system_version' => $systemVersion !== '' ? mb_substr($systemVersion, 0, 120, 'UTF-8') : null,
        ':asset_id' => $assetId,
        ':client_id' => $clientId,
    ]);
    return ['ok' => true, 'selected_asset_id' => $assetId, 'message' => 'Ficha técnica sincronizada desde el companion.'];
} catch (Throwable $e) {
    error_log('Error it sync_asset_from_companion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo sincronizar la ficha técnica.', 'selected_asset_id' => $assetId];
}
