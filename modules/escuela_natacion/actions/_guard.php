<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/_guard.php - Proteccion transversal para endpoints de accion

/**
 * Bootstrapping de seguridad para acciones del módulo escuela_natacion.
 *
 * @param string $action_file __FILE__ del script invocador.
 * @param array<int, string> $allowed_permissions Lista de permisos. Con que el usuario tenga uno, pasa.
 * @param array<int, string> $allowed_methods Lista de metodos HTTP permitidos.
 * @return array{ok:bool,error:?string}
 */
function escuela_natacion_action_bootstrap(string $action_file, array $allowed_permissions = [], array $allowed_methods = ['POST']): array
{
    $basePath = realpath(__DIR__ . '/../../../');
    if (!$basePath) {
        return ['ok' => false, 'error' => 'Path_Resolution_Error'];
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

    $manifestPath = dirname(__DIR__) . '/manifest.json';
    $manifestRaw = is_file($manifestPath) ? file_get_contents($manifestPath) : false;
    $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
    $moduleSlug = is_array($manifest) ? trim((string) ($manifest['slug'] ?? '')) : '';
    if ($moduleSlug === '') {
        return $deny(500, 'El manifiesto del módulo no es válido.');
    }

    $actionName = basename($action_file);
    $requestedActionId = strtolower(trim((string) ($_GET['action'] ?? '')));
    $declaredAction = null;
    foreach (($manifest['actions'] ?? []) as $action) {
        if (is_array($action)
            && (string) ($action['file'] ?? '') === $actionName
            && strtolower(trim((string) ($action['id'] ?? ''))) === $requestedActionId) {
            $declaredAction = $action;
            break;
        }
    }
    if (!is_array($declaredAction)) {
        return $deny(404, 'La acción no está declarada en el manifiesto del módulo.');
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $normalizedMethods = [];
    foreach (($declaredAction['methods'] ?? []) as $allowedMethod) {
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

    $gestorModulos = new \App\Modulos\GestorModulos($pdo, $basePath);
    if (!$gestorModulos->isModuleEnabled($moduleSlug)) {
        return $deny(403, 'El modulo esta deshabilitado.');
    }
    if (!$gestorModulos->puedeAccederModulo($moduleSlug, $currentGroupId)) {
        return $deny(403, 'Tu grupo no tiene acceso a este modulo.');
    }

    $permission = strtolower(trim((string) ($declaredAction['permission'] ?? '')));
    if ($permission === '' || !$gestorModulos->tienePermiso($moduleSlug, $permission, $currentGroupId)) {
        return $deny(403, 'Permisos insuficientes.');
    }

    return ['ok' => true, 'error' => null];
}
