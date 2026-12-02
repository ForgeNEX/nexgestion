<?php
/**
 * Guard común de las acciones staff del módulo tecnicos.
 *
 * Uso canónico en cada acción:
 *   require_once __DIR__ . '/_guard.php';
 *   $g = tec_action_bootstrap(['tec_ordenes.gestionar'], ['POST']);
 *   if (!$g['ok']) { return $g; }
 *   // … $pdo disponible, includes/lib.php cargado …
 *   return ['ok' => true, 'message' => '…'];
 *
 * Valida método, Same-Origin en mutaciones, sesión, módulo habilitado, acceso del
 * grupo y permiso (basta con UNO de la lista). Fuera del core (harness sin db.php en
 * la raíz) degrada a modo preview: solo comprueba método.
 *
 * @param array<int,string> $permisos
 * @param array<int,string> $metodos
 * @return array{ok:bool,error:?string}
 */

if (!function_exists('tec_action_bootstrap')) {
    function tec_action_bootstrap(array $permisos = [], array $metodos = ['POST']): array
    {
        require_once dirname(__DIR__) . '/includes/tec_lib.php';

        $metodoActual = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $permitidos = array_values(array_filter(array_map(static fn($m) => strtoupper(trim((string) $m)), $metodos)));
        if ($permitidos === []) {
            $permitidos = ['POST'];
        }

        $denegar = static function (int $codigo, string $mensaje): array {
            http_response_code($codigo);
            if (!defined('ROUTER_MODULE_CONTEXT')) {
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            return ['ok' => false, 'error' => $mensaje];
        };

        if (!in_array($metodoActual, $permitidos, true)) {
            return $denegar(405, 'Método no permitido.');
        }

        $raiz = realpath(__DIR__ . '/../../../');
        if ($raiz === false || !is_file($raiz . '/db.php') || !is_file($raiz . '/auth.php')) {
            // Modo preview (harness sin core): sin sesión real que comprobar.
            return ['ok' => true, 'error' => null];
        }

        require_once $raiz . '/db.php';
        require_once $raiz . '/helpers.php';
        require_once $raiz . '/auth.php';
        require_once $raiz . '/src/Modulos/GestorModulos.php';

        if (in_array($metodoActual, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && function_exists('app_verify_same_origin_request')
            && !app_verify_same_origin_request()) {
            return $denegar(403, 'Petición rechazada (Same-Origin).');
        }

        global $pdo;
        if (!$pdo instanceof PDO) {
            return $denegar(500, 'Conexión de base de datos no disponible.');
        }

        $usuario = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
        if (!is_array($usuario) || (int) ($usuario['id'] ?? 0) <= 0) {
            return $denegar(401, 'No autenticado.');
        }
        $grupoId = isset($usuario['group_id']) ? (int) $usuario['group_id'] : null;
        $GLOBALS['current_user'] = $usuario;
        $GLOBALS['current_user_id'] = (int) $usuario['id'];
        $GLOBALS['current_group_id'] = $grupoId;

        $slug = TEC_SLUG;
        $manifest = json_decode((string) @file_get_contents(dirname(__DIR__) . '/manifest.json'), true);
        if (is_array($manifest) && trim((string) ($manifest['slug'] ?? '')) !== '') {
            $slug = trim((string) $manifest['slug']);
        }

        $gestor = method_exists('\\App\\Modulos\\GestorModulos', 'compartido')
            ? \App\Modulos\GestorModulos::compartido($pdo, $raiz)
            : new \App\Modulos\GestorModulos($pdo, $raiz);
        $GLOBALS['gestor_modulos'] = $GLOBALS['gestor_modulos'] ?? $gestor;
        if (!$gestor->isModuleEnabled($slug)) {
            return $denegar(403, 'El módulo está deshabilitado.');
        }
        if (!$gestor->puedeAccederModulo($slug, $grupoId)) {
            return $denegar(403, 'Tu grupo no tiene acceso a este módulo.');
        }
        $claves = array_values(array_unique(array_filter(array_map(static fn($p) => strtolower(trim((string) $p)), $permisos))));
        if ($claves !== []) {
            foreach ($claves as $clave) {
                if ($gestor->tienePermiso($slug, $clave, $grupoId)) {
                    return ['ok' => true, 'error' => null];
                }
            }
            return $denegar(403, 'Permisos insuficientes.');
        }
        return ['ok' => true, 'error' => null];
    }
}
