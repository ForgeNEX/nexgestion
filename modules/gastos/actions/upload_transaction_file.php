<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/_guard.php';
$guard = gastos_action_bootstrap(__FILE__, ['gastos_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$transactionId = (int) ($_POST['transaction_id'] ?? 0);
if ($transactionId <= 0) {
    return ['ok' => false, 'error' => 'Debes indicar el movimiento para adjuntar archivos.'];
}
if (!gastos_transaction_exists($pdo, $transactionId)) {
    return ['ok' => false, 'error' => 'El movimiento indicado no existe.'];
}

$file = null;
if (isset($_FILES['attachment']) && is_array($_FILES['attachment'])) {
    $file = $_FILES['attachment'];
} elseif (isset($_FILES['file']) && is_array($_FILES['file'])) {
    $file = $_FILES['file'];
} else {
    foreach ($_FILES as $candidate) {
        if (is_array($candidate) && isset($candidate['tmp_name'])) {
            $file = $candidate;
            break;
        }
    }
}

if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return ['ok' => false, 'error' => 'No se recibio ningun archivo valido.'];
}

$size = (int) ($file['size'] ?? 0);
if ($size <= 0 || $size > 15 * 1024 * 1024) {
    return ['ok' => false, 'error' => 'El archivo supera el limite permitido (15 MB).'];
}

$originalName = trim((string) ($file['name'] ?? 'archivo'));
$tmpPath = (string) ($file['tmp_name'] ?? '');
if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
    return ['ok' => false, 'error' => 'No se pudo validar el archivo subido.'];
}

$allowedExtensions = [
    'pdf', 'png', 'jpg', 'jpeg', 'webp',
    'csv', 'xls', 'xlsx', 'doc', 'docx',
    'txt', 'zip',
];
$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if ($extension === '' || !in_array($extension, $allowedExtensions, true)) {
    return ['ok' => false, 'error' => 'Tipo de archivo no permitido.'];
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = (string) $finfo->file($tmpPath);

$random = bin2hex(random_bytes(8));
$storedName = 'tx_' . $transactionId . '_' . time() . '_' . $random . '.' . $extension;
$storageDir = gastos_ensure_storage_dir();
$destination = $storageDir . DIRECTORY_SEPARATOR . $storedName;
$relativePath = 'uploads/media/gastos/transactions/' . $storedName;
$uploadedBy = gastos_current_user_id();

try {
    if (!move_uploaded_file($tmpPath, $destination)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el archivo en disco.'];
    }

    $insert = $pdo->prepare('
        INSERT INTO expenses_transaction_files (
            transaction_id,
            stored_name,
            original_name,
            mime_type,
            file_size,
            storage_path,
            uploaded_by,
            created_at
        ) VALUES (
            :transaction_id,
            :stored_name,
            :original_name,
            :mime_type,
            :file_size,
            :storage_path,
            :uploaded_by,
            CURRENT_TIMESTAMP
        )
    ');
    $insert->execute([
        ':transaction_id' => $transactionId,
        ':stored_name' => mb_substr($storedName, 0, 255, 'UTF-8'),
        ':original_name' => mb_substr($originalName !== '' ? $originalName : $storedName, 0, 255, 'UTF-8'),
        ':mime_type' => mb_substr($mimeType, 0, 120, 'UTF-8'),
        ':file_size' => $size,
        ':storage_path' => mb_substr($relativePath, 0, 500, 'UTF-8'),
        ':uploaded_by' => $uploadedBy,
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    if (is_file($destination)) {
        @unlink($destination);
    }
    error_log('Error gastos upload_transaction_file: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo adjuntar el archivo.'];
}
