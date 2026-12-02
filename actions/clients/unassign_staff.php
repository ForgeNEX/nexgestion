<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/unassign_staff.php - Retirar asignación de staff

/** @var PDO $pdo */
use App\Application\Service\ClientService;

$clientId = (int) ($_POST['client_id'] ?? 0);
$userId = (int) ($_POST['user_id'] ?? 0);
$assignmentId = (int) ($_POST['assignment_id'] ?? 0);

if (($clientId <= 0 || $userId <= 0) && $assignmentId > 0) {
    $stmt = $pdo->prepare('SELECT client_id, user_id FROM client_staff_assignments WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $assignmentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $clientId = (int) ($row['client_id'] ?? 0);
    $userId = (int) ($row['user_id'] ?? 0);
}

$service = new ClientService($pdo);
$result = $service->unassignStaff($clientId, $userId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo retirar la asignación de staff.')];
}
return ['ok' => true, 'error' => null];
