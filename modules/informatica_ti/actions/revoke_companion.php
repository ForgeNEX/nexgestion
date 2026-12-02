<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = informatica_ti_action_bootstrap(__FILE__, ['it_companion.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
if ($clientId <= 0 || $assetId <= 0) {
    return ['ok' => false, 'error' => 'Cliente y activo son obligatorios.', 'selected_asset_id' => $assetId];
}

try {
    $find = $pdo->prepare(
        'SELECT d.id FROM mod_it_companion_devices d
         INNER JOIN mod_it_assets a ON a.id = d.asset_id AND a.client_id = d.client_id
         WHERE d.asset_id = :asset_id AND d.client_id = :client_id AND d.status = :active LIMIT 1'
    );
    $find->execute([
        ':asset_id' => $assetId,
        ':client_id' => $clientId,
        ':active' => 'active',
    ]);
    $deviceId = (int) ($find->fetchColumn() ?: 0);
    if ($deviceId <= 0) {
        return ['ok' => false, 'error' => 'No hay un companion activo que revocar.', 'selected_asset_id' => $assetId];
    }
    $stmt = $pdo->prepare(
        'UPDATE mod_it_companion_devices
         SET status = :revoked, revoked_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id AND status = :active'
    );
    $stmt->execute([':revoked' => 'revoked', ':id' => $deviceId, ':active' => 'active']);
    if ($stmt->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'No hay un companion activo que revocar.', 'selected_asset_id' => $assetId];
    }
    return ['ok' => true, 'selected_asset_id' => $assetId, 'message' => 'Companion revocado.'];
} catch (Throwable $e) {
    error_log('Error it revoke_companion: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo revocar el companion.', 'selected_asset_id' => $assetId];
}
