<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/delete_label.php - Eliminar etiqueta de tarea

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_task_utils.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Etiqueta no válida.'];
}

try {
    $pdo->beginTransaction();

    $stmtFind = $pdo->prepare('SELECT id FROM task_labels WHERE id = :id LIMIT 1');
    $stmtFind->execute([':id' => $id]);
    if (!(bool) $stmtFind->fetchColumn()) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'La etiqueta indicada no existe.'];
    }

    $stmtDeleteAssignments = $pdo->prepare('DELETE FROM task_label_assignments WHERE label_id = :label_id');
    $stmtDeleteAssignments->execute([':label_id' => $id]);

    $stmtDeleteLabel = $pdo->prepare('DELETE FROM task_labels WHERE id = :id');
    $stmtDeleteLabel->execute([':id' => $id]);

    $pdo->commit();
    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al eliminar etiqueta de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la etiqueta.'];
}

