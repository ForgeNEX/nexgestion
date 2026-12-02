<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/actions/test_connection.php
require_once __DIR__ . '/_guard.php';
$guard = hestiacp_action_bootstrap(__FILE__, ['hestiacp_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/HestiaAPI.php';

$api = new HestiaAPI($pdo);

if (!$api->isConfigured()) {
    return ['ok' => false, 'test_success' => false, 'test_msg' => 'HestiaCP no está configurado correctamente.'];
}

if (!$api->isReachable()) {
    return ['ok' => false, 'test_success' => false, 'test_msg' => 'El servidor no es accesible (Timeout o puerto cerrado).'];
}

$result = $api->testConnection();

if ($result['success']) {
    $os = $result['data']['OS'] ?? 'Desconocido';
    $version = $result['data']['HESTIA'] ?? 'Desconocida';
    $mode = strtoupper($api->getAuthMode());
    return ['ok' => true, 'test_success' => true, 'test_msg' => "¡Conexión exitosa! Modo {$mode} · SO: {$os} - HestiaCP v{$version}"];
} else {
    return ['ok' => false, 'test_success' => false, 'test_msg' => 'Error de API: ' . ($result['error'] ?? 'Desconocido')];
}
