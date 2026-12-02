<?php
// modules/gestor_rrss/actions/_guard.php — Protección transversal de acciones staff.
// Patrón: guard común del core con DEGRADACIÓN a modo preview cuando el core real
// no existe en basePath (router.php standalone de /workspace).

if (!function_exists('gr_action_emit_json')) {
    function gr_action_emit_json(int $statusCode, array $payload): void
    {
        http_response_code($statusCode);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('gr_action_bootstrap')) {
    /**
     * @param array{view?:string,permission?:string|array,methods?:array} $opts
     * @return array{ok:bool,error:?string}
     */
    function gr_action_bootstrap(array $opts = []): array
    {
        $methods = $opts['methods'] ?? ['POST'];
        $permissions = (array) ($opts['permission'] ?? []);

        $basePath = realpath(__DIR__ . '/../../../');
        if (!$basePath) {
            return ['ok' => false, 'error' => 'Path_Resolution_Error'];
        }

        $manifest = json_decode((string) @file_get_contents(dirname(__DIR__) . '/manifest.json'), true) ?: [];
        $slug = (string) ($manifest['slug'] ?? 'gestor_rrss');

        // Preview standalone: el core no está en basePath → solo validar método.
        if (!is_file($basePath . '/db.php') || !is_file($basePath . '/auth.php')) {
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $norm = array_filter(array_map(static fn($m) => strtoupper(trim((string) $m)), $methods));
            if ($norm === []) { $norm = ['POST']; }
            if (!in_array($method, $norm, true)) {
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
                gr_action_emit_json($statusCode, ['ok' => false, 'error' => $message]);
            }
            return ['ok' => false, 'error' => $message];
        };

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $norm = array_filter(array_map(static fn($m) => strtoupper(trim((string) $m)), $methods));
        if ($norm === []) { $norm = ['POST']; }
        if (!in_array($method, $norm, true)) {
            return $deny(405, 'Método no permitido.');
        }
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && function_exists('app_verify_same_origin_request')
            && !app_verify_same_origin_request()) {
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
        $GLOBALS['current_user'] = $currentUser;
        $GLOBALS['current_user_id'] = (int) $currentUser['id'];
        $currentGroupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
        $GLOBALS['current_group_id'] = $currentGroupId;

        $gestor = (method_exists(\App\Modulos\GestorModulos::class, 'compartido')
        ? \App\Modulos\GestorModulos::compartido($pdo, $basePath)
        : new \App\Modulos\GestorModulos($pdo, $basePath));
        if (!$gestor->isModuleEnabled($slug)) {
            return $deny(403, 'El módulo está deshabilitado.');
        }
        if (!$gestor->puedeAccederModulo($slug, $currentGroupId)) {
            return $deny(403, 'Tu grupo no tiene acceso a este módulo.');
        }

        $perms = [];
        foreach ($permissions as $p) {
            $p = strtolower(trim((string) $p));
            if ($p !== '') { $perms[] = $p; }
        }
        if ($perms !== []) {
            $has = false;
            foreach ($perms as $p) {
                // GestorModulos compara la clave compuesta completa (vista.permiso).
                if ($gestor->tienePermiso($slug, $p, $currentGroupId)) { $has = true; break; }
            }
            if (!$has) {
                return $deny(403, 'Permisos insuficientes.');
            }
        }

        return ['ok' => true, 'error' => null];
    }
}
