<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/notas/delete.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';
require_once __DIR__ . '/../../src/Trash/TrashService.php';

use App\Trash\TrashService;

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID de nota no válido.'];
}

try {
    if (!notas_entity_exists($pdo, 'core_notes', $id)) {
        return ['ok' => false, 'error' => 'La nota ya no existe.'];
    }
    $trash = new TrashService($pdo);
    $actorId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
    return $trash->trash('note', $id, $actorId);
} catch (Throwable $e) {
    error_log('Error al eliminar nota core: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la nota.'];
}
