<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos_etiquetas/create.php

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
    $check = $pdo->prepare('SELECT COUNT(*) FROM prospect_labels WHERE name = ?');
    $check->execute([$name]);
    if ((int) $check->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya existe una etiqueta con ese nombre.'];
    }

    $stmt = $pdo->prepare('INSERT INTO prospect_labels (name, color) VALUES (:name, :color)');
    $stmt->execute([
        ':name' => $name,
        ':color' => strtoupper($color),
    ]);

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al crear etiqueta de prospecto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear la etiqueta.'];
}

