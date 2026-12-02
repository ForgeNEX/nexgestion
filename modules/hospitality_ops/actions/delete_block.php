<?php
require_once __DIR__ . '/_guard.php';
$guard = hospitality_ops_action_bootstrap(__FILE__, ['hospitality_ops_bloqueos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
hos_bootstrap($pdo);

$id = (int) ($_POST['id'] ?? 0);
$propertyId = hos_primary_property_id($pdo);
if ($id <= 0 || $propertyId <= 0) {
    return ['ok' => false, 'error' => 'El bloqueo indicado no es válido.'];
}

$block = hos_fetch_block($pdo, $id);
if (!$block || (int) ($block['property_id'] ?? 0) !== $propertyId) {
    return ['ok' => false, 'error' => 'El bloqueo indicado no existe en el alojamiento activo.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM res_maintenance_blocks WHERE id = ? AND property_id = ?');
    $stmt->execute([$id, $propertyId]);
    if ($stmt->rowCount() !== 1) {
        return ['ok' => false, 'error' => 'No se pudo eliminar el bloqueo.'];
    }
    return ['ok' => true, 'message' => 'Bloqueo eliminado. La habitación vuelve a estar disponible en ese intervalo.'];
} catch (Throwable $e) {
    error_log('[hospitality_ops] No se pudo eliminar el bloqueo: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el bloqueo.'];
}
