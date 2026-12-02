<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/tareas/update_label.php - Actualizar etiqueta de tarea

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/_task_utils.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$color = strtoupper(trim((string) ($_POST['color'] ?? '')));

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Etiqueta no válida.'];
}
if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la etiqueta es obligatorio.'];
}
if (mb_strlen($name, 'UTF-8') > 80) {
    $name = mb_substr($name, 0, 80, 'UTF-8');
}
if ($color === '') {
    $color = '#2563EB';
}
if (!preg_match('/^#[0-9A-F]{6}$/', $color)) {
    return ['ok' => false, 'error' => 'El color de la etiqueta no es válido. Usa formato #RRGGBB.'];
}

try {
    $stmtFind = $pdo->prepare('SELECT id FROM task_labels WHERE id = :id LIMIT 1');
    $stmtFind->execute([':id' => $id]);
    if (!(bool) $stmtFind->fetchColumn()) {
        return ['ok' => false, 'error' => 'La etiqueta indicada no existe.'];
    }

    $stmtDup = $pdo->prepare('SELECT id FROM task_labels WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1');
    $stmtDup->execute([
        ':name' => $name,
        ':id' => $id,
    ]);
    if ((int) ($stmtDup->fetchColumn() ?: 0) > 0) {
        return ['ok' => false, 'error' => 'Ya existe otra etiqueta con ese nombre.'];
    }

    $stmt = $pdo->prepare('UPDATE task_labels SET name = :name, color = :color WHERE id = :id');
    $stmt->execute([
        ':id' => $id,
        ':name' => $name,
        ':color' => $color,
    ]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al actualizar etiqueta de tarea: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la etiqueta.'];
}

