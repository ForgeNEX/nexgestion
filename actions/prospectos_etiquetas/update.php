<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos_etiquetas/update.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$color = trim((string) ($_POST['color'] ?? '#3B82F6'));

if ($id <= 0 || $name === '') {
    return ['ok' => false, 'error' => 'Datos inválidos para actualizar la etiqueta.'];
}

if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
    $color = '#3B82F6';
}

try {
    $check = $pdo->prepare('SELECT COUNT(*) FROM prospect_labels WHERE name = ? AND id != ?');
    $check->execute([$name, $id]);
    if ((int) $check->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe otra etiqueta con ese nombre.'];
    }

    $stmt = $pdo->prepare('UPDATE prospect_labels SET name = :name, color = :color WHERE id = :id');
    $stmt->execute([
        ':id' => $id,
        ':name' => $name,
        ':color' => strtoupper($color),
    ]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al actualizar etiqueta de prospecto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar la etiqueta.'];
}

