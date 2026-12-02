<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/delete_tag.php - Eliminar etiqueta global de clientes

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$tag_id = (int) ($_POST['tag_id'] ?? 0);

if ($tag_id <= 0) {
    return ['ok' => false, 'error' => 'Etiqueta inválida.'];
}

try {
    $stmt = $pdo->prepare("DELETE FROM client_tags WHERE id = :id");
    $stmt->execute([':id' => $tag_id]);
    if ($stmt->rowCount() <= 0) {
        return ['ok' => false, 'error' => 'La etiqueta no existe o ya fue eliminada.'];
    }

    return ['ok' => true, 'error' => null];
} catch (PDOException $e) {
    error_log('Error al eliminar etiqueta de cliente: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar la etiqueta.'];
}
