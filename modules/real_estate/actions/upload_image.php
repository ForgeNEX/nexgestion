<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/real_estate/actions/upload_image.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);

$propertyId = (int) ($_POST['property_id'] ?? 0);

if ($propertyId <= 0) {
    return ['ok' => false, 'error' => 'Inmueble no válido.'];
}

$mediaKind = trim((string) ($_POST['media_kind'] ?? 'photo'));
$mediaKinds = re_media_kind_options();
if (!isset($mediaKinds[$mediaKind])) {
    $mediaKind = 'photo';
}

$uploadDir = app_module_upload_dir('real_estate', 'media') . '/';

$uploadedPaths = [];
$rejectedMessages = [];
if (!empty($_FILES['images']['name'][0])) {
    $count = count($_FILES['images']['name']);
    $allowedMimeMap = match ($mediaKind) {
        'video', 'tour360' => [
            'video/mp4' => ['mp4'],
            'video/webm' => ['webm'],
        ],
        'document' => ['application/pdf' => ['pdf']],
        'plan' => [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
            'application/pdf' => ['pdf'],
        ],
        default => [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
        ],
    };
    $allowedExts = array_values(array_unique(array_merge(...array_values($allowedMimeMap))));
    $maxBytes = 50 * 1024 * 1024;
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    for ($i = 0; $i < $count; $i++) {
        if ($_FILES['images']['error'][$i] === UPLOAD_ERR_OK) {
            $fileName = $_FILES['images']['name'][$i];
            $tmpName = $_FILES['images']['tmp_name'][$i];
            $fileSize = (int) ($_FILES['images']['size'][$i] ?? 0);
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowedExts, true)) {
                $rejectedMessages[] = $fileName . ': extensión no permitida.';
                continue;
            }
            if ($fileSize <= 0 || $fileSize > $maxBytes) {
                $rejectedMessages[] = $fileName . ': supera el límite de 50 MB.';
                continue;
            }
            if (!is_uploaded_file($tmpName)) {
                $rejectedMessages[] = $fileName . ': archivo temporal no válido.';
                continue;
            }

            $mimeType = strtolower((string) $finfo->file($tmpName));
            $allowedForMime = $allowedMimeMap[$mimeType] ?? null;
            if ($allowedForMime === null || !in_array($ext, $allowedForMime, true)) {
                $rejectedMessages[] = $fileName . ': MIME no permitido.';
                continue;
            }
            if (str_starts_with($mimeType, 'image/') && @getimagesize($tmpName) === false) {
                $rejectedMessages[] = $fileName . ': no parece una imagen válida.';
                continue;
            }

            $newFileName = 'prop_' . $propertyId . '_' . time() . '_' . substr(md5(uniqid()), 0, 6) . '.' . $ext;
            $destination = $uploadDir . $newFileName;

            if (move_uploaded_file($tmpName, $destination)) {
                $uploadedPaths[] = [
                    'path' => app_module_upload_relative_dir('real_estate', 'media') . '/' . $newFileName,
                    'label' => trim((string) pathinfo($fileName, PATHINFO_FILENAME)),
                ];
            } else {
                $rejectedMessages[] = $fileName . ': no se pudo mover al destino final.';
            }
        }
    }
}

if (empty($uploadedPaths)) {
    $message = !empty($rejectedMessages)
        ? 'No se pudo subir ninguna imagen válida. ' . implode(' ', array_slice($rejectedMessages, 0, 2))
        : 'No se pudo subir ninguna imagen válida.';
    return ['ok' => false, 'error' => $message];
}

try {
    // Determinar orden base
    $stmt = $pdo->prepare("SELECT MAX(sort_order) FROM mod_re_images WHERE property_id = ?");
    $stmt->execute([$propertyId]);
    $currentMax = (int) $stmt->fetchColumn();
    $sortOrder = $currentMax > 0 ? $currentMax + 10 : 10;

    $hasMainStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_re_images WHERE property_id = ? AND media_kind = 'photo' AND is_public = 1 AND is_main = 1");
    $hasMainStmt->execute([$propertyId]);
    $hasMain = (int) $hasMainStmt->fetchColumn() > 0;

    $insert = $pdo->prepare('INSERT INTO mod_re_images (property_id, image_path, media_kind, is_public, label, is_main, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ($uploadedPaths as $upload) {
        $isMain = $mediaKind === 'photo' && !$hasMain ? 1 : 0;
        $isPublic = $mediaKind === 'document' ? 0 : 1;
        $insert->execute([$propertyId, $upload['path'], $mediaKind, $isPublic, $upload['label'], $isMain, $sortOrder]);
        if ($isMain) {
            $hasMain = true;
        }
        $sortOrder += 10;
    }

    re_record_activity(
        $pdo,
        $propertyId,
        'media_added',
        'Multimedia añadida',
        count($uploadedPaths) . ' archivo(s) añadido(s) a la ficha.',
        ['count' => count($uploadedPaths), 'media_kind' => $mediaKind],
        isset($current_user_id) ? (int) $current_user_id : 0
    );

    $_GET['id'] = $propertyId; // for HTMX view reload
    $message = count($uploadedPaths) . ' imagen(es) subida(s) correctamente.';
    if (!empty($rejectedMessages)) {
        $message .= ' ' . count($rejectedMessages) . ' archivo(s) rechazado(s).';
    }
    return ['ok' => true, 'message' => $message];
} catch (Throwable $e) {
    error_log('Error upload_image real_estate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al guardar las imágenes.'];
}
