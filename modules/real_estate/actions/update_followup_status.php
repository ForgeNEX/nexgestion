<?php
/**
 * Actualiza el estado de un inmueble desde el kanban de seguimiento.
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_followup.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$propertyId = (int) ($_POST['id'] ?? $_POST['property_id'] ?? 0);
$status = strtolower(trim((string) ($_POST['status'] ?? '')));
$routeIds = array_column(re_get_followup_routes($pdo), 'id');

if ($propertyId <= 0 || $status === '' || !in_array($status, $routeIds, true)) {
    return ['ok' => false, 'error' => 'Estado o inmueble no válidos.'];
}

try {
    $check = $pdo->prepare('SELECT id, status FROM mod_re_properties WHERE id = :id LIMIT 1');
    $check->execute([':id' => $propertyId]);
    $property = $check->fetch(PDO::FETCH_ASSOC);
    if (!is_array($property)) {
        return ['ok' => false, 'error' => 'El inmueble no existe.'];
    }

    $stmt = $pdo->prepare('UPDATE mod_re_properties SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':status' => $status, ':id' => $propertyId]);
    if ((string) ($property['status'] ?? '') !== $status) {
        re_record_activity(
            $pdo,
            $propertyId,
            'status_changed',
            'Estado actualizado',
            'El inmueble ha cambiado de estado en el seguimiento.',
            ['from' => (string) ($property['status'] ?? ''), 'to' => $status],
            isset($current_user_id) ? (int) $current_user_id : 0
        );
    }
    return ['ok' => true, 'message' => 'Estado del inmueble actualizado.'];
} catch (Throwable $e) {
    error_log('Error update_followup_status real_estate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el estado del inmueble.'];
}
