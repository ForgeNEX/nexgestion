<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/configuracion/reset_portal_password_manual.php

if (!isset($pdo) || !$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

require_once __DIR__ . '/../../src/Auth/client_portal_accounts.php';

$clientId = isset($_POST['client_id']) ? (int) $_POST['client_id'] : 0;
$newPassword = trim((string) ($_POST['new_password'] ?? ''));

$result = client_portal_set_manual_password($pdo, $clientId, $newPassword);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo restablecer la contraseña.')];
}

return ['ok' => true, 'message' => 'Contraseña del portal actualizada manualmente.'];
