<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/actions/unlink_account.php
require_once __DIR__ . '/_guard.php';
$guard = hestiacp_action_bootstrap(__FILE__, ['hestiacp_panel.vincular'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$hestiaUsername = trim((string) ($_POST['hestia_username'] ?? ''));

if ($clientId <= 0 || $hestiaUsername === '') {
    return ['ok' => false, 'error' => 'Datos inválidos para desvincular.'];
}

try {
    $delete = $pdo->prepare('DELETE FROM hestia_accounts WHERE client_id = :client_id AND hestia_username = :username');
    $delete->execute([
        ':client_id' => $clientId,
        ':username' => $hestiaUsername
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error unlink_account hestiacp: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al desvincular la cuenta.'];
}
