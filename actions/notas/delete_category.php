<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_note_utils.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Categoría no válida.'];
}

try {
    notas_ensure_categories_table($pdo);

    $stmt = $pdo->prepare('SELECT id, name FROM core_note_categories WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$category) {
        return ['ok' => false, 'error' => 'La categoría ya no existe.'];
    }

    $name = (string) ($category['name'] ?? '');
    if (strcasecmp($name, 'General') === 0) {
        return ['ok' => false, 'error' => 'La categoría General no se puede eliminar.'];
    }

    $pdo->beginTransaction();
    if (notas_table_exists($pdo, 'core_notes')) {
        $moveStmt = $pdo->prepare('UPDATE core_notes SET category = :fallback, updated_at = CURRENT_TIMESTAMP WHERE LOWER(category) = LOWER(:name)');
        $moveStmt->execute([
            ':fallback' => 'General',
            ':name' => $name,
        ]);
    }
    $deleteStmt = $pdo->prepare('DELETE FROM core_note_categories WHERE id = :id');
    $deleteStmt->execute([':id' => $id]);
    $pdo->commit();

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error eliminando categoría de nota: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la categoría.'];
}
