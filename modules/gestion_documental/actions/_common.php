<?php
/**
 * Gestión Documental · helpers compartidos por las actions.
 *
 * Las actions devuelven un array `['ok' => bool, 'message'|'error' => string]`
 * y el router las propaga a la vista como `$module_action_result`.
 */

$__gdCoreBase = dirname(__DIR__, 3);
$__gdCoreAvailable = is_file($__gdCoreBase . '/helpers.php')
    && is_file($__gdCoreBase . '/auth.php')
    && is_file($__gdCoreBase . '/src/Modulos/GestorModulos.php');
if ($__gdCoreAvailable) {
    require_once $__gdCoreBase . '/helpers.php';
    require_once $__gdCoreBase . '/auth.php';
    require_once $__gdCoreBase . '/src/Modulos/GestorModulos.php';
}

if (!function_exists('gd_action_fail')) {
    function gd_action_fail(int $status, string $message): void {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('gd_action_caller_file')) {
    function gd_action_caller_file(): ?string {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = str_replace('\\', '/', (string)($frame['file'] ?? ''));
            if ($file === '') continue;
            if (preg_match('~/modules/gestdoc/actions/[^/]+\.php$~', $file) && !str_ends_with($file, '/_common.php')) {
                return $file;
            }
        }
        return null;
    }
}

if (!function_exists('gd_action_bootstrap')) {
    function gd_action_bootstrap(): ?array {
        static $boot = false;
        if (is_array($boot)) {
            return $boot;
        }
        if ($boot === null) {
            return null;
        }

        global $__gdCoreAvailable;
        if (empty($__gdCoreAvailable)) {
            // Modo preview standalone (sin core real montado en /../../../):
            // _guard.php ya validó método/permiso con su propia degradación;
            // aquí solo evitamos el fatal de auth.php/GestorModulos ausentes.
            $previewUserId = (int)($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 1));
            $boot = [
                'ok' => true,
                'user' => $GLOBALS['current_user'] ?? ['id' => $previewUserId],
                'user_id' => $previewUserId,
                'action_id' => trim((string)($_GET['action'] ?? $_POST['action'] ?? '')),
                'permission' => '',
                'methods' => ['GET', 'POST'],
                'caller' => null,
            ];
            return $boot;
        }

        $caller = gd_action_caller_file();
        if ($caller === null) {
            $boot = null;
            return null;
        }

        $actionId = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));
        if ($actionId === '') {
            gd_action_fail(403, 'Acceso directo no permitido.');
        }

        $manifestPath = dirname(__DIR__) . '/manifest.json';
        $manifest = @json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            gd_action_fail(500, 'Manifest del modulo no disponible.');
        }

        $callerBasename = basename($caller);
        $actionMeta = null;
        foreach ((array)($manifest['actions'] ?? []) as $candidate) {
            if (($candidate['id'] ?? '') === $actionId || ($candidate['file'] ?? '') === $callerBasename) {
                $actionMeta = $candidate;
                if (($candidate['id'] ?? '') === $actionId) {
                    break;
                }
            }
        }
        if (!is_array($actionMeta) || ($actionMeta['file'] ?? '') !== $callerBasename) {
            gd_action_fail(403, 'Accion no autorizada.');
        }

        $allowedMethods = array_values(array_filter(array_map('strtoupper', (array)($actionMeta['methods'] ?? ['GET']))));
        $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($requestMethod, $allowedMethods, true)) {
            gd_action_fail(405, 'Metodo no permitido.');
        }

        if (in_array($requestMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !app_verify_same_origin_request()) {
            gd_action_fail(403, 'Solicitud bloqueada por politica CSRF/origen.');
        }

        $user = auth_get_current_user();
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            gd_action_fail(401, 'Sesion no valida.');
        }

        $slug = (string)($manifest['slug'] ?? 'gestdoc');
        $permission = trim((string)($actionMeta['permission'] ?? ''));
        $gestor = new GestorModulos($GLOBALS['pdo'] ?? null);
        if ($permission !== '' && !$gestor->tienePermiso($slug, $permission, (int)($user['group_id'] ?? 0))) {
            gd_action_fail(403, 'Sin permisos para ejecutar esta accion.');
        }

        $boot = [
            'ok' => true,
            'user' => $user,
            'user_id' => $userId,
            'action_id' => (string)($actionMeta['id'] ?? $actionId),
            'permission' => $permission,
            'methods' => $allowedMethods,
            'caller' => $callerBasename,
        ];
        return $boot;
    }
}

$gdActionGuard = gd_action_bootstrap();

