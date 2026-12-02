<?php
/**
 * DocuInmo · helpers compartidos por las actions.
 *
 * Las actions devuelven un array `['ok' => bool, 'message'|'error' => string]`
 * y el router las propaga a la vista como `$module_action_result`.
 */

require_once dirname(__DIR__, 3) . '/helpers.php';
require_once dirname(__DIR__, 3) . '/auth.php';
require_once dirname(__DIR__, 3) . '/src/Modulos/GestorModulos.php';

if (!function_exists('di_action_fail')) {
    function di_action_fail(int $status, string $message): void {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('di_action_caller_file')) {
    function di_action_caller_file(): ?string {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = str_replace('\\', '/', (string)($frame['file'] ?? ''));
            if ($file === '') continue;
            if (preg_match('~/modules/docuinmo/actions/[^/]+\.php$~', $file) && !str_ends_with($file, '/_common.php')) {
                return $file;
            }
        }
        return null;
    }
}

if (!function_exists('di_action_bootstrap')) {
    function di_action_bootstrap(): ?array {
        static $boot = false;
        if (is_array($boot)) {
            return $boot;
        }
        if ($boot === null) {
            return null;
        }

        $caller = di_action_caller_file();
        if ($caller === null) {
            $boot = null;
            return null;
        }

        $actionId = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));
        if ($actionId === '') {
            di_action_fail(403, 'Acceso directo no permitido.');
        }

        $manifestPath = dirname(__DIR__) . '/manifest.json';
        $manifest = @json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            di_action_fail(500, 'Manifest del modulo no disponible.');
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
            di_action_fail(403, 'Accion no autorizada.');
        }

        $allowedMethods = array_values(array_filter(array_map('strtoupper', (array)($actionMeta['methods'] ?? ['GET']))));
        $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($requestMethod, $allowedMethods, true)) {
            di_action_fail(405, 'Metodo no permitido.');
        }

        if (in_array($requestMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !app_verify_same_origin_request()) {
            di_action_fail(403, 'Solicitud bloqueada por politica CSRF/origen.');
        }

        $user = auth_get_current_user();
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            di_action_fail(401, 'Sesion no valida.');
        }

        $slug = (string)($manifest['slug'] ?? 'docuinmo');
        $permission = trim((string)($actionMeta['permission'] ?? ''));
        $gestor = new GestorModulos($GLOBALS['pdo'] ?? null);
        if ($permission !== '' && !$gestor->tienePermiso($slug, $permission, (int)($user['group_id'] ?? 0))) {
            di_action_fail(403, 'Sin permisos para ejecutar esta accion.');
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

$diActionGuard = di_action_bootstrap();

if (!function_exists('di_allowed_operacion')) {
    function di_allowed_operacion(string $tipo): bool {
        $tipo = strtoupper($tipo);
        if (in_array($tipo, ['COMPRA','VENTA','INQUILINO','PROPIETARIO','INVERSION_HOLDERS'], true)) return true;
        // Acepta también flujos personalizados creados desde Ajustes.
        global $pdo;
        if ($pdo instanceof PDO) {
            try {
                $st = $pdo->prepare("SELECT COUNT(*) FROM mod_docuinmo_custom_flows WHERE slug = ?");
                $st->execute([$tipo]);
                return (int)$st->fetchColumn() > 0;
            } catch (Throwable $e) { /* tabla no existe aún */ }
        }
        return false;
    }
}

if (!function_exists('di_allowed_estado')) {
    function di_allowed_estado(string $estado): bool {
        return in_array(strtoupper($estado), ['ACTIVO','BLOQUEADO','COMPLETADO','PAUSADO'], true);
    }
}

if (!function_exists('di_allowed_item_estado')) {
    function di_allowed_item_estado(string $estado): bool {
        return in_array(strtolower($estado), ['pendiente','entregado','validado','rechazado'], true);
    }
}

if (!function_exists('di_sync_template_items_from_action')) {
    function di_sync_template_items_from_action(PDO $pdo, int $expedienteId, string $operacionTipo): void {
        $stTpl = $pdo->prepare('SELECT phase, item_key, item_label, orden, obligatorio FROM mod_docuinmo_templates WHERE operacion_tipo = ? ORDER BY orden ASC, id ASC');
        $stTpl->execute([strtoupper($operacionTipo)]);
        foreach (($stTpl->fetchAll(PDO::FETCH_ASSOC) ?: []) as $tpl) {
            $stExists = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_expediente_items WHERE expediente_id = ? AND item_key = ? AND phase = ?');
            $stExists->execute([$expedienteId, (string)$tpl['item_key'], (string)$tpl['phase']]);
            if ((int)$stExists->fetchColumn() > 0) continue;
            $pdo->prepare('INSERT INTO mod_docuinmo_expediente_items (expediente_id, phase, item_key, item_label, obligatorio, orden) VALUES (?,?,?,?,?,?)')
                ->execute([$expedienteId, (string)$tpl['phase'], (string)$tpl['item_key'], (string)$tpl['item_label'], (int)$tpl['obligatorio'], (int)$tpl['orden']]);
        }
    }
}

if (!function_exists('di_post_int')) {
    function di_post_int(string $k, int $default = 0): int { return (int)($_POST[$k] ?? $default); }
}
if (!function_exists('di_post_str')) {
    function di_post_str(string $k, string $default = ''): string { return trim((string)($_POST[$k] ?? $default)); }
}
if (!function_exists('di_post_bool')) {
    function di_post_bool(string $k): int { return !empty($_POST[$k]) ? 1 : 0; }
}
if (!function_exists('di_post_nullable_float')) {
    function di_post_nullable_float(string $k): ?float {
        $v = $_POST[$k] ?? '';
        return ($v === '' || $v === null) ? null : (float)$v;
    }
}
if (!function_exists('di_post_nullable_int')) {
    function di_post_nullable_int(string $k): ?int {
        $v = $_POST[$k] ?? '';
        return ($v === '' || $v === null) ? null : (int)$v;
    }
}
if (!function_exists('di_post_nullable_date')) {
    function di_post_nullable_date(string $k): ?string {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($v === '') return null;
        $t = strtotime($v);
        return $t ? date('Y-m-d', $t) : null;
    }
}

if (!function_exists('di_assign_code_if_missing')) {
    function di_assign_code_if_missing(PDO $pdo, int $id): string {
        $st = $pdo->prepare('SELECT code, created_at FROM mod_docuinmo_expedientes WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!empty($row['code'])) return (string)$row['code'];
        $year = substr((string)($row['created_at'] ?? date('Y-m-d')), 0, 4) ?: date('Y');
        $code = 'EXP-' . $year . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE mod_docuinmo_expedientes SET code = ? WHERE id = ?')->execute([$code, $id]);
        return $code;
    }
}

if (!function_exists('di_strip_accents')) {
    /**
     * Transliteración simple acentos → ASCII para derivar slugs sin instalar iconv/intl.
     * "Revisión legal externa" → "Revision legal externa"
     */
    function di_strip_accents(string $s): string {
        $from = ['á','à','ä','â','ã','é','è','ë','ê','í','ì','ï','î','ó','ò','ö','ô','õ','ú','ù','ü','û','ñ','ç',
                 'Á','À','Ä','Â','Ã','É','È','Ë','Ê','Í','Ì','Ï','Î','Ó','Ò','Ö','Ô','Õ','Ú','Ù','Ü','Û','Ñ','Ç'];
        $to   = ['a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','n','c',
                 'A','A','A','A','A','E','E','E','E','I','I','I','I','O','O','O','O','O','U','U','U','U','N','C'];
        return str_replace($from, $to, $s);
    }
}
