<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/create.php - Adaptador web del contrato canónico de creación.

use App\Application\Service\TaskService;

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../media/_media_link_utils.php';

$createdBy = isset($current_user_id) ? (int) $current_user_id : 0;
$groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
$isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
$mediaId = media_link_resolve_id($pdo, (int) ($_POST['media_id'] ?? 0), $createdBy, $isAdminGroup);

$payload = [];
foreach (TaskService::createInputFields() as $field) {
    if (array_key_exists($field, $_POST)) {
        $payload[$field] = $_POST[$field];
    }
}
$payload['media_id'] = $mediaId;

$service = new TaskService($pdo);
$result = $service->create(
    $payload,
    $createdBy,
    trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? ''))
);

if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo crear la tarea.')];
}

return ['ok' => true, 'error' => null, 'task_id' => (int) (($result['data']['task_id'] ?? 0))];
