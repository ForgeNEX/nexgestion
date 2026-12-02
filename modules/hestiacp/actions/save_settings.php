<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/actions/save_settings.php
require_once __DIR__ . '/_guard.php';
$guard = hestiacp_action_bootstrap(__FILE__, ['hestiacp_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$host = trim((string) ($_POST['host'] ?? ''));
$port = (int) ($_POST['port'] ?? 8083);
$apiUser = trim((string) ($_POST['api_user'] ?? ''));
$apiPass = trim((string) ($_POST['api_password'] ?? ''));
$authMode = trim((string) ($_POST['auth_mode'] ?? 'legacy'));
$sslVerify = isset($_POST['ssl_verify']) && $_POST['ssl_verify'] === '1' ? 1 : 0;
$cacheTtlMinutes = (int) ($_POST['cache_ttl_minutes'] ?? 30);
$isEnabled = isset($_POST['is_enabled']) && $_POST['is_enabled'] === '1' ? 1 : 0;

if (!in_array($authMode, ['legacy', 'hash'], true)) {
    $authMode = 'legacy';
}
if ($cacheTtlMinutes < 5) {
    $cacheTtlMinutes = 5;
} elseif ($cacheTtlMinutes > 240) {
    $cacheTtlMinutes = 240;
}

if ($host === '' || $apiUser === '') {
    return ['ok' => false, 'error' => 'Host e identificador API son requeridos.'];
}

try {
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $pdo->exec("ALTER TABLE hestia_settings ADD COLUMN auth_mode TEXT NOT NULL DEFAULT 'legacy'");
        $pdo->exec("ALTER TABLE hestia_settings ADD COLUMN ssl_verify INTEGER NOT NULL DEFAULT 0");
        $pdo->exec("ALTER TABLE hestia_settings ADD COLUMN cache_ttl_minutes INTEGER NOT NULL DEFAULT 30");
    } else {
        $pdo->exec("ALTER TABLE hestia_settings ADD COLUMN auth_mode VARCHAR(20) NOT NULL DEFAULT 'legacy'");
        $pdo->exec("ALTER TABLE hestia_settings ADD COLUMN ssl_verify TINYINT(1) NOT NULL DEFAULT 0");
        $pdo->exec("ALTER TABLE hestia_settings ADD COLUMN cache_ttl_minutes INT NOT NULL DEFAULT 30");
    }
} catch (Throwable $e) {
    // columnas pueden existir
}

try {
    $existing = $pdo->query('SELECT id, api_password FROM hestia_settings ORDER BY id ASC LIMIT 1');
    $row = $existing ? $existing->fetch(PDO::FETCH_ASSOC) : null;
    
    // Si no enviaron nueva contraseña, mantener la actual
    if ($apiPass === '' && $row) {
        $apiPass = $row['api_password'];
    } elseif ($apiPass === '') {
        return ['ok' => false, 'error' => 'La contraseña es requerida para una nueva configuración.'];
    }

    if ($row) {
        $update = $pdo->prepare('
            UPDATE hestia_settings 
            SET host = :host, port = :port, api_user = :api_user, api_password = :api_pass, auth_mode = :auth_mode, ssl_verify = :ssl_verify, cache_ttl_minutes = :cache_ttl_minutes, is_enabled = :is_enabled, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':host' => $host,
            ':port' => $port,
            ':api_user' => $apiUser,
            ':api_pass' => $apiPass,
            ':auth_mode' => $authMode,
            ':ssl_verify' => $sslVerify,
            ':cache_ttl_minutes' => $cacheTtlMinutes,
            ':is_enabled' => $isEnabled,
            ':id' => $row['id']
        ]);
    } else {
        $insert = $pdo->prepare('
            INSERT INTO hestia_settings (host, port, api_user, api_password, auth_mode, ssl_verify, cache_ttl_minutes, is_enabled) 
            VALUES (:host, :port, :api_user, :api_pass, :auth_mode, :ssl_verify, :cache_ttl_minutes, :is_enabled)
        ');
        $insert->execute([
            ':host' => $host,
            ':port' => $port,
            ':api_user' => $apiUser,
            ':api_pass' => $apiPass,
            ':auth_mode' => $authMode,
            ':ssl_verify' => $sslVerify,
            ':cache_ttl_minutes' => $cacheTtlMinutes,
            ':is_enabled' => $isEnabled
        ]);
    }
    
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error save_settings hestiacp: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar la configuración de HestiaCP.'];
}
