<?php
/**
 * Guard comun de las acciones del modulo.
 *
 * ---------------------------------------------------------------------------
 * POR QUE UN GUARD Y NO LA COMPROBACION DEL ROUTER
 * ---------------------------------------------------------------------------
 * El router YA comprueba metodo, modulo habilitado, acceso del grupo y permiso
 * antes de incluir la accion. Pero una accion es un fichero PHP dentro de
 * `modules/`, y el dia que alguien la alcance por otra via -una prueba, un cron
 * mal escrito, una configuracion de servidor distinta- no hay router. El guard
 * es lo que hace que la accion sea segura POR SI MISMA.
 *
 * ---------------------------------------------------------------------------
 * LAS DOS FORMAS DE RESPONDER, Y POR QUE NO SON LA MISMA
 * ---------------------------------------------------------------------------
 * Cuando la incluye el router (`ROUTER_MODULE_CONTEXT` definida) la accion
 * DEVUELVE un array y el router reincluye la vista con el resultado en
 * `$module_action_result`. Alcanzada directamente, escribe JSON y termina. Un
 * guard que solo supiera hacer una de las dos cosas romperia la otra via.
 *
 * ---------------------------------------------------------------------------
 * `compartido()` Y NO `new GestorModulos(...)`
 * ---------------------------------------------------------------------------
 * `new GestorModulos(...)` reconcilia el registro completo -escanea los
 * manifiestos y reescribe estado- una vez POR INSTANCIA. Un lector que solo
 * consulta permisos debe pedir la instancia compartida de la peticion, que es
 * la del router. Los caminos que instalan o desinstalan si necesitan instancia
 * propia; una accion de dominio, nunca.
 *
 * @param array<int, string> $permisos   Basta con tener UNO.
 * @param array<int, string> $metodos
 * @return array{ok: bool, error: ?string}
 */
function plt_action_bootstrap(array $permisos = [], array $metodos = ['POST']): array
{
    $raiz = realpath(__DIR__ . '/../../../');
    if ($raiz === false) {
        return ['ok' => false, 'error' => 'No se pudo resolver la raiz de la instalacion.'];
    }

    require_once $raiz . '/db.php';
    require_once $raiz . '/helpers.php';
    require_once $raiz . '/auth.php';
    require_once $raiz . '/src/Modulos/GestorModulos.php';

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

    $metodoActual = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $permitidos = [];
    foreach ($metodos as $metodo) {
        $candidato = strtoupper(trim((string) $metodo));
        if ($candidato !== '') {
            $permitidos[] = $candidato;
        }
    }
    if ($permitidos === []) {
        $permitidos = ['POST'];
    }
    if (!in_array($metodoActual, $permitidos, true)) {
        return $denegar(405, 'Metodo no permitido.');
    }

    // Same-origin solo en mutaciones: una lectura por GET no cambia estado.
    if (
        in_array($metodoActual, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
        && function_exists('app_verify_same_origin_request')
        && !app_verify_same_origin_request()
    ) {
        return $denegar(403, 'Peticion rechazada (Same-Origin).');
    }

    global $pdo;
    if (!$pdo instanceof PDO) {
        return $denegar(500, 'Conexion de base de datos no disponible.');
    }

    $usuario = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
    if (!is_array($usuario) || (int) ($usuario['id'] ?? 0) <= 0) {
        return $denegar(401, 'No autenticado.');
    }

    $grupoId = isset($usuario['group_id']) ? (int) $usuario['group_id'] : null;
    $GLOBALS['current_user'] = $usuario;
    $GLOBALS['current_user_id'] = (int) $usuario['id'];
    $GLOBALS['current_group_id'] = $grupoId;

    $gestor = \App\Modulos\GestorModulos::compartido($pdo, $raiz);
    if (!$gestor->isModuleEnabled('control_mantenimientos')) {
        return $denegar(403, 'El modulo esta deshabilitado.');
    }
    if (!$gestor->puedeAccederModulo('control_mantenimientos', $grupoId)) {
        return $denegar(403, 'Tu grupo no tiene acceso a este modulo.');
    }

    $claves = [];
    foreach ($permisos as $permiso) {
        $candidato = strtolower(trim((string) $permiso));
        if ($candidato !== '') {
            $claves[] = $candidato;
        }
    }
    if ($claves !== []) {
        $autorizado = false;
        foreach (array_unique($claves) as $clave) {
            if ($gestor->tienePermiso('control_mantenimientos', $clave, $grupoId)) {
                $autorizado = true;
                break;
            }
        }
        if (!$autorizado) {
            return $denegar(403, 'Permisos insuficientes.');
        }
    }

    return ['ok' => true, 'error' => null];
}
