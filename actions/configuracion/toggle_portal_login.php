<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/configuracion/toggle_portal_login.php

if (!isset($pdo) || !$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

require_once __DIR__ . '/../../src/Auth/client_portal_accounts.php';

$clientId = isset($_POST['client_id']) ? (int) $_POST['client_id'] : 0;
$target = strtolower(trim((string) ($_POST['target'] ?? '')));
$isActive = $target === 'unlock';

$result = client_portal_toggle_login($pdo, $clientId, $isActive);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo actualizar el acceso de portal.')];
}

return [
    'ok' => true,
    'message' => $isActive ? 'Login desbloqueado para el cliente.' : 'Login bloqueado para el cliente.',
];
