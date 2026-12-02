<?php
require_once __DIR__ . '/_guard.php';
$guard = hestiacp_action_bootstrap(__FILE__, ['hestiacp_panel.vincular'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../src/Auth/client_portal_accounts.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$newPassword = trim((string) ($_POST['new_password'] ?? ''));

if ($clientId <= 0) {
    return ['ok' => false, 'error' => 'Cliente inválido.'];
}
if (mb_strlen($newPassword) < 8) {
    return ['ok' => false, 'error' => 'La contraseña debe tener al menos 8 caracteres.'];
}

try {
    $stmt = $pdo->prepare('SELECT client_type, lifecycle_stage, name FROM clients WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $clientId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!is_array($row)) {
        return ['ok' => false, 'error' => 'No se encontró el cliente.'];
    }
    if (strtolower(trim((string) ($row['lifecycle_stage'] ?? ''))) !== 'cliente') {
        return ['ok' => false, 'error' => 'Solo clientes en etapa cliente pueden sincronizar portal.'];
    }
    if (strtolower(trim((string) ($row['client_type'] ?? ''))) === 'empresa') {
        return ['ok' => false, 'error' => 'Las empresas no tienen clave de portal; sincroniza desde el representante.'];
    }

    $res = client_portal_set_manual_password($pdo, $clientId, $newPassword);
    if (!($res['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'No se pudo actualizar la clave.')];
    }

    $msg = 'Clave portal actualizada y sincronización lanzada para ' . (string) ($row['name'] ?? ('#' . $clientId)) . '.';
    $warning = trim((string) ($res['warning'] ?? ''));
    if ($warning !== '') {
        $msg .= ' Aviso: ' . $warning;
    }
    return ['ok' => true, 'message' => $msg];
} catch (Throwable $e) {
    error_log('retry_password_sync hestiacp: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reintentar la sincronización de contraseña.'];
}
