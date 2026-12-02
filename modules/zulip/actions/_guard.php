<?php
/** Guard transversal de las actions staff de Zulip Notifications. */

function zulip_action_bootstrap(array $allowedPermissions = [], array $allowedMethods = ['POST']): array
{
    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath) {
        return zulip_action_deny(500, 'No se pudo resolver el path del CRM.');
    }

    require_once $basePath . '/db.php';
    require_once $basePath . '/helpers.php';
    require_once $basePath . '/auth.php';
    require_once $basePath . '/src/Modulos/GestorModulos.php';
    require_once __DIR__ . '/../lib.php';

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $methods = array_values(array_unique(array_filter(array_map(static fn($value): string => strtoupper(trim((string) $value)), $allowedMethods))));
    if ($methods === []) {
        $methods = ['POST'];
    }
    if (!in_array($method, $methods, true)) {
        return zulip_action_deny(405, 'Método no permitido.');
    }
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && function_exists('app_verify_same_origin_request') && !app_verify_same_origin_request()) {
        return zulip_action_deny(403, 'Petición rechazada (Same-Origin).');
    }

    global $pdo;
    if (!$pdo instanceof PDO) {
        return zulip_action_deny(500, 'Conexión de base de datos no disponible.');
    }
    $currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
    if (!is_array($currentUser) || (int) ($currentUser['id'] ?? 0) <= 0) {
        return zulip_action_deny(401, 'No autenticado.');
    }

    $currentUserId = (int) ($currentUser['id'] ?? 0);
    $currentGroupId = (int) ($currentUser['group_id'] ?? 0);
    $GLOBALS['current_user'] = $currentUser;
    $GLOBALS['current_user_id'] = $currentUserId;
    $GLOBALS['current_group_id'] = $currentGroupId;

    $manager = new \App\Modulos\GestorModulos($pdo, $basePath);
    if (!$manager->isModuleEnabled(ZULIP_MODULE_SLUG)) {
        return zulip_action_deny(403, 'El módulo está deshabilitado.');
    }
    if (!$manager->puedeAccederModulo(ZULIP_MODULE_SLUG, $currentGroupId)) {
        return zulip_action_deny(403, 'Tu grupo no tiene acceso a este módulo.');
    }

    foreach (array_unique(array_map(static fn($value): string => strtolower(trim((string) $value)), $allowedPermissions)) as $permission) {
        if ($permission !== '' && $manager->tienePermiso(ZULIP_MODULE_SLUG, $permission, $currentGroupId)) {
            return ['ok' => true, 'error' => null];
        }
    }
    if ($allowedPermissions !== []) {
        return zulip_action_deny(403, 'Permisos insuficientes.');
    }

    return ['ok' => true, 'error' => null];
}

function zulip_action_deny(int $statusCode, string $message): array
{
    http_response_code($statusCode);
    if (!defined('ROUTER_MODULE_CONTEXT')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    return ['ok' => false, 'error' => $message];
}
