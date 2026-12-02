<?php
require_once __DIR__ . '/_guard.php';
$guard = servicios_recurrentes_action_bootstrap(__FILE__, ['servicios_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/servicios_recurrentes/actions/create_service.php

/** @var PDO $pdo */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$clientId = (int) ($_POST['client_id'] ?? 0);
$categoryId = (int) ($_POST['category_id'] ?? 0);
$serviceName = trim((string) ($_POST['service_name'] ?? ''));
$purchasedAt = trim((string) ($_POST['purchased_at'] ?? ''));
$expiresAt = trim((string) ($_POST['expires_at'] ?? ''));
$renewalDays = (int) ($_POST['renewal_days'] ?? 0);
$priceAmountRaw = trim((string) ($_POST['price_amount'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$createdBy = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);

if ($clientId <= 0 || $categoryId <= 0 || $serviceName === '') {
    return ['ok' => false, 'error' => 'Debes indicar cliente, categoría y nombre del servicio.'];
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
    $clientCheck = $pdo->prepare('SELECT id, name FROM clients WHERE id = :id LIMIT 1');
    $clientCheck->execute([':id' => $clientId]);
    $clientRow = $clientCheck->fetch(PDO::FETCH_ASSOC);
    if (!$clientRow) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.'];
    }

    $categoryCheck = $pdo->prepare('SELECT id FROM recurrent_service_categories WHERE id = :id LIMIT 1');
    $categoryCheck->execute([':id' => $categoryId]);
    if (!$categoryCheck->fetchColumn()) {
        return ['ok' => false, 'error' => 'La categoría indicada no existe.'];
    }

    $insert = $pdo->prepare('
        INSERT INTO recurrent_services (
            client_id,
            category_id,
            service_name,
            purchased_at,
            expires_at,
            renewal_days,
            price_amount,
            status,
            notes,
            created_by,
            created_at,
            updated_at
        ) VALUES (
            :client_id,
            :category_id,
            :service_name,
            :purchased_at,
            :expires_at,
            :renewal_days,
            :price_amount,
            :status,
            :notes,
            :created_by,
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP
        )
    ');
    $insert->execute([
        ':client_id' => $clientId,
        ':category_id' => $categoryId,
        ':service_name' => mb_substr($serviceName, 0, 180, 'UTF-8'),
        ':purchased_at' => $purchasedAt,
        ':expires_at' => $expiresAt,
        ':renewal_days' => $renewalDays,
        ':price_amount' => $priceAmount,
        ':status' => 'activo',
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 1200, 'UTF-8') : null,
        ':created_by' => $createdBy > 0 ? $createdBy : null,
    ]);
    $serviceId = (int) $pdo->lastInsertId();
    servicios_recurrentes_log_event($pdo, $serviceId, 'created', [
        'client_id' => $clientId,
        'category_id' => $categoryId,
        'service_name' => $serviceName,
        'purchased_at' => $purchasedAt,
        'expires_at' => $expiresAt,
        'renewal_days' => $renewalDays,
        'price_amount' => $priceAmount,
    ], $createdBy > 0 ? $createdBy : null);

    if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
        $gestor_modulos->do_hook('servicios_recurrentes.service.created', [
            'service_id' => $serviceId > 0 ? $serviceId : null,
            'client_id' => $clientId,
            'client_name' => (string) ($clientRow['name'] ?? ''),
            'service_name' => $serviceName,
            'expires_at' => $expiresAt,
            'created_by_user_id' => $createdBy > 0 ? $createdBy : null,
        ]);
    }

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error create_service: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el servicio.'];
}