if (!function_exists('gd_allowed_operacion')) {
    function gd_allowed_operacion(string $tipo): bool {
        $tipo = strtoupper($tipo);
        if ($tipo === 'GENERAL') return true;
        // Acepta también flujos personalizados creados desde Ajustes.
        global $pdo;
        if ($pdo instanceof PDO) {
            try {
                $st = $pdo->prepare("SELECT COUNT(*) FROM mod_gestdoc_custom_flows WHERE slug = ?");
                $st->execute([$tipo]);
                return (int)$st->fetchColumn() > 0;
            } catch (Throwable $e) { /* tabla no existe aún */ }
        }
        return false;
    }
}

if (!function_exists('gd_allowed_estado')) {
    function gd_allowed_estado(string $estado): bool {
        return in_array(strtoupper($estado), ['ACTIVO','BLOQUEADO','COMPLETADO','PAUSADO'], true);
    }
}

if (!function_exists('gd_allowed_item_estado')) {
    function gd_allowed_item_estado(string $estado): bool {
        return in_array(strtolower($estado), ['pendiente','entregado','validado','rechazado'], true);
    }
}

if (!function_exists('gd_sync_template_items_from_action')) {
    function gd_sync_template_items_from_action(PDO $pdo, int $expedienteId, string $operacionTipo): void {
        $stTpl = $pdo->prepare('SELECT phase, item_key, item_label, orden, obligatorio FROM mod_gestdoc_templates WHERE operacion_tipo = ? ORDER BY orden ASC, id ASC');
        $stTpl->execute([strtoupper($operacionTipo)]);
        foreach (($stTpl->fetchAll(PDO::FETCH_ASSOC) ?: []) as $tpl) {
            $stExists = $pdo->prepare('SELECT COUNT(*) FROM mod_gestdoc_expediente_items WHERE expediente_id = ? AND item_key = ? AND phase = ?');
            $stExists->execute([$expedienteId, (string)$tpl['item_key'], (string)$tpl['phase']]);
            if ((int)$stExists->fetchColumn() > 0) continue;
            $pdo->prepare('INSERT INTO mod_gestdoc_expediente_items (expediente_id, phase, item_key, item_label, obligatorio, orden) VALUES (?,?,?,?,?,?)')
                ->execute([$expedienteId, (string)$tpl['phase'], (string)$tpl['item_key'], (string)$tpl['item_label'], (int)$tpl['obligatorio'], (int)$tpl['orden']]);
        }
    }
}

if (!function_exists('gd_post_int')) {
    function gd_post_int(string $k, int $default = 0): int { return (int)($_POST[$k] ?? $default); }
}
if (!function_exists('gd_post_str')) {
    function gd_post_str(string $k, string $default = ''): string { return trim((string)($_POST[$k] ?? $default)); }
}
if (!function_exists('gd_post_bool')) {
    function gd_post_bool(string $k): int { return !empty($_POST[$k]) ? 1 : 0; }
}
if (!function_exists('gd_post_nullable_float')) {
    function gd_post_nullable_float(string $k): ?float {
        $v = $_POST[$k] ?? '';
        return ($v === '' || $v === null) ? null : (float)$v;
    }
}
if (!function_exists('gd_post_nullable_int')) {
    function gd_post_nullable_int(string $k): ?int {
        $v = $_POST[$k] ?? '';
        return ($v === '' || $v === null) ? null : (int)$v;
    }
}
if (!function_exists('gd_post_nullable_date')) {
    function gd_post_nullable_date(string $k): ?string {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($v === '') return null;
        $t = strtotime($v);
        return $t ? date('Y-m-d', $t) : null;
    }
}

if (!function_exists('gd_assign_code_if_missing')) {
    function gd_assign_code_if_missing(PDO $pdo, int $id): string {
        $st = $pdo->prepare('SELECT code, created_at FROM mod_gestdoc_expedientes WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!empty($row['code'])) return (string)$row['code'];
        $year = substr((string)($row['created_at'] ?? date('Y-m-d')), 0, 4) ?: date('Y');
        $code = 'EXP-' . $year . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE mod_gestdoc_expedientes SET code = ? WHERE id = ?')->execute([$code, $id]);
        return $code;
    }
}

if (!function_exists('gd_strip_accents')) {
    /**
     * Transliteración simple acentos → ASCII para derivar slugs sin instalar iconv/intl.
     * "Revisión legal externa" → "Revision legal externa"
     */
    function gd_strip_accents(string $s): string {
        $from = ['á','à','ä','â','ã','é','è','ë','ê','í','ì','ï','î','ó','ò','ö','ô','õ','ú','ù','ü','û','ñ','ç',
                 'Á','À','Ä','Â','Ã','É','È','Ë','Ê','Í','Ì','Ï','Î','Ó','Ò','Ö','Ô','Õ','Ú','Ù','Ü','Û','Ñ','Ç'];
        $to   = ['a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','n','c',
                 'A','A','A','A','A','E','E','E','E','I','I','I','I','O','O','O','O','O','U','U','U','U','N','C'];
        return str_replace($from, $to, $s);
    }
}
