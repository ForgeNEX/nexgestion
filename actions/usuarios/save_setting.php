<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../auth.php';

use App\Themes\ThemeManager;

header('Content-Type: application/json; charset=UTF-8');

auth_start_session();

$userId = isset($current_user_id) ? (int) $current_user_id : 0;
if ($userId <= 0 && isset($_SESSION['user_id'])) {
    $userId = (int) $_SESSION['user_id'];
}
if ($userId <= 0) {
    $authUser = auth_get_current_user($pdo);
    if (is_array($authUser) && isset($authUser['id'])) {
        $userId = (int) $authUser['id'];
    }
}
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($payload)) {
    $payload = [];
}

$key = strtolower(trim((string) ($payload['key'] ?? '')));
$value = (string) ($payload['value'] ?? '');
$themeRuntimePayload = null;

$allowedKeys = ['sidebar_colapsado', 'theme_slug', 'theme_layout_mode', 'dashboard_widgets', 'prospects_grid_view_v1', 'clients_grid_view_v1', 'tickets_grid_view_v1', 'tasks_grid_view_v1', 'notes_grid_view_v1', 'users_grid_view_v1', 'audit_grid_view_v1', 'modules_catalog_grid_view_v1', 'energia_liquidaciones_view_v1'];
$isLayoutKey = preg_match('/^ui_layout_[a-z0-9_]{3,80}$/', $key) === 1;
if (!in_array($key, $allowedKeys, true) && !$isLayoutKey) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Clave de ajuste no permitida.']);
    exit;
}

if ($key === 'theme_slug') {
    $themeManager = new ThemeManager(dirname(__DIR__, 2) . '/themes');
    if (!$themeManager->isValidThemeSlug($value)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Tema no válido.']);
        exit;
    }

    $themeLayoutMode = 'theme';
    try {
        $layoutStmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $layoutStmt->execute([':user_id' => $userId, ':setting_key' => 'theme_layout_mode']);
        $storedLayoutMode = (string) ($layoutStmt->fetchColumn() ?: '');
        if (in_array($storedLayoutMode, ['theme', 'user'], true)) {
            $themeLayoutMode = $storedLayoutMode;
        }
    } catch (Throwable $e) {
        $themeLayoutMode = 'theme';
    }
    $themeRuntimePayload = $themeManager->buildRuntimePayload(
        $themeManager->resolveTheme($value),
        $themeLayoutMode,
        defined('THEME_DESIGN_SYSTEM_V2_ENABLED') && THEME_DESIGN_SYSTEM_V2_ENABLED
    );
}

if ($key === 'theme_layout_mode' && !in_array($value, ['theme', 'user'], true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Modo de layout no válido.']);
    exit;
}

if ($key === 'dashboard_widgets') {
    $decoded = json_decode($value, true);
    if (!is_array($decoded)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Formato de widgets no válido.']);
        exit;
    }
}

if ($key === 'prospects_grid_view_v1' || $key === 'clients_grid_view_v1' || $key === 'tickets_grid_view_v1' || $key === 'tasks_grid_view_v1' || $key === 'notes_grid_view_v1' || $key === 'users_grid_view_v1' || $key === 'audit_grid_view_v1' || $key === 'modules_catalog_grid_view_v1' || $key === 'energia_liquidaciones_view_v1') {
    $decoded = json_decode($value, true);
    if (!is_array($decoded)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Formato de preferencias de grilla no válido.']);
        exit;
    }
}

if ($isLayoutKey) {
    $decoded = json_decode($value, true);
    if (!is_array($decoded)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Formato de layout no válido.']);
        exit;
    }
}

try {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmt = $pdo->prepare('
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(user_id, setting_key) DO UPDATE SET
                setting_value = excluded.setting_value,
                updated_at = CURRENT_TIMESTAMP
        ');
    } else {
        $stmt = $pdo->prepare('
            INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
            VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP
        ');
    }

    $stmt->execute([
        ':user_id' => $userId,
        ':setting_key' => $key,
        ':setting_value' => $value,
    ]);

    $response = ['ok' => true];
    if (is_array($themeRuntimePayload)) {
        $response['theme_runtime'] = $themeRuntimePayload;
    }
    echo json_encode($response);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudo guardar el ajuste.']);
}
