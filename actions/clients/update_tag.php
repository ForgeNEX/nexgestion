<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/update_tag.php - Editar etiqueta global de clientes

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$tag_id = (int) ($_POST['tag_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$color = trim((string) ($_POST['color'] ?? '#3B82F6'));

if ($tag_id <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'Datos incompletos para actualizar la etiqueta.'];
}
if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
    $color = '#3B82F6';
}

try {
    $tag_stmt = $pdo->prepare("SELECT id FROM client_tags WHERE id = :id LIMIT 1");
    $tag_stmt->execute([':id' => $tag_id]);
    if (!$tag_stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'La etiqueta no existe.'];
    }

    $dup_stmt = $pdo->prepare("SELECT id FROM client_tags WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1");
    $dup_stmt->execute([
        ':name' => $name,
        ':id' => $tag_id,
    ]);
    if ($dup_stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe otra etiqueta con ese nombre.'];
    }

    $update_stmt = $pdo->prepare("
        UPDATE client_tags
        SET name = :name, color = :color
        WHERE id = :id
    ");
    $update_stmt->execute([
        ':id' => $tag_id,
        ':name' => $name,
        ':color' => $color,
    ]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al actualizar etiqueta de cliente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la etiqueta.'];
}
