<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/assign_staff.php - Asignar miembro de staff a cliente

/** @var PDO $pdo */
use App\Application\Service\ClientService;

$clientId = (int) ($_POST['client_id'] ?? 0);
$userId = (int) ($_POST['user_id'] ?? 0);
$roleLabel = trim((string) ($_POST['role_label'] ?? ''));

$service = new ClientService($pdo);
$result = $service->assignStaff($clientId, $userId, $roleLabel, isset($current_user_id) ? (int) $current_user_id : 0);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo asignar el staff.')];
}
return ['ok' => true, 'error' => null];
