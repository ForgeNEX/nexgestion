<?php
declare(strict_types=1);

function coaching_action_bootstrap(array $permissions = [], array $methods = ['POST']): array
{
    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath) {
        return ['ok' => false, 'error' => 'No se pudo resolver el core.'];
    }
    foreach (['/db.php', '/helpers.php', '/auth.php', '/src/Modulos/GestorModulos.php'] as $dependency) {
        $path = $basePath . $dependency;
        if (is_file($path)) {
            require_once $path;
        }
    }
    require_once __DIR__ . '/../includes/helpers.php';

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $allowedMethods = array_map(static fn ($method): string => strtoupper(trim((string) $method)), $methods);
    if (!in_array($method, $allowedMethods, true)) {
        return ['ok' => false, 'error' => 'Método no permitido.'];
    }
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
        && function_exists('app_verify_same_origin_request')
        && !app_verify_same_origin_request()) {
        return ['ok' => false, 'error' => 'Petición rechazada (Same-Origin).'];
    }

    global $pdo;
    if (!$pdo instanceof PDO) {
        return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
    }
    $currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
    if (!is_array($currentUser) || (int) ($currentUser['id'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => 'No autenticado.'];
    }
    $currentUserId = (int) $currentUser['id'];
    $groupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
    $GLOBALS['current_user'] = $currentUser;
    $GLOBALS['current_user_id'] = $currentUserId;
    $GLOBALS['current_group_id'] = $groupId;

    // Las acciones HTMX se publican bajo la vista operativa pero el contexto
    // del expediente llega en POST. El router vuelve a incluir esa vista tras
    // ejecutar la acción, por lo que debemos conservar el id antes de que
    // renderice engagement.php.
    $contextEngagementId = (int) ($_GET['id'] ?? $_POST['engagement_id'] ?? 0);
    if ($contextEngagementId > 0) {
        $_GET['id'] = $contextEngagementId;
    }

    if (class_exists('\App\Modulos\GestorModulos')) {
        $manager = new \App\Modulos\GestorModulos($pdo, $basePath);
        if (!$manager->isModuleEnabled('coaching') || !$manager->puedeAccederModulo('coaching', $groupId)) {
            return ['ok' => false, 'error' => 'El módulo está deshabilitado o no tienes acceso.'];
        }
        foreach ($permissions as $permission) {
            if (!$manager->tienePermiso('coaching', strtolower((string) $permission), $groupId)) {
                return ['ok' => false, 'error' => 'Permisos insuficientes.'];
            }
        }
    }
    return ['ok' => true, 'error' => null];
}
