<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/contracts/actions/delete.php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_guard.php';

$guard = contracts_action_bootstrap(__FILE__, ['contracts_panel.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    return ['ok' => false, 'error' => 'ID inválido.'];
}

try {
    // Buscar si hay archivo físico adjunto
    $stmt = $pdo->prepare('SELECT attachment_path FROM mod_contracts WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $path = $stmt->fetchColumn();

    // Eliminar registro
    $delete = $pdo->prepare('DELETE FROM mod_contracts WHERE id = ?');
    $delete->execute([$id]);

    // Limpiar archivo físico si existía
    if ($path && file_exists(__DIR__ . '/../../../' . $path)) {
        @unlink(__DIR__ . '/../../../' . $path);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error delete contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error al eliminar el contrato.'];
}
