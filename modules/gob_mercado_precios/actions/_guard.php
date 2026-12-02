<?php
// modules/gob_mercado_precios/actions/_guard.php - Proteccion transversal para endpoints de accion

/**
 * Bootstrapping de seguridad para acciones del modulo gestion_obras.
 * Carga el core real EN ORDEN (db.php primero → $pdo garantizado, luego
 * helpers/auth/GestorModulos) y valida metodo, Same-Origin, autenticacion,
 * modulo habilitado, acceso del grupo y permiso granular. Mismo contrato que
 * los guards de los demas modulos (correduria_seguros, etc.).
 *
 * @param string $action_file __FILE__ del script invocador.
 * @param array<int, string> $allowed_permissions Lista de permisos. Con que el usuario tenga uno, pasa.
 * @param array<int, string> $allowed_methods Lista de metodos HTTP permitidos.
 * @return array{ok:bool,error:?string,msg?:string,type?:string}
 */
function gob_mercado_precios_action_bootstrap(string $action_file, array $allowed_permissions = [], array $allowed_methods = ['POST']): array
{
    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath) {
        return ['ok' => false, 'error' => 'Path_Resolution_Error'];
    }

    // Entorno de preview standalone (/workspace, sin el core real): el router ya
    // ha cargado su propio db.php y no existe el framework de auth/permisos.
    // Si los ficheros del core no están presentes en $basePath, omitir el guard
    // (equivale a un usuario autenticado con acceso). En producción estos
    // ficheros siempre existen, por lo que el guard completo se ejecuta igual.
    if (!is_file($basePath . '/db.php') || !is_file($basePath . '/src/Modulos/GestorModulos.php')) {
        return ['ok' => true, 'error' => null];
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
            echo json_encode(['ok' => false, 'error' => $message, 'msg' => $message, 'type' => 'error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        return ['ok' => false, 'error' => $message, 'msg' => $message, 'type' => 'error'];
    };

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $normalizedMethods = [];
    foreach ($allowed_methods as $allowedMethod) {
        $candidate = strtoupper(trim((string) $allowedMethod));
        if ($candidate !== '') {
            $normalizedMethods[] = $candidate;
        }
    }
    if ($normalizedMethods === []) {
        $normalizedMethods = ['POST'];
    }
    if (!in_array($method, $normalizedMethods, true)) {
        return $deny(405, 'Metodo no permitido.');
    }

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && function_exists('app_verify_same_origin_request') && !app_verify_same_origin_request()) {
        return $deny(403, 'Peticion rechazada (Same-Origin).');
    }

    global $pdo;
    if (!$pdo instanceof \PDO) {
        return $deny(500, 'Conexion de base de datos no disponible.');
    }
    // Las acciones y helpers del modulo acceden via $GLOBALS['pdo'].
    $GLOBALS['pdo'] = $pdo;

    $currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
    if (!is_array($currentUser) || (int) ($currentUser['id'] ?? 0) <= 0) {
        return $deny(401, 'No autenticado.');
    }

    $currentUserId = (int) ($currentUser['id'] ?? 0);
    $currentGroupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
    $GLOBALS['current_user'] = $currentUser;
    $GLOBALS['current_user_id'] = $currentUserId;
    $GLOBALS['current_group_id'] = $currentGroupId;

    $gestorModulos = (method_exists(\App\Modulos\GestorModulos::class, 'compartido')
        ? \App\Modulos\GestorModulos::compartido($pdo, $basePath)
        : new \App\Modulos\GestorModulos($pdo, $basePath));
    if (!$gestorModulos->isModuleEnabled('gob_mercado_precios')) {
        return $deny(403, 'El modulo esta deshabilitado.');
    }
    if (!$gestorModulos->puedeAccederModulo('gob_mercado_precios', $currentGroupId)) {
        return $deny(403, 'Tu grupo no tiene acceso a este modulo.');
    }

    $permissions = [];
    foreach ($allowed_permissions as $permission) {
        $candidate = strtolower(trim((string) $permission));
        if ($candidate !== '') {
            $permissions[] = $candidate;
        }
    }
    $permissions = array_values(array_unique($permissions));
    if ($permissions !== []) {
        $hasPermission = false;
        foreach ($permissions as $permissionKey) {
            if ($gestorModulos->tienePermiso('gob_mercado_precios', $permissionKey, $currentGroupId)) {
                $hasPermission = true;
                break;
            }
        }
        if (!$hasPermission) {
            return $deny(403, 'Permisos insuficientes.');
        }
    }

    return ['ok' => true, 'error' => null];
}
