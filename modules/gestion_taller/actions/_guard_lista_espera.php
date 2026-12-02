<?php
/**
 * Guard común de las acciones del módulo «Lista de espera de vehículos».
 *
 * Se apoya solo en el core real (db.php, helpers.php, auth.php, GestorModulos) y
 * valida método HTTP, Same-Origin en mutaciones, usuario autenticado, módulo
 * habilitado, acceso del grupo y permiso granular. Devuelve un array cuando lo
 * incluye el router (ROUTER_MODULE_CONTEXT); si se alcanza directo, emite JSON.
 *
 * @param list<string> $permisos Basta con tener UNO de ellos.
 * @param list<string> $metodos  Métodos HTTP admitidos.
 * @return array{ok:bool, error:?string}
 */
function gtlev_action_bootstrap(array $permisos = [], array $metodos = ['POST']): array
{
    $raiz = realpath(__DIR__ . '/../../../');
    if ($raiz === false) {
        return ['ok' => false, 'error' => 'No se pudo resolver la raíz de la instalación.'];
    }

    require_once $raiz . '/db.php';
    require_once $raiz . '/helpers.php';
    require_once $raiz . '/auth.php';
    require_once $raiz . '/src/Modulos/GestorModulos.php';
    require_once __DIR__ . '/../lib/settings.php'; // hora local del taller (gt_tz_init)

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
        return $denegar(405, 'Método no permitido.');
    }

    if (
        in_array($metodoActual, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
        && function_exists('app_verify_same_origin_request')
        && !app_verify_same_origin_request()
    ) {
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

    $gestor = \App\Modulos\GestorModulos::compartido($pdo, $raiz);
    if (!$gestor->isModuleEnabled('gestion_taller')) {
        return $denegar(403, 'El módulo está deshabilitado.');
    }
    if (!$gestor->puedeAccederModulo('gestion_taller', $grupoId)) {
        return $denegar(403, 'Tu grupo no tiene acceso a este módulo.');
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
            if ($gestor->tienePermiso('gestion_taller', $clave, $grupoId)) {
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

/** ¿La petición espera JSON (llamada por fetch desde nuestro JS)? */
function gtlev_es_ajax(): bool
{
    $xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    if ($xrw === 'xmlhttprequest' || $xrw === 'fetch') {
        return true;
    }
    if ((string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '') === '1') {
        return true;
    }
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));

    return str_contains($accept, 'application/json');
}

/**
 * Responde una acción. Si la petición es ajax, emite JSON y termina; si no,
 * devuelve el array para que el router vuelva a pintar la vista (fallback sin JS).
 *
 * @param array<string,mixed> $payload
 * @return array<string,mixed>
 */
function gtlev_action_respond(array $payload): array
{
    if (gtlev_es_ajax()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    // Fallback para el router: normaliza a la forma {ok, message|error} (+ datos que pinta la ficha).
    $extra = array_intersect_key($payload, ['client_id' => true, 'vehicle_id' => true, 'recepcion' => true]);
    if (($payload['ok'] ?? false) === true) {
        return ['ok' => true, 'message' => (string) ($payload['message'] ?? 'Hecho.')] + $extra;
    }

    return ['ok' => false, 'error' => (string) ($payload['error'] ?? 'No se pudo completar la acción.')] + $extra;
}
