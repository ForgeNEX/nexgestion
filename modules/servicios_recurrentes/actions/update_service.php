<?php
require_once __DIR__ . '/_guard.php';
$guard = servicios_recurrentes_action_bootstrap(__FILE__, ['servicios_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../helpers.php';

$serviceId = (int) ($_POST['service_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$categoryId = (int) ($_POST['category_id'] ?? 0);
$serviceName = trim((string) ($_POST['service_name'] ?? ''));
$purchasedAt = trim((string) ($_POST['purchased_at'] ?? ''));
$expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
$renewalDays = (int) ($_POST['renewal_days'] ?? 0);
$priceAmountRaw = trim((string) ($_POST['price_amount'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

if ($serviceId <= 0 || $clientId <= 0 || $categoryId <= 0 || $serviceName === '') {
    return ['ok' => false, 'error' => 'Datos incompletos para actualizar el servicio.'];
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchasedAt) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt)) {
    return ['ok' => false, 'error' => 'Fechas inválidas para compra o vencimiento.'];
}
if (strtotime($expiresAt) !== false && strtotime($purchasedAt) !== false && strtotime($expiresAt) < strtotime($purchasedAt)) {
    return ['ok' => false, 'error' => 'El vencimiento no puede ser anterior a la fecha de compra.'];
}
if ($renewalDays <= 0 || $renewalDays > 3650) {
    return ['ok' => false, 'error' => 'Los días de renovación deben estar entre 1 y 3650.'];
}

$priceAmount = null;
if ($priceAmountRaw !== '') {
    $normalized = str_replace(',', '.', $priceAmountRaw);
    if (!is_numeric($normalized)) {
        return ['ok' => false, 'error' => 'El precio no tiene un formato válido.'];
    }
    $priceAmount = (float) $normalized;
}

try {
    $editorUserId = isset($current_user_id) ? (int) $current_user_id : 0;

    $existsStmt = $pdo->prepare('
        SELECT id, client_id, category_id, service_name, purchased_at, expires_at, renewal_days, price_amount, status, notes
        FROM recurrent_services
        WHERE id = :id
        LIMIT 1
    ');
    $existsStmt->execute([':id' => $serviceId]);
    $existing = $existsStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        return ['ok' => false, 'error' => 'El servicio ya no existe.'];
    }

    $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $clientStmt->execute([':id' => $clientId]);
    if (!$clientStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.'];
    }

    $categoryStmt = $pdo->prepare('SELECT id FROM recurrent_service_categories WHERE id = :id LIMIT 1');
    $categoryStmt->execute([':id' => $categoryId]);
    if (!$categoryStmt->fetchColumn()) {
        return ['ok' => false, 'error' => 'La categoría indicada no existe.'];
    }

    $update = $pdo->prepare('
        UPDATE recurrent_services
        SET client_id = :client_id,
            category_id = :category_id,
            service_name = :service_name,
            purchased_at = :purchased_at,
            expires_at = :expires_at,
            renewal_days = :renewal_days,
            price_amount = :price_amount,
            notes = :notes,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ');
    $update->execute([
        ':client_id' => $clientId,
        ':category_id' => $categoryId,
        ':service_name' => mb_substr($serviceName, 0, 180, 'UTF-8'),
        ':purchased_at' => $purchasedAt,
        ':expires_at' => $expiresAt,
        ':renewal_days' => $renewalDays,
        ':price_amount' => $priceAmount,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 1200, 'UTF-8') : null,
        ':id' => $serviceId,
    ]);

    $changedFields = [];
    $fieldMap = [
        'client_id' => $clientId,
        'category_id' => $categoryId,
        'service_name' => $serviceName,
        'purchased_at' => $purchasedAt,
        'expires_at' => $expiresAt,
        'renewal_days' => $renewalDays,
        'price_amount' => $priceAmount,
        'notes' => $notes !== '' ? mb_substr($notes, 0, 1200, 'UTF-8') : null,
    ];
    foreach ($fieldMap as $field => $newValue) {
        $oldValue = $existing[$field] ?? null;
        if ((string) $oldValue !== (string) $newValue) {
            $changedFields[] = $field;
        }
    }
    if ($changedFields !== []) {
        servicios_recurrentes_log_event($pdo, $serviceId, 'updated', [
            'changed_fields' => $changedFields,
            'old_expires_at' => (string) ($existing['expires_at'] ?? ''),
            'new_expires_at' => $expiresAt,
        ], $editorUserId > 0 ? $editorUserId : null);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error update_service servicios_recurrentes: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el servicio.'];
}
