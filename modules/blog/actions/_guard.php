<?php
/**
 * BLOG · _guard.php — protección transversal de acciones staff.
 * Valida método HTTP, Same-Origin en mutaciones, sesión, módulo habilitado,
 * acceso del grupo y permiso granular del manifest.
 */

/**
 * @param string $action_file __FILE__ del script invocador.
 * @param array<int,string> $allowed_permissions Basta con tener uno.
 * @param array<int,string> $allowed_methods Métodos HTTP permitidos.
 * @return array{ok:bool,error:?string}
 */
function bg_action_bootstrap(string $action_file, array $allowed_permissions = [], array $allowed_methods = ['POST']): array
{
    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath || !is_file($basePath . '/db.php')) {
        // Entorno de preview plano: modules/ es el docroot
        $basePath = realpath(__DIR__ . '/../../');
    }
    if (!$basePath) {
        return ['ok' => false, 'error' => 'Path_Resolution_Error'];
    }

    require_once $basePath . '/db.php';
    foreach (['/helpers.php', '/auth.php', '/src/Modulos/GestorModulos.php'] as $dep) {
        if (is_file($basePath . $dep)) require_once $basePath . $dep;
    }
    require_once __DIR__ . '/../includes/helpers.php';

    $deny = static function (int $statusCode, string $message): array {
        http_response_code($statusCode);
        if (!defined('ROUTER_MODULE_CONTEXT')) {
            if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        return ['ok' => false, 'error' => $message];
    };

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $normalized = [];
    foreach ($allowed_methods as $am) {
        $c = strtoupper(trim((string)$am));
        if ($c !== '') $normalized[] = $c;
    }
    if ($normalized === []) $normalized = ['POST'];
    if (!in_array($method, $normalized, true)) {
        return $deny(405, 'Metodo no permitido.');
    }

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
        && function_exists('app_verify_same_origin_request')
        && !app_verify_same_origin_request()) {
        return $deny(403, 'Peticion rechazada (Same-Origin).');
    }

    global $pdo;
    if (!$pdo instanceof \PDO) {
        return $deny(500, 'Conexion de base de datos no disponible.');
    }

    $currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
    if ($currentUser === null && !function_exists('auth_get_current_user')) {
        // Preview sin core de auth: usuario demo de la sesión del harness
        $currentUser = ['id' => (int)($_SESSION['user_id'] ?? 1), 'group_id' => 1, 'name' => 'Preview'];
    }
    if (!is_array($currentUser) || (int)($currentUser['id'] ?? 0) <= 0) {
        return $deny(401, 'No autenticado.');
    }

    $GLOBALS['current_user']     = $currentUser;
    $GLOBALS['current_user_id']  = (int)$currentUser['id'];
    $GLOBALS['current_group_id'] = isset($currentUser['group_id']) ? (int)$currentUser['group_id'] : null;

    // El esquema puede faltar si el módulo nunca se activó: instalarlo o
    // devolver un error legible (nunca dejar que la acción reviente con 500).
    if (!bg_ensure_schema($pdo)) {
        return $deny(500, 'El modulo Blogs no esta instalado: faltan sus tablas en la base de datos.');
    }

    if (class_exists('\App\Modulos\GestorModulos')) {
        $gestor = (method_exists(\App\Modulos\GestorModulos::class, 'compartido')
        ? \App\Modulos\GestorModulos::compartido($pdo, $basePath)
        : new \App\Modulos\GestorModulos($pdo, $basePath));
        if (!$gestor->isModuleEnabled('blog')) {
            return $deny(403, 'El modulo esta deshabilitado.');
        }
        if (!$gestor->puedeAccederModulo('blog', $GLOBALS['current_group_id'])) {
            return $deny(403, 'Tu grupo no tiene acceso a este modulo.');
        }
        $perms = [];
        foreach ($allowed_permissions as $p) {
            $c = strtolower(trim((string)$p));
            if ($c !== '') $perms[] = $c;
        }
        $perms = array_values(array_unique($perms));
        if ($perms !== []) {
            $has = false;
            foreach ($perms as $key) {
                if ($gestor->tienePermiso('blog', $key, $GLOBALS['current_group_id'])) { $has = true; break; }
            }
            if (!$has) return $deny(403, 'Permisos insuficientes.');
        }
    }

    return ['ok' => true, 'error' => null];
}
