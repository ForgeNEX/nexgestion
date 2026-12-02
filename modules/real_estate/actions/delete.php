<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/real_estate/actions/delete.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_panel.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    return ['ok' => false, 'error' => 'Propiedad no válida.'];
}

try {
    // Buscar y eliminar archivos físicos de imágenes asociadas
    $stmt = $pdo->prepare('SELECT image_path FROM mod_re_images WHERE property_id = ?');
    $stmt->execute([$id]);
    $images = $stmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($images as $path) {
        if ($path && file_exists(__DIR__ . '/../../../' . $path)) {
            @unlink(__DIR__ . '/../../../' . $path);
        }
    }

    $delete = $pdo->prepare('DELETE FROM mod_re_properties WHERE id = ?');
    $delete->execute([$id]);

    return ['ok' => true, 'message' => 'Inmueble eliminado correctamente.'];
} catch (Throwable $e) {
    error_log('Error delete_property real_estate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar la propiedad.'];
}
