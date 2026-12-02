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
$name = notas_categoria_normalizada($_POST['name'] ?? '');
$color = notas_color_normalizado($_POST['color'] ?? '#F59E0B');
$sortOrder = max(0, (int) ($_POST['sort_order'] ?? 0));
$isActive = ((int) ($_POST['is_active'] ?? 1) === 1) ? 1 : 0;

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Categoría no válida.'];
}
if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la categoría es obligatorio.'];
}
if (notas_categoria_es_color($name)) {
    return ['ok' => false, 'error' => 'La categoría debe tener nombre, no solo un color.'];
}

try {
    notas_ensure_categories_table($pdo);

    $currentStmt = $pdo->prepare('SELECT id, name FROM core_note_categories WHERE id = :id LIMIT 1');
    $currentStmt->execute([':id' => $id]);
    $current = $currentStmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) {
        return ['ok' => false, 'error' => 'La categoría ya no existe.'];
    }

    $dupStmt = $pdo->prepare('SELECT id FROM core_note_categories WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1');
    $dupStmt->execute([':name' => $name, ':id' => $id]);
    if ($dupStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe otra categoría con ese nombre.'];
    }

    $pdo->beginTransaction();
    $updateStmt = $pdo->prepare('
        UPDATE core_note_categories
        SET name = :name,
            color = :color,
            sort_order = :sort_order,
            is_active = :is_active,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ');
    $updateStmt->execute([
        ':id' => $id,
        ':name' => $name,
        ':color' => $color,
        ':sort_order' => $sortOrder,
        ':is_active' => $isActive,
    ]);

    $previousName = (string) ($current['name'] ?? '');
    if ($previousName !== '' && strcasecmp($previousName, $name) !== 0 && notas_table_exists($pdo, 'core_notes')) {
        $notesStmt = $pdo->prepare('UPDATE core_notes SET category = :new_name, updated_at = CURRENT_TIMESTAMP WHERE LOWER(category) = LOWER(:old_name)');
        $notesStmt->execute([
            ':new_name' => $name,
            ':old_name' => $previousName,
        ]);
    }

    $pdo->commit();
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error actualizando categoría de nota: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la categoría.'];
}
