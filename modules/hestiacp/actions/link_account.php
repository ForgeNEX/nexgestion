<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/hestiacp/actions/link_account.php
require_once __DIR__ . '/_guard.php';
$guard = hestiacp_action_bootstrap(__FILE__, ['hestiacp_panel.vincular'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$hestiaUsername = trim((string) ($_POST['hestia_username'] ?? ''));

if ($clientId <= 0 || $hestiaUsername === '') {
    return ['ok' => false, 'error' => 'Datos inválidos para vincular.'];
}

try {
    // Validar que el cliente existe
    $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $clientStmt->execute([':id' => $clientId]);
    if (!$clientStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente no existe en el CRM.'];
    }

    $insert = $pdo->prepare('
        INSERT INTO hestia_accounts (client_id, hestia_username, created_at, updated_at) 
        VALUES (:client_id, :username, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ');
    $insert->execute([
        ':client_id' => $clientId,
        ':username' => $hestiaUsername
    ]);

    return ['ok' => true];
} catch (PDOException $e) {
    if ($e->getCode() == 23000) { // Constraint violation (Duplicate entry)
        return ['ok' => false, 'error' => 'Esta cuenta ya está vinculada a este cliente.'];
    }
    error_log('Error link_account hestiacp: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error de base de datos al vincular.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error inesperado al vincular.'];
}
