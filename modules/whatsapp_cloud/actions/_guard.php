<?php
// modules/whatsapp/actions/_guard.php — Protección transversal de acciones staff.
// Apoyado SOLO en el core real (db.php/helpers.php/auth.php/GestorModulos.php);
// no depende del harness de preview /workspace/db.php (deprecado para módulos nuevos).

if (!function_exists('wa_action_emit_json')) {
    function wa_action_emit_json(int $statusCode, array $payload): void
    {
        http_response_code($statusCode);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('wa_action_bootstrap')) {
    /**
     * @param array<int,string> $allowed_permissions Permisos válidos (basta con tener uno).
     * @param array<int,string> $allowed_methods Métodos HTTP permitidos.
     * @return array{ok:bool,error:?string}
     */
    function wa_action_bootstrap(array $allowed_permissions = [], array $allowed_methods = ['POST']): array
    {
        $basePath = realpath(__DIR__ . '/../../../');
        if (!$basePath) {
            return ['ok' => false, 'error' => 'Path_Resolution_Error'];
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $methods = array_values(array_unique(array_filter(array_map(
            static fn($m) => strtoupper(trim((string) $m)),
            $allowed_methods
        ))));
        if ($methods === []) { $methods = ['POST']; }

        // Modo degradado: si el core real no está presente (harness de preview), solo valida método.
        if (!is_file($basePath . '/db.php') || !is_file($basePath . '/auth.php')) {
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
                wa_action_emit_json($statusCode, ['ok' => false, 'error' => $message]);
            }
            return ['ok' => false, 'error' => $message];
        };

        if (!in_array($method, $methods, true)) {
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
        if (!$gestor->isModuleEnabled('whatsapp')) {
            return $deny(403, 'El módulo está deshabilitado.');
        }
        if (!$gestor->puedeAccederModulo('whatsapp', $currentGroupId)) {
            return $deny(403, 'Tu grupo no tiene acceso a este módulo.');
        }

        $perms = array_values(array_unique(array_filter(array_map(
            static fn($p) => strtolower(trim((string) $p)),
            $allowed_permissions
        ))));
        if ($perms !== []) {
            $has = false;
            foreach ($perms as $p) {
                if ($gestor->tienePermiso('whatsapp', $p, $currentGroupId)) { $has = true; break; }
            }
            if (!$has) {
                return $deny(403, 'Permisos insuficientes.');
            }
        }

        return ['ok' => true, 'error' => null];
    }
}
