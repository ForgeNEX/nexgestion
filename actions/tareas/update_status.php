<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/update_status.php - Cambiar estado de tarea (kanban)

/** @var PDO $pdo */
use App\Application\Service\TaskService;

if (!function_exists('tareas_update_status_result')) {
    function tareas_update_status_result(bool $ok, ?string $error): array
    {
        if (!headers_sent()) {
            header('X-Task-Status-Ok: ' . ($ok ? '1' : '0'));
            if ($error !== null && $error !== '') {
                header('X-Task-Status-Error: ' . rawurlencode($error));
            }
        }
        return ['ok' => $ok, 'error' => $error];
    }
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return tareas_update_status_result(false, 'ID de tarea no válido.');
}

$statusRaw = trim((string) ($_POST['status'] ?? ''));
$status = trim($statusRaw);
if ($status === '') {
    return tareas_update_status_result(false, 'Estado de tarea no válido.');
}
$service = new TaskService($pdo);
$result = $service->updateStatus($id, $status, (int) ($_SESSION['user_id'] ?? 0));
return tareas_update_status_result((bool) ($result['ok'] ?? false), $result['ok'] ?? false ? null : (string) ($result['error'] ?? 'No se pudo actualizar el estado de la tarea.'));
