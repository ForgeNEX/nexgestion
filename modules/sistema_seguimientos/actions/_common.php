<?php
/**
 * Utilidades compartidas por las acciones del módulo gestion_prospectos_clientes.
 *
 * @var PDO $pdo  (inyectado por el router)
 */

require_once dirname(__DIR__, 3) . '/helpers.php';
require_once dirname(__DIR__, 3) . '/auth.php';
require_once dirname(__DIR__, 3) . '/src/Modulos/GestorModulos.php';
require_once __DIR__ . '/../views/_helpers.php';

if (!function_exists('gpc_action_fail')) {
    function gpc_action_fail(int $status, string $message): void {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('gpc_action_bootstrap')) {
    function gpc_action_bootstrap(): array {
        static $boot = null;
        if (is_array($boot)) {
            return $boot;
        }

        $actionId = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));
        if ($actionId === '') {
            gpc_action_fail(403, 'Acceso directo no permitido.');
        }

        $manifestPath = dirname(__DIR__) . '/manifest.json';
        $manifest = @json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            gpc_action_fail(500, 'Manifest del modulo no disponible.');
        }

        $actionMeta = null;
        foreach ((array)($manifest['actions'] ?? []) as $candidate) {
            if (($candidate['id'] ?? '') === $actionId) {
                $actionMeta = $candidate;
                break;
            }
        }
        if (!is_array($actionMeta)) {
            gpc_action_fail(403, 'Accion no autorizada.');
        }

        $allowedMethods = array_values(array_filter(array_map('strtoupper', (array)($actionMeta['methods'] ?? ['GET']))));
        $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($requestMethod, $allowedMethods, true)) {
            gpc_action_fail(405, 'Metodo no permitido.');
        }

        if (in_array($requestMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !app_verify_same_origin_request()) {
            gpc_action_fail(403, 'Solicitud bloqueada por politica CSRF/origen.');
        }

        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            gpc_action_fail(500, 'Conexion de base de datos no disponible.');
        }

        $user = auth_get_current_user($pdo);
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            gpc_action_fail(401, 'Sesion no valida.');
        }

        $slug = (string)($manifest['slug'] ?? 'gestion_prospectos_clientes');
        $permission = trim((string)($actionMeta['permission'] ?? ''));
        $gestor = new GestorModulos($pdo, dirname(__DIR__, 3));
        $groupId = (int) ($user['group_id'] ?? 0);
        if (!$gestor->isModuleEnabled($slug) || !$gestor->puedeAccederModulo($slug, $groupId)) {
            gpc_action_fail(403, 'El módulo no está disponible para este grupo.');
        }
        if ($permission !== '' && !$gestor->tienePermiso($slug, $permission, $groupId)) {
            gpc_action_fail(403, 'Sin permisos para ejecutar esta accion.');
        }

        $boot = [
            'ok' => true,
            'user' => $user,
            'user_id' => $userId,
            'action_id' => $actionId,
            'permission' => $permission,
            'methods' => $allowedMethods,
        ];
        return $boot;
    }
}

$gpcActionGuard = null;
if (!defined('CRM_PUBLIC_ROUTE_CONTEXT')) {
    $gpcActionGuard = gpc_action_bootstrap();
}

// Conexión MySQL: forzar utf8mb4 en la sesión. El 'utf8' clásico de MySQL es de
// 3 bytes y corrompe emojis (💎, ✨…) convirtiéndolos en ? / ◆ al insertar.
// Idempotente y sin efecto en SQLite (que ya es UTF-8 nativo).
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        if (strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'mysql') {
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        }
    } catch (Throwable $e) {}
}

if (!function_exists('gpc_post')) {
    function gpc_post(string $key, $default = null) {
        return $_POST[$key] ?? $default;
    }
}

if (!function_exists('gpc_normalize_phone')) {
    function gpc_normalize_phone(?string $raw, ?string $prefix = null): ?string {
        if ($raw === null || $raw === '') return null;
        $raw = trim($raw);
        // Si vienen varios teléfonos separados por / , ; | salto de línea, o
        // por " y "/ " o ", quedarnos solo con el primero (típico CSV humano).
        $parts = preg_split('~[\/,;|\r\n]+|\s+(?:y|o|and|or)\s+~iu', $raw, 2);
        $first = $parts[0] ?? $raw;
        $clean = preg_replace('/[^0-9+]/', '', (string)$first);
        if ($clean === '' || $clean === null) return null;
        if ($clean[0] !== '+') {
            $prefix = $prefix ?? '+34';
            if (str_starts_with($clean, '00')) {
                $clean = '+' . substr($clean, 2);
            } else {
                $clean = $prefix . $clean;
            }
        }
        return $clean;
    }
}

if (!function_exists('gpc_valid_email')) {
    function gpc_valid_email(?string $email): bool {
        if (!$email) return true; // vacío permitido en este módulo
        return (bool)filter_var(trim($email), FILTER_VALIDATE_EMAIL);
    }
}

if (!function_exists('gpc_normalize_url')) {
    function gpc_normalize_url(?string $url): ?string {
        if (!$url) return null;
        $url = trim($url);
        if ($url === '') return null;
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        return $url;
    }
}

if (!function_exists('gpc_slugify')) {
    function gpc_slugify(string $s): string {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $tr = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u'];
        $s = strtr($s, $tr);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return trim((string)$s, '-') ?: 'item';
    }
}

if (!function_exists('gpc_set_tags')) {
    function gpc_set_tags(PDO $pdo, int $prospectId, array $tagIds): void {
        try {
            $pdo->prepare('DELETE FROM mod_gpc_prospect_tags WHERE prospect_id = ?')->execute([$prospectId]);
            if (!$tagIds) return;
            $ins = $pdo->prepare('INSERT INTO mod_gpc_prospect_tags (prospect_id, tag_id) VALUES (?,?)');
            foreach ($tagIds as $tid) {
                $tid = (int)$tid;
                if ($tid <= 0) continue;
                try { $ins->execute([$prospectId, $tid]); } catch (Throwable $e) {}
            }
        } catch (Throwable $e) {}
    }
}

if (!function_exists('gpc_section_to_status')) {
    function gpc_section_to_status(string $section): string {
        return match ($section) {
            'KANBAN'    => 'EN_KANBAN',
            'FOLLOWUP'  => 'EN_SEGUIMIENTO',
            'CLIENTS'   => 'CONVERTIDO',
            'DISCARDED' => 'DESCARTADO',
            default     => 'NUEVO',
        };
    }
}
