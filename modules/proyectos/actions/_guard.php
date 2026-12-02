<?php
/**
 * PROYECTOS · actions/_guard.php — Protección transversal para endpoints de acción.
 *
 * Patrón email_studio (guard común del 9-jul) con degradación a modo preview:
 * si db.php/auth.php del core no existen en basePath (preview standalone en
 * /workspace con router.php+db.php propios) solo se valida el método HTTP y se
 * deja pasar — el router del preview ya provee $pdo y sesión. En producción
 * esos ficheros SÍ existen y se aplica la cadena completa: método HTTP,
 * Same-Origin en mutaciones, usuario autenticado, módulo habilitado y permisos.
 *
 * El slug se lee del manifest.json del módulo (no de la carpeta): así el guard
 * sobrevive a un rename del directorio de instalación.
 */

/**
 * @param string $action_file __FILE__ del script invocador.
 * @param array<int, string> $allowed_permissions Permisos del manifest (con que el usuario tenga uno, pasa).
 * @param array<int, string> $allowed_methods Métodos HTTP permitidos.
 * @return array{ok:bool,error:?string}
 */
function proyectos_action_bootstrap(string $action_file, array $allowed_permissions = [], array $allowed_methods = ['POST']): array
{
    // Slug desde manifest.json (fallback defensivo si el JSON no fuera legible).
    static $slug = null;
    if ($slug === null) {
        $slug = 'proyectos';
        $manifestPath = __DIR__ . '/../manifest.json';
        if (is_file($manifestPath)) {
            $manifest = json_decode((string)file_get_contents($manifestPath), true);
            if (is_array($manifest) && !empty($manifest['slug'])) {
                $slug = (string)$manifest['slug'];
            }
        }
    }

    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath) {
        return ['ok' => false, 'error' => 'Path_Resolution_Error'];
    }

    // Entorno de preview standalone (router.php + db.php propios en /workspace):
    // el core real no está en basePath. El router del preview ya provee $pdo y
    // sesión; se omiten los checks del core. En producción db.php SÍ existe en
    // <root>/ y este bloque no se ejecuta jamás.
    if (!is_file($basePath . '/db.php') || !is_file($basePath . '/auth.php')) {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $methods = array_filter(array_map(static fn($m) => strtoupper(trim((string)$m)), $allowed_methods));
        if ($methods === []) { $methods = ['POST']; }
        if (!in_array($method, $methods, true)) {
            http_response_code(405);
            return ['ok' => false, 'error' => 'Método no permitido.'];
        }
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
            echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        return ['ok' => false, 'error' => $message];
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
        return $deny(405, 'Método no permitido.');
    }

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && function_exists('app_verify_same_origin_request') && !app_verify_same_origin_request()) {
        return $deny(403, 'Petición rechazada (Same-Origin).');
    }

    global $pdo;
    if (!$pdo instanceof \PDO) {
        return $deny(500, 'Conexión de base de datos no disponible.');
    }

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
    if (!$gestorModulos->isModuleEnabled($slug)) {
        return $deny(403, 'El módulo está deshabilitado.');
    }
    if (!$gestorModulos->puedeAccederModulo($slug, $currentGroupId)) {
        return $deny(403, 'Tu grupo no tiene acceso a este módulo.');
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
            if ($gestorModulos->tienePermiso($slug, $permissionKey, $currentGroupId)) {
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
