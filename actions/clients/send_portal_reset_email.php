<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/send_portal_reset_email.php

use App\Application\Service\ClientService;

if (!isset($pdo) || !$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

$clientId = isset($_POST['client_id']) ? (int) $_POST['client_id'] : 0;
$service = new ClientService($pdo);
$result = $service->sendPortalResetEmail($clientId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo enviar el email de recuperación.')];
}
return ['ok' => true, 'error' => null, 'message' => (string) ($result['message'] ?? '')];
