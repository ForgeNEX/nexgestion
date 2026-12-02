<?php

declare(strict_types=1);

/**
 * Guard común para la superficie staff de crm.signatures.core.
 * Los callbacks de proveedor futuros tendrán otro endpoint y autenticación.
 *
 * @param array<int,string> $allowedPermissions
 * @param array<int,string> $allowedMethods
 * @return array{ok:bool,error:?string}
 */
function firmas_digitales_action_bootstrap(array $allowedPermissions = [], array $allowedMethods = ['POST']): array
{
    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath) {
        return ['ok' => false, 'error' => 'Path_Resolution_Error'];
    }

    require_once $basePath . '/db.php';
    require_once $basePath . '/helpers.php';
    require_once $basePath . '/auth.php';
    require_once $basePath . '/src/Modulos/GestorModulos.php';

    $deny = static function (int $statusCode, string $message): array {
        http_response_code($statusCode);
        if (!defined('ROUTER_MODULE_CONTEXT')) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        return ['ok' => false, 'error' => $message];
    };

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $methods = array_values(array_unique(array_filter(array_map(
        static fn (mixed $value): string => strtoupper(trim((string) $value)),
        $allowedMethods
    ))));
    if ($methods === [] || !in_array($method, $methods, true)) {
        return $deny(405, 'Método no permitido.');
    }
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
        && function_exists('app_verify_same_origin_request')
        && !app_verify_same_origin_request()) {
        return $deny(403, 'Petición rechazada (Same-Origin).');
    }

    global $pdo;
    if (!$pdo instanceof PDO) {
        return $deny(500, 'Conexión de base de datos no disponible.');
    }
    $currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
    if (!is_array($currentUser) || (int) ($currentUser['id'] ?? 0) <= 0) {
        return $deny(401, 'No autenticado.');
    }
    $groupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
    $GLOBALS['current_user'] = $currentUser;
    $GLOBALS['current_user_id'] = (int) $currentUser['id'];
    $GLOBALS['current_group_id'] = $groupId;

    $manager = new \App\Modulos\GestorModulos($pdo, $basePath);
    if (!$manager->isModuleEnabled('firmas_digitales')) {
        return $deny(403, 'El módulo está deshabilitado.');
    }
    if (!$manager->puedeAccederModulo('firmas_digitales', $groupId)) {
        return $deny(403, 'Tu grupo no tiene acceso a este módulo.');
    }
    foreach (array_unique(array_map(static fn (mixed $value): string => strtolower(trim((string) $value)), $allowedPermissions)) as $permission) {
        if ($permission !== '' && $manager->tienePermiso('firmas_digitales', $permission, $groupId)) {
            return ['ok' => true, 'error' => null];
        }
    }
    if ($allowedPermissions === []) {
        return ['ok' => true, 'error' => null];
    }
    return $deny(403, 'Permisos insuficientes.');
}
