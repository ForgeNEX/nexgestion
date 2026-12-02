<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/assign_tag.php - Asignar etiqueta a cliente

/** @var PDO $pdo */
use App\Application\Service\ClientService;

$clientId = (int) ($_POST['client_id'] ?? 0);
$tagId = (int) ($_POST['tag_id'] ?? 0);
$newTagName = trim((string) ($_POST['new_tag_name'] ?? ''));
$newTagColor = trim((string) ($_POST['new_tag_color'] ?? '#3B82F6'));

$service = new ClientService($pdo);
$result = $service->assignTag($clientId, $tagId, $newTagName, $newTagColor);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo asignar la etiqueta.')];
}
return ['ok' => true, 'error' => null];
