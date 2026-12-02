<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/create_tag.php - Crear etiqueta global de clientes

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$name = trim((string) ($_POST['name'] ?? ''));
$color = trim((string) ($_POST['color'] ?? '#3B82F6'));

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la etiqueta es obligatorio.'];
}
if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
    $color = '#3B82F6';
}

try {
    $exists_stmt = $pdo->prepare("SELECT id FROM client_tags WHERE LOWER(name) = LOWER(:name) LIMIT 1");
    $exists_stmt->execute([':name' => $name]);
    if ($exists_stmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'Ya existe una etiqueta con ese nombre.'];
    }

    $stmt = $pdo->prepare("
        INSERT INTO client_tags (name, color)
        VALUES (:name, :color)
    ");
    $stmt->execute([
        ':name' => $name,
        ':color' => $color,
    ]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al crear etiqueta de cliente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la etiqueta.'];
}
