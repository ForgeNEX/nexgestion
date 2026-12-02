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

$fileId = (int) ($_POST['file_id'] ?? 0);
if ($fileId <= 0) {
    return ['ok' => false, 'error' => 'Debes indicar el adjunto que deseas eliminar.'];
}

try {
    $stmt = $pdo->prepare('
        SELECT id, storage_path
        FROM expenses_transaction_files
        WHERE id = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $fileId]);
    $file = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$file) {
        return ['ok' => false, 'error' => 'El adjunto indicado no existe.'];
    }

    $delete = $pdo->prepare('DELETE FROM expenses_transaction_files WHERE id = :id');
    $delete->execute([':id' => $fileId]);

    gastos_safe_unlink((string) ($file['storage_path'] ?? ''));
    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error gastos remove_transaction_file: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el adjunto.'];
}
