<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/clients/reset_portal_password_manual.php

if (!isset($pdo) || !$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

require_once __DIR__ . '/../../src/Auth/client_portal_accounts.php';

$client_id = isset($_POST['client_id']) ? (int) $_POST['client_id'] : 0;
$new_password = trim((string) ($_POST['new_password'] ?? ''));

if ($client_id <= 0) {
    return ['ok' => false, 'error' => 'Cliente inválido.'];
}

$typeStmt = $pdo->prepare('SELECT client_type FROM clients WHERE id = :id LIMIT 1');
$typeStmt->execute([':id' => $client_id]);
$client_type = strtolower(trim((string) $typeStmt->fetchColumn()));
if ($client_type === 'empresa') {
    return ['ok' => false, 'error' => 'Las empresas no tienen clave de portal; la clave es del representante.'];
}

$result = client_portal_set_manual_password($pdo, $client_id, $new_password);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo restablecer la contraseña del portal.')];
}
$msg = 'Contraseña del portal actualizada.';
$warning = trim((string) ($result['warning'] ?? ''));
if ($warning !== '') {
    $msg .= ' Aviso Hestia: ' . $warning;
}
return ['ok' => true, 'error' => null, 'message' => $msg];
