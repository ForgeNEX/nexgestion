<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/delete.php - Eliminar tarea

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_task_utils.php';
require_once __DIR__ . '/../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID de tarea no válido.'];
}

try {
    $trash = new TrashService($pdo);
    $actorId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
    $memberError = tareas_requerir_miembro_operativo($pdo, $id, $actorId);
    if ($memberError !== null) {
        return ['ok' => false, 'error' => $memberError];
    }
    return $trash->trash('task', $id, $actorId);
} catch (PDOException $e) {
    error_log('Error al eliminar tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la tarea.'];
}

