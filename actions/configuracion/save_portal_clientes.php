<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/configuracion/save_portal_clientes.php - Configura paneles visibles y sincroniza accesos de portal

if (!isset($pdo) || !$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

$mountsRaw = $_POST['mounts'] ?? [];
if (!is_array($mountsRaw)) {
    return ['ok' => false, 'error' => 'Formato de datos inválido.'];
}

require_once __DIR__ . '/../../src/Auth/client_portal_accounts.php';

try {
    $mountsAvailable = [];
    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'obtenerMontajes')) {
        $mounts = $gestor_modulos->obtenerMontajes('client.profile.panels', null);
        foreach ($mounts as $mount) {
            if (!is_array($mount)) {
                continue;
            }
            $moduleSlug = strtolower(trim((string) ($mount['slug'] ?? '')));
            $mountId = strtolower(trim((string) ($mount['id'] ?? '')));
            if ($moduleSlug === '' || $mountId === '') {
                continue;
            }
            $mountsAvailable[$moduleSlug . '::' . $mountId] = [
                'module_slug' => $moduleSlug,
                'mount_id' => $mountId,
                'order' => (int) ($mount['order'] ?? 999),
            ];
        }
    }

    $txStarted = !$pdo->inTransaction() && $pdo->beginTransaction();
    $syncStats = client_portal_sync_accounts_from_clients($pdo);

    $pdo->exec('DELETE FROM client_portal_mount_visibility');
    $insertMountSql = 'INSERT INTO client_portal_mount_visibility (module_slug, mount_id, is_enabled, sort_order, updated_by_user_id, updated_at)
                       VALUES (:module_slug, :mount_id, :is_enabled, :sort_order, :updated_by_user_id, CURRENT_TIMESTAMP)';
    $insertMountStmt = $pdo->prepare($insertMountSql);

    $currentUserId = isset($current_user_id) ? (int) $current_user_id : null;
    foreach ($mountsRaw as $key => $row) {
        $key = strtolower(trim((string) $key));
        if (!isset($mountsAvailable[$key])) {
            continue;
        }

        $enabled = isset($row['enabled']) && (string) $row['enabled'] === '1';
        $sortOrder = (int) ($row['order'] ?? $mountsAvailable[$key]['order']);
        if ($sortOrder <= 0) {
            $sortOrder = 999;
        }

        $insertMountStmt->execute([
            ':module_slug' => $mountsAvailable[$key]['module_slug'],
            ':mount_id' => $mountsAvailable[$key]['mount_id'],
            ':is_enabled' => $enabled ? 1 : 0,
            ':sort_order' => $sortOrder,
            ':updated_by_user_id' => $currentUserId,
        ]);
    }

    if ($txStarted && $pdo->inTransaction()) {
        $pdo->commit();
    }

    $message = 'Portal de clientes actualizado.';
    $created = (int) ($syncStats['created'] ?? 0);
    $updated = (int) ($syncStats['updated'] ?? 0);
    if ($created > 0 || $updated > 0) {
        $message .= ' Cuentas sincronizadas: +' . $created . ' nuevas, ' . $updated . ' actualizadas.';
    }

    return ['ok' => true, 'message' => $message];
} catch (Throwable $e) {
    if (isset($txStarted) && $txStarted && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    return ['ok' => false, 'error' => 'No se pudo guardar configuración del portal: ' . $e->getMessage()];
}
