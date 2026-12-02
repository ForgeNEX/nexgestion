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
$guard = gastos_action_bootstrap(__FILE__, ['gastos_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$accountId = (int) ($_POST['account_id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$type = strtolower(trim((string) ($_POST['type'] ?? 'bank')));
$currency = strtoupper(trim((string) ($_POST['currency'] ?? 'EUR')));
$openingRaw = (string) ($_POST['opening_balance'] ?? '0');
$color = trim((string) ($_POST['color'] ?? '#3B82F6'));
$icon = trim((string) ($_POST['icon'] ?? 'wallet'));
$sortOrder = (int) ($_POST['sort_order'] ?? 100);
$isActive = isset($_POST['is_active']) ? ((int) $_POST['is_active'] === 1 ? 1 : 0) : 1;
$createdBy = gastos_current_user_id();

if ($name === '') {
    return ['ok' => false, 'error' => 'El nombre de la cuenta es obligatorio.'];
}

$allowedTypes = ['bank', 'cash', 'card', 'savings', 'investment', 'other'];
if (!in_array($type, $allowedTypes, true)) {
    $type = 'bank';
}

if (!preg_match('/^[A-Z]{3,8}$/', $currency)) {
    return ['ok' => false, 'error' => 'La moneda no tiene un formato valido.'];
}

$openingBalance = gastos_amount($openingRaw);
if ($openingBalance === null) {
    $openingBalance = 0.0;
}

if ($color === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
    $color = '#3B82F6';
}
if ($icon === '') {
    $icon = 'wallet';
}

try {
    if ($accountId > 0) {
        if (!gastos_account_exists($pdo, $accountId)) {
            return ['ok' => false, 'error' => 'La cuenta indicada no existe.'];
        }

        $update = $pdo->prepare('
            UPDATE expenses_accounts
            SET name = :name,
                type = :type,
                currency = :currency,
                opening_balance = :opening_balance,
                color = :color,
                icon = :icon,
                is_active = :is_active,
                sort_order = :sort_order,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':name' => mb_substr($name, 0, 120, 'UTF-8'),
            ':type' => $type,
            ':currency' => $currency,
            ':opening_balance' => $openingBalance,
            ':color' => $color,
            ':icon' => mb_substr($icon, 0, 40, 'UTF-8'),
            ':is_active' => $isActive,
            ':sort_order' => $sortOrder,
            ':id' => $accountId,
        ]);

        gastos_recalculate_balances($pdo, [$accountId]);
        return ['ok' => true];
    }

    $insert = $pdo->prepare('
        INSERT INTO expenses_accounts (
            name,
            type,
            currency,
            opening_balance,
            current_balance,
            color,
            icon,
            is_active,
            sort_order,
            created_by,
            created_at,
            updated_at
        ) VALUES (
            :name,
            :type,
            :currency,
            :opening_balance,
            :current_balance,
            :color,
            :icon,
            :is_active,
            :sort_order,
            :created_by,
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP
        )
    ');
    $insert->execute([
        ':name' => mb_substr($name, 0, 120, 'UTF-8'),
        ':type' => $type,
        ':currency' => $currency,
        ':opening_balance' => $openingBalance,
        ':current_balance' => $openingBalance,
        ':color' => $color,
        ':icon' => mb_substr($icon, 0, 40, 'UTF-8'),
        ':is_active' => $isActive,
        ':sort_order' => $sortOrder,
        ':created_by' => $createdBy,
    ]);

    return ['ok' => true];
} catch (Throwable $e) {
    error_log('Error gastos save_account: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la cuenta.'];
}
