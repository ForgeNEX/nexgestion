<?php
/**
 * Guarda las rutas configurables del kanban inmobiliario.
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_followup.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$routesJson = trim((string) ($_POST['routes_json'] ?? ''));
$decoded = $routesJson !== '' ? json_decode($routesJson, true) : null;
$routes = re_normalize_followup_routes(is_array($decoded) ? $decoded : []);

if ($routes === []) {
    return ['ok' => false, 'error' => 'Debes indicar al menos una ruta válida.'];
}

try {
    $currentRoutes = re_get_followup_routes($pdo);
    $currentIds = array_column($currentRoutes, 'id');
    $newIds = array_column($routes, 'id');
    foreach (array_diff($currentIds, $newIds) as $removedStatus) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM mod_re_properties WHERE status = :status');
        $check->execute([':status' => $removedStatus]);
        if ((int) $check->fetchColumn() > 0) {
            return ['ok' => false, 'error' => 'No puedes quitar un estado con inmuebles asignados. Muévelos primero en el kanban.'];
        }
    }

    $value = json_encode($routes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($value === false) {
        return ['ok' => false, 'error' => 'No se pudo codificar la configuración.'];
    }

    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmt = $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (:key, :value) ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`");
    } else {
        $stmt = $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (:key, :value) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
    }
    $stmt->execute([
        ':key' => 'real_estate_followup_routes_v1',
        ':value' => $value,
    ]);

    return ['ok' => true, 'message' => 'Rutas inmobiliarias guardadas.'];
} catch (Throwable $e) {
    error_log('Error save_followup_routes real_estate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar las rutas inmobiliarias.'];
}
