<?php
/**
 * FLOTA · flota — capa de permisos MÍNIMA.
 *
 * Los roles, grupos y permisos los gestiona el core NEXGESTION (Configuración →
 * Módulos → permisos por grupo, según manifest.json). Este módulo NO implementa
 * un sistema propio: estas funciones solo dan forma a las llamadas para que en
 * producción el core pueda resolverlas, y en el preview standalone (/workspace)
 * devuelven acceso total con el usuario de sesión.
 */

if (!function_exists('fl_current_user')) {
    /**
     * Usuario autenticado según el core (auth_get_current_user($pdo) — el core
     * REQUIERE $pdo; llamarla sin argumentos es ArgumentCountError → 500).
     * En preview el stub lo ignora sin problema. Nunca lanza.
     */
    function fl_current_user(): ?array {
        if (function_exists('auth_get_current_user')) {
            try {
                $u = auth_get_current_user($GLOBALS['pdo'] ?? null);
                if (is_array($u)) return $u;
            } catch (Throwable $e) {}
        }
        return null;
    }
}

if (!function_exists('fl_current_user_id')) {
    function fl_current_user_id(): int {
        $u = fl_current_user();
        if ($u !== null) return (int)($u['id'] ?? 0) ?: 1;
        return (int)($_SESSION['user_id'] ?? 1);
    }
}

if (!function_exists('fl_current_user_name')) {
    function fl_current_user_name(): string {
        $u = fl_current_user();
        if (!empty($u['name'])) return (string)$u['name'];
        try {
            $st = $GLOBALS['pdo']->prepare('SELECT name FROM users WHERE id = ?');
            $st->execute([fl_current_user_id()]);
            $n = $st->fetchColumn();
            if ($n) return (string)$n;
        } catch (Throwable $e) {}
        return 'Usuario';
    }
}

if (!function_exists('fl_require')) {
    /**
     * Guarda de vista. En producción el router del core ya validó la vista y el
     * permiso del grupo antes de incluirla; esta llamada es un cinturón extra
     * que delega en \App\Modulos\GestorModulos (mismo contrato que _guard.php:
     * tienePermiso(slug, permiso, group_id)). Nunca lanza: un fallo del guard
     * auxiliar no debe tumbar una vista que el core ya autorizó.
     */
    function fl_require($permission): void {
        if (!class_exists('\\App\\Modulos\\GestorModulos') || !function_exists('auth_get_current_user')) {
            return; // Preview standalone: acceso total.
        }
        try {
            $pdo  = $GLOBALS['pdo'] ?? null;
            $user = fl_current_user();
            $groupId = isset($user['group_id']) ? (int)$user['group_id'] : null;
            $view = trim((string)($_GET['view'] ?? ''));
            if ($view === '') return;
            $gestor = new \App\Modulos\GestorModulos($pdo, realpath(__DIR__ . '/../../../') ?: null);
            // Cualquiera de los permisos dados basta (p.ej. flota_config: quien
            // solo tiene "gestionar" concedido debe poder abrir su propia vista,
            // aunque no tenga "ver" marcado explícitamente).
            foreach ((array)$permission as $perm) {
                if ($gestor->tienePermiso('flota', $view . '.' . $perm, $groupId)) {
                    return;
                }
            }
            http_response_code(403);
            echo '<div class="p-6 text-sm text-red-600">Sin permiso para esta vista.</div>';
            exit;
        } catch (Throwable $e) {}
    }
}
