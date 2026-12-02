<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/configuracion/send_portal_reset_email.php

if (!isset($pdo) || !$pdo instanceof PDO) {
    return ['ok' => false, 'error' => 'Conexión de base de datos no disponible.'];
}

require_once __DIR__ . '/../../src/Auth/client_portal_accounts.php';
require_once __DIR__ . '/../../src/Auth/password_reset.php';

$clientId = isset($_POST['client_id']) ? (int) $_POST['client_id'] : 0;
if ($clientId <= 0) {
    return ['ok' => false, 'error' => 'Cliente inválido.'];
}

client_portal_sync_accounts_from_clients($pdo, $clientId);

$stmt = $pdo->prepare('
    SELECT c.email, c.name, a.is_active
    FROM clients c
    LEFT JOIN client_portal_accounts a ON a.client_id = c.id
    WHERE c.id = :client_id
      AND c.lifecycle_stage = :stage
    LIMIT 1
');
$stmt->execute([
    ':client_id' => $clientId,
    ':stage' => 'cliente',
]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    return ['ok' => false, 'error' => 'No se encontró el cliente.'];
}

$email = strtolower(trim((string) ($row['email'] ?? '')));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'El cliente no tiene email válido en su perfil.'];
}

$isActive = (int) ($row['is_active'] ?? 0) === 1;
if (!$isActive) {
    return ['ok' => false, 'error' => 'La cuenta está bloqueada. Desbloquéala antes de enviar recuperación.'];
}

$result = password_reset_request($pdo, 'client', $email);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo enviar el correo de recuperación.')];
}

$name = trim((string) ($row['name'] ?? 'Cliente'));
return ['ok' => true, 'message' => 'Enlace de recuperación enviado a ' . ($name !== '' ? $name . ' ' : '') . '<' . $email . '>.'];
