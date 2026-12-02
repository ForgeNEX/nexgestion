<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/remove_tag.php - Quitar etiqueta de cliente

/** @var PDO $pdo */
use App\Application\Service\ClientService;

$clientId = (int) ($_POST['client_id'] ?? 0);
$tagId = (int) ($_POST['tag_id'] ?? 0);
$assignmentId = (int) ($_POST['assignment_id'] ?? 0);

if (($clientId <= 0 || $tagId <= 0) && $assignmentId > 0) {
    $stmt = $pdo->prepare('SELECT client_id, tag_id FROM client_tag_assignments WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $assignmentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $clientId = (int) ($row['client_id'] ?? 0);
    $tagId = (int) ($row['tag_id'] ?? 0);
}

$service = new ClientService($pdo);
$result = $service->unassignTag($clientId, $tagId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo quitar la etiqueta.')];
}
return ['ok' => true, 'error' => null];
