<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/add_note.php - Añadir nota a cliente

/** @var PDO $pdo */
use App\Application\Service\ClientService;

$clientId = (int) ($_POST['client_id'] ?? 0);
$note = trim((string) ($_POST['note'] ?? ''));
$userId = isset($current_user_id) ? (int) $current_user_id : 0;
$mediaId = (int) ($_POST['media_id'] ?? 0);

$service = new ClientService($pdo);
$result = $service->addNote($clientId, $note, $userId, $mediaId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo guardar la nota.')];
}
return ['ok' => true, 'error' => null, 'message' => (string) ($result['message'] ?? 'Nota guardada.')];
