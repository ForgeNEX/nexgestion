<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/thread_post.php - Publicar mensaje en hilo de tarea

/** @var PDO $pdo */
use App\Application\Service\TaskService;

$taskId = (int) ($_POST['task_id'] ?? 0);
$userId = isset($current_user_id) ? (int) $current_user_id : 0;
$message = trim((string) ($_POST['message'] ?? ''));
$service = new TaskService($pdo);
$result = $service->postThreadMessage($taskId, $userId, $message);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo publicar el mensaje.')];
}
return ['ok' => true, 'error' => null];
