<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/real_estate/actions/delete_image.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);

$imageId = (int) ($_POST['image_id'] ?? 0);
$propertyId = (int) ($_POST['property_id'] ?? 0);

if ($imageId <= 0) {
    return ['ok' => false, 'error' => 'Imagen no válida.'];
}

try {
    $stmt = $pdo->prepare('SELECT image_path, is_main, media_kind FROM mod_re_images WHERE id = ?');
    $stmt->execute([$imageId]);
    $image = $stmt->fetch(PDO::FETCH_ASSOC);
    $path = $image['image_path'] ?? null;

    if ($path) {
        $delete = $pdo->prepare('DELETE FROM mod_re_images WHERE id = ?');
        $delete->execute([$imageId]);

        if (file_exists(__DIR__ . '/../../../' . $path)) {
            @unlink(__DIR__ . '/../../../' . $path);
        }

        if (!empty($image['is_main'])) {
            $stmtNext = $pdo->prepare("SELECT id FROM mod_re_images WHERE property_id = ? AND media_kind = 'photo' AND is_public = 1 ORDER BY sort_order ASC, id ASC LIMIT 1");
            $stmtNext->execute([$propertyId]);
            $nextId = (int) $stmtNext->fetchColumn();
            if ($nextId > 0) {
                $pdo->prepare('UPDATE mod_re_images SET is_main = 1 WHERE id = ?')->execute([$nextId]);
            }
        }
        re_record_activity(
            $pdo,
            $propertyId,
            'media_deleted',
            'Multimedia eliminada',
            'Se ha eliminado un archivo de la ficha.',
            ['media_kind' => (string) ($image['media_kind'] ?? 'photo')],
            isset($current_user_id) ? (int) $current_user_id : 0
        );
    }

    $_GET['id'] = $propertyId; // for HTMX view reload
    return ['ok' => true, 'message' => 'Imagen eliminada correctamente.'];
} catch (Throwable $e) {
    error_log('Error delete_image real_estate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar la imagen.'];
}
