<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/prospectos_etiquetas/delete.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID de etiqueta no válido.'];
}

try {
    $stmt = $pdo->prepare('DELETE FROM prospect_labels WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'La etiqueta no existe.'];
    }

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al eliminar etiqueta de prospecto: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la etiqueta.'];
}

