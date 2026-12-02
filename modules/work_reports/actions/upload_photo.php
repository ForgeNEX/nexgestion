<?php
require_once __DIR__ . '/_guard.php';
$guard = work_reports_action_bootstrap(__FILE__, ['work_reports_create.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/work_reports/actions/upload_photo.php
require_once __DIR__ . '/../../../config.php';

header('Content-Type: application/json');

if (empty($_FILES['photo'])) {
    echo json_encode(['status' => 'error', 'message' => 'No se recibió ningún archivo']);
    exit;
}

$file = $_FILES['photo'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowed = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx'];

if (!in_array($ext, $allowed)) {
    echo json_encode(['status' => 'error', 'message' => 'Tipo de archivo no permitido']);
    exit;
}

$uploadDir = app_module_upload_dir('work_reports', 'uploads') . '/';

$filename = uniqid('wr_', true) . '.' . $ext;
$targetPath = $uploadDir . $filename;

if (move_uploaded_file($file['tmp_path'] ?? $file['tmp_name'], $targetPath)) {
    // Generar URL pública relativa
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $domain = $_SERVER['HTTP_HOST'];
    $baseUrl = $protocol . $domain . rtrim(dirname(dirname(dirname(dirname($_SERVER['PHP_SELF'])))), '/');
    
    echo json_encode([
        'status' => 'success',
        'url' => $baseUrl . '/' . app_module_upload_relative_dir('work_reports', 'uploads') . '/' . $filename,
        'path' => app_module_upload_relative_dir('work_reports', 'uploads') . '/' . $filename
    ]);
    exit;
} else {
    echo json_encode(['status' => 'error', 'message' => 'Error al mover el archivo subido']);
    exit;
}
