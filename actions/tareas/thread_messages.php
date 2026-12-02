<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/thread_messages.php - Obtener hilo de mensajes de una tarea

/** @var PDO $pdo */
use App\Application\Service\TaskService;

$taskId = (int) ($_GET['task_id'] ?? 0);
$currentUserId = isset($current_user_id) ? (int) $current_user_id : 0;
$service = new TaskService($pdo);
$result = $service->fetchThreadMessages($taskId, $currentUserId);
if (!($result['ok'] ?? false)) {
    return [
        'ok' => false,
        'error' => (string) ($result['error'] ?? 'No se pudo cargar el hilo de la tarea.'),
        'messages' => [],
        'task_status' => null,
    ];
}
return [
    'ok' => true,
    'error' => null,
    'messages' => $result['data']['messages'] ?? [],
    'task_status' => $result['data']['task_status'] ?? null,
];
