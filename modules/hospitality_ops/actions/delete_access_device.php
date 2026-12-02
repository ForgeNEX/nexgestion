<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_accesos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
$propertyId = hos_primary_property_id($pdo);
if ($id <= 0 || $propertyId <= 0) {
    return ['ok' => false, 'error' => 'El dispositivo indicado no es válido.'];
}

$device = hos_fetch_access_device($pdo, $id);
if (!$device || (int) $device['property_id'] !== $propertyId) {
    return ['ok' => false, 'error' => 'El dispositivo indicado no existe en el alojamiento activo.'];
}

try {
    $bundleItems = $pdo->prepare('SELECT COUNT(*) FROM res_access_bundle_items WHERE access_device_id = ?');
    $bundleItems->execute([$id]);
    if ((int) $bundleItems->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'No se puede eliminar una cerradura que conserva paquetes de acceso. Desactívala desde Editar para excluirla de nuevas reservas sin perder la trazabilidad.'];
    }

    $liveCredentials = $pdo->prepare("SELECT COUNT(*) FROM res_access_credentials WHERE access_device_id = ? AND status IN ('pending', 'generated', 'sent', 'active')");
    $liveCredentials->execute([$id]);
    if ((int) $liveCredentials->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'No se puede eliminar una cerradura con credenciales vigentes. Revoca primero los accesos asociados.'];
    }

    hos_log_access_event($pdo, [
        'access_device_id' => $id,
        'log_type' => 'device_deleted',
        'provider_key' => (string) ($device['provider_key'] ?? 'manual'),
        'message' => 'Dispositivo de acceso eliminado de la configuración local.',
        'payload_json' => [
            'device_label' => (string) ($device['device_label'] ?? ''),
            'external_device_id' => (string) ($device['external_device_id'] ?? ''),
            'device_role' => (string) ($device['device_role'] ?? ''),
        ],
    ]);
    $stmt = $pdo->prepare('DELETE FROM res_access_devices WHERE id = ? AND property_id = ?');
    $stmt->execute([$id, $propertyId]);
    if ($stmt->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'No se pudo eliminar el dispositivo de acceso.'];
    }

    return ['ok' => true, 'message' => 'Dispositivo eliminado de la configuración local.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar el dispositivo de acceso.'];
}
