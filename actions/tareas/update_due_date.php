<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/update_due_date.php - Reasignar fecha de vencimiento de tarea

/** @var PDO $pdo */
use App\Application\Service\TaskService;

$id = (int) ($_POST['id'] ?? 0);
$service = new TaskService($pdo);
$result = $service->updateDueDate($id, $_POST['due_at'] ?? null, (int) ($_SESSION['user_id'] ?? 0));
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo reasignar la fecha de la tarea.')];
}
return ['ok' => true, 'error' => null];
