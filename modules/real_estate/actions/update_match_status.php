<?php
/** Actualiza el estado comercial de una coincidencia inmueble-demanda. */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_demand.gestionar', 're_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$matchId = (int) ($_POST['match_id'] ?? 0);
$propertyId = (int) ($_POST['property_id'] ?? 0);
$status = trim((string) ($_POST['status'] ?? 'new'));
if ($matchId <= 0 || !isset(re_get_match_status_options()[$status])) {
    return ['ok' => false, 'error' => 'Coincidencia o estado no válidos.'];
}

try {
    $stmt = $pdo->prepare('UPDATE mod_re_property_matches SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $stmt->execute([':status' => $status, ':id' => $matchId]);
    if ($propertyId > 0) {
        $_GET['id'] = $propertyId;
    }
    return ['ok' => true, 'id' => $propertyId, 'message' => 'Estado de la oportunidad actualizado.'];
} catch (Throwable $e) {
    error_log('Error updating real_estate match status: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la oportunidad.'];
}
