<?php
/**
 * CAPTACIÓN DE VEHÍCULOS — capa de permisos MÍNIMA.
 *
 * Los roles, grupos y permisos los gestiona el core NEXGESTION (Configuración →
 * Módulos → permisos por grupo, según manifest.json). Este módulo NO implementa
 * un sistema propio: estas funciones solo dan forma a las llamadas para que en
 * producción el core pueda resolverlas, y en el preview standalone (/workspace)
 * devuelven acceso total con el usuario de sesión.
 */

if (!function_exists('cv_current_user')) {
    /**
     * Usuario autenticado según el core (auth_get_current_user($pdo) — el core
     * REQUIERE $pdo; llamarla sin argumentos es ArgumentCountError → 500).
     * En preview el stub lo ignora sin problema. Nunca lanza.
     *
     * **Se resuelve UNA sola vez por petición** (caché estática, incluido el
     * caso «no hay usuario»). Motivo real, visto en producción: la vista pinta
     * el ⚙️ de cada bloque con cv_es_admin(), que llama aquí; con diez bloques
     * eran diez llamadas, y el `session_start()` que hace `auth.php` del core
     * imprimía su aviso «headers already sent» una vez por bloque, intercalado
     * entre los campos del formulario.
     *
     * Además, si la sesión aún no está abierta y todavía no se ha enviado nada,
     * se abre aquí (evita el aviso de raíz), y si ya se envió salida se silencia
     * ese aviso concreto del core mientras dura la llamada: es un problema del
     * core (su `session_start()` no está al principio del arranque) que un
     * módulo no puede arreglar, pero sí evitar que ensucie su pantalla.
     */
    function cv_current_user(): ?array {
        static $cache = false;                 // false = sin resolver todavía
        if ($cache !== false) return $cache;
        $cache = null;

        // El dispatcher staff_mobile entrega la identidad ya validada por
        // StaffSession. Las vistas web siguen resolviendo el usuario mediante
        // auth_get_current_user(); el contexto API no dispone de esa sesión.
        if (isset($GLOBALS['current_user']) && is_array($GLOBALS['current_user'])) {
            $cache = $GLOBALS['current_user'];
            return $cache;
        }

        if (!function_exists('auth_get_current_user')) return $cache;

        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        $silenciar = headers_sent() && session_status() !== PHP_SESSION_ACTIVE;
        if ($silenciar) {
            set_error_handler(static function ($no, $msg) {
                // Solo el aviso de sesión del core; cualquier otro sigue su curso.
                return stripos($msg, 'session_start') !== false
                    || stripos($msg, 'headers have already been sent') !== false;
            }, E_WARNING | E_NOTICE);
        }
        try {
            $u = auth_get_current_user($GLOBALS['pdo'] ?? null);
            if (is_array($u)) $cache = $u;
        } catch (Throwable $e) {
        } finally {
            if ($silenciar) restore_error_handler();
        }
        return $cache;
    }
}

if (!function_exists('cv_current_user_id')) {
    function cv_current_user_id(): int {
        $u = cv_current_user();
        if ($u !== null) return (int)($u['id'] ?? 0) ?: 1;
        return (int)($_SESSION['user_id'] ?? 1);
    }
}

if (!function_exists('cv_current_user_name')) {
    function cv_current_user_name(): string {
        $u = cv_current_user();
        if (!empty($u['name'])) return (string)$u['name'];
        try {
            $st = $GLOBALS['pdo']->prepare('SELECT name FROM users WHERE id = ?');
            $st->execute([cv_current_user_id()]);
            $n = $st->fetchColumn();
            if ($n) return (string)$n;
        } catch (Throwable $e) {}
        return 'Usuario';
    }
}

if (!function_exists('cv_puede_vista')) {
    /**
     * ¿Puede el usuario actual ABRIR esta vista del módulo? Misma pregunta que
     * hace `cv_require()`, pero devolviendo un booleano en vez de cortar: sirve
     * para decidir si se pinta el acceso (p. ej. las pestañas «Administración»
     * y «Comercial» del panel de métricas, que son dos vistas con permiso
     * propio: `metrica_admin` y `metrica_comercial`).
     *
     * En preview standalone —sin el gestor de módulos del core— devuelve true,
     * igual que `cv_require()`. Si el gestor existe pero falla, tampoco se
     * bloquea: un error del guard auxiliar no debe esconder una pantalla que el
     * core sí autoriza. El resultado se cachea por vista+permiso.
     */
    function cv_puede_vista(string $viewId, $permission = 'ver'): bool {
        static $cache = [];
        $clave = $viewId . '|' . implode(',', (array)$permission);
        if (isset($cache[$clave])) return $cache[$clave];

        if (!class_exists('\\App\\Modulos\\GestorModulos') || !function_exists('auth_get_current_user')) {
            return $cache[$clave] = true;                 // preview standalone
        }
        try {
            $user    = cv_current_user();
            $groupId = isset($user['group_id']) ? (int)$user['group_id'] : null;
            $gestor  = new \App\Modulos\GestorModulos($GLOBALS['pdo'] ?? null, realpath(__DIR__ . '/../../../') ?: null);
            foreach ((array)$permission as $perm) {
                if ($gestor->tienePermiso('captacion_vehiculos', $viewId . '.' . $perm, $groupId)) {
                    return $cache[$clave] = true;
                }
            }
            return $cache[$clave] = false;
        } catch (Throwable $e) {
            return $cache[$clave] = true;
        }
    }
}

if (!function_exists('cv_require')) {
    /**
     * Guarda de vista. En producción el router del core ya validó la vista y el
     * permiso del grupo antes de incluirla; esta llamada es un cinturón extra
     * que delega en \App\Modulos\GestorModulos (mismo contrato que _guard.php:
     * tienePermiso(slug, permiso, group_id)). Nunca lanza: un fallo del guard
     * auxiliar no debe tumbar una vista que el core ya autorizó.
     */
    function cv_require($permission): void {
        if (!class_exists('\\App\\Modulos\\GestorModulos') || !function_exists('auth_get_current_user')) {
            return; // Preview standalone: acceso total.
        }
        try {
            $pdo  = $GLOBALS['pdo'] ?? null;
            $user = cv_current_user();
            $groupId = isset($user['group_id']) ? (int)$user['group_id'] : null;
            $view = trim((string)($_GET['view'] ?? ''));
            if ($view === '') return;
            $gestor = new \App\Modulos\GestorModulos($pdo, realpath(__DIR__ . '/../../../') ?: null);
            // Cualquiera de los permisos dados basta (p.ej. capt_config: quien
            // solo tiene "gestionar" concedido debe poder abrir su propia vista,
            // aunque no tenga "ver" marcado explícitamente).
            foreach ((array)$permission as $perm) {
                if ($gestor->tienePermiso('captacion_vehiculos', $view . '.' . $perm, $groupId)) {
                    return;
                }
            }
            http_response_code(403);
            echo '<div class="p-6 text-sm text-red-600">Sin permiso para esta vista.</div>';
            exit;
        } catch (Throwable $e) {}
    }
}
