<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/docuinmo/actions/_guard.php - Proteccion transversal para endpoints de accion

/**
 * Bootstrapping de seguridad para acciones del modulo docuinmo.
 *
 * @param string $action_file __FILE__ del script invocador.
 * @param array<int, string> $allowed_permissions Lista de permisos. Con que el usuario tenga uno, pasa.
 * @param array<int, string> $allowed_methods Lista de metodos HTTP permitidos.
 * @return array{ok:bool,error:?string}
 */
function docuinmo_action_bootstrap(string $action_file, array $allowed_permissions = [], array $allowed_methods = ['POST']): array
{
    // El slug operativo es el del manifest, no el nombre histórico del directorio.
    static $slug = null;
    if ($slug === null) {
        $slug = 'docinmo';
        $manifestPath = __DIR__ . '/../manifest.json';
        if (is_file($manifestPath)) {
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            if (is_array($manifest) && !empty($manifest['slug'])) {
                $slug = (string) $manifest['slug'];
            }
        }
    }

    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath) {
        return ['ok' => false, 'error' => 'Path_Resolution_Error'];
    }

    // Degradación controlada FUERA del core (harness de preview: no existe <raíz>/db.php ni auth.php):
    // sin sesión ni gestor de módulos, solo se valida el método HTTP. En producción este bloque no se ejecuta.
    if (!is_file($basePath . '/db.php') || !is_file($basePath . '/auth.php')) {
        $__m = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $__ms = array_values(array_filter(array_map(static fn ($x) => strtoupper(trim((string) $x)), $allowed_methods)));
        if ($__ms === []) { $__ms = ['POST']; }
        if (!in_array($__m, $__ms, true)) { http_response_code(405); return ['ok' => false, 'error' => 'Metodo no permitido.']; }
        return ['ok' => true, 'error' => null];
    }

    require_once $basePath . '/db.php';
    require_once $basePath . '/helpers.php';
    require_once $basePath . '/auth.php';
    require_once $basePath . '/src/Modulos/GestorModulos.php';

    $deny = static function (int $statusCode, string $message): array {
        http_response_code($statusCode);
        if (!defined('ROUTER_MODULE_CONTEXT')) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        return ['ok' => false, 'error' => $message];
    };

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $normalizedMethods = [];
    foreach ($allowed_methods as $allowedMethod) {
        $candidate = strtoupper(trim((string) $allowedMethod));
        if ($candidate !== '') {
            $normalizedMethods[] = $candidate;
        }
    }
    if ($normalizedMethods === []) {
        $normalizedMethods = ['POST'];
    }
    if (!in_array($method, $normalizedMethods, true)) {
        return $deny(405, 'Metodo no permitido.');
    }

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && function_exists('app_verify_same_origin_request') && !app_verify_same_origin_request()) {
        return $deny(403, 'Peticion rechazada (Same-Origin).');
    }

    global $pdo;
    if (!$pdo instanceof \PDO) {
        return $deny(500, 'Conexion de base de datos no disponible.');
    }

    $currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : null;
    if (!is_array($currentUser) || (int) ($currentUser['id'] ?? 0) <= 0) {
        return $deny(401, 'No autenticado.');
    }

    $currentUserId = (int) ($currentUser['id'] ?? 0);
    $currentGroupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
    $GLOBALS['current_user'] = $currentUser;
    $GLOBALS['current_user_id'] = $currentUserId;
    $GLOBALS['current_group_id'] = $currentGroupId;

    $gestorModulos = (method_exists(\App\Modulos\GestorModulos::class, 'compartido')
        ? \App\Modulos\GestorModulos::compartido($pdo, $basePath)
        : new \App\Modulos\GestorModulos($pdo, $basePath));
    if (!$gestorModulos->isModuleEnabled($slug)) {
        return $deny(403, 'El modulo esta deshabilitado.');
    }
    if (!$gestorModulos->puedeAccederModulo($slug, $currentGroupId)) {
        return $deny(403, 'Tu grupo no tiene acceso a este modulo.');
    }

    $permissions = [];
    foreach ($allowed_permissions as $permission) {
        $candidate = strtolower(trim((string) $permission));
        if ($candidate !== '') {
            $permissions[] = $candidate;
        }
    }
    $permissions = array_values(array_unique($permissions));
    if ($permissions !== []) {
        $hasPermission = false;
        foreach ($permissions as $permissionKey) {
            if ($gestorModulos->tienePermiso($slug, $permissionKey, $currentGroupId)) {
                $hasPermission = true;
                break;
            }
        }
        if (!$hasPermission) {
            return $deny(403, 'Permisos insuficientes.');
        }
    }

    return ['ok' => true, 'error' => null];
}
