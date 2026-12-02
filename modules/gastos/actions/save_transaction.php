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
$guard = gastos_action_bootstrap(__FILE__, ['gastos_panel.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$transactionId = (int) ($_POST['transaction_id'] ?? 0);
$accountId = (int) ($_POST['account_id'] ?? 0);
$destinationAccountId = (int) ($_POST['destination_account_id'] ?? 0);
$categoryId = (int) ($_POST['category_id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$type = strtolower(trim((string) ($_POST['type'] ?? 'gasto')));
$amount = gastos_amount((string) ($_POST['amount'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$transactionDate = trim((string) ($_POST['transaction_date'] ?? date('Y-m-d')));
$transactionTime = trim((string) ($_POST['transaction_time'] ?? ''));
$referenceCode = trim((string) ($_POST['reference_code'] ?? ''));
$createdBy = gastos_current_user_id();

if ($accountId <= 0) {
    return ['ok' => false, 'error' => 'Debes indicar la cuenta origen.'];
}
if (!in_array($type, ['ingreso', 'gasto', 'transferencia'], true)) {
    return ['ok' => false, 'error' => 'Tipo de movimiento no valido.'];
}
if ($amount === null) {
    return ['ok' => false, 'error' => 'El importe no es valido.'];
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $transactionDate)) {
    return ['ok' => false, 'error' => 'La fecha del movimiento no es valida.'];
}
if ($transactionTime !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $transactionTime)) {
    return ['ok' => false, 'error' => 'La hora del movimiento no es valida.'];
}
if ($type === 'transferencia') {
    if ($destinationAccountId <= 0) {
        return ['ok' => false, 'error' => 'Debes indicar una cuenta destino para transferencias.'];
    }
    if ($destinationAccountId === $accountId) {
        return ['ok' => false, 'error' => 'La cuenta origen y destino no pueden ser la misma.'];
    }
    $categoryId = 0;
} else {
    $destinationAccountId = 0;
}

try {
    if (!gastos_account_exists($pdo, $accountId)) {
        return ['ok' => false, 'error' => 'La cuenta origen no existe.'];
    }
    if ($destinationAccountId > 0 && !gastos_account_exists($pdo, $destinationAccountId)) {
        return ['ok' => false, 'error' => 'La cuenta destino no existe.'];
    }
    if ($categoryId > 0 && !gastos_category_exists($pdo, $categoryId)) {
        return ['ok' => false, 'error' => 'La categoria indicada no existe.'];
    }
    if ($clientId > 0 && !gastos_client_exists($pdo, $clientId)) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.'];
    }

    $oldAccounts = [];
    if ($transactionId > 0) {
        $existingStmt = $pdo->prepare('
            SELECT id, account_id, destination_account_id
            FROM expenses_transactions
            WHERE id = :id
            LIMIT 1
        ');
        $existingStmt->execute([':id' => $transactionId]);
        $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            return ['ok' => false, 'error' => 'El movimiento no existe.'];
        }
        $oldAccounts[] = (int) ($existing['account_id'] ?? 0);
        $oldAccounts[] = (int) ($existing['destination_account_id'] ?? 0);
    }

    $started = false;
    if (!$pdo->inTransaction()) {
        $started = $pdo->beginTransaction();
    }

    if ($transactionId > 0) {
        $update = $pdo->prepare('
            UPDATE expenses_transactions
            SET account_id = :account_id,
                destination_account_id = :destination_account_id,
                category_id = :category_id,
                client_id = :client_id,
                type = :type,
                amount = :amount,
                description = :description,
                notes = :notes,
                transaction_date = :transaction_date,
                transaction_time = :transaction_time,
                reference_code = :reference_code,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = :id
        ');
        $update->execute([
            ':account_id' => $accountId,
            ':destination_account_id' => $destinationAccountId > 0 ? $destinationAccountId : null,
            ':category_id' => $categoryId > 0 ? $categoryId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':type' => $type,
            ':amount' => $amount,
            ':description' => $description !== '' ? mb_substr($description, 0, 255, 'UTF-8') : null,
            ':notes' => $notes !== '' ? mb_substr($notes, 0, 4000, 'UTF-8') : null,
            ':transaction_date' => $transactionDate,
            ':transaction_time' => $transactionTime !== '' ? $transactionTime : null,
            ':reference_code' => $referenceCode !== '' ? mb_substr($referenceCode, 0, 80, 'UTF-8') : null,
            ':id' => $transactionId,
        ]);
    } else {
        $insert = $pdo->prepare('
            INSERT INTO expenses_transactions (
                account_id,
                destination_account_id,
                category_id,
                client_id,
                type,
                amount,
                description,
                notes,
                transaction_date,
                transaction_time,
                reference_code,
                created_by,
                created_at,
                updated_at
            ) VALUES (
                :account_id,
                :destination_account_id,
                :category_id,
                :client_id,
                :type,
                :amount,
                :description,
                :notes,
                :transaction_date,
                :transaction_time,
                :reference_code,
                :created_by,
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            )
        ');
        $insert->execute([
            ':account_id' => $accountId,
            ':destination_account_id' => $destinationAccountId > 0 ? $destinationAccountId : null,
            ':category_id' => $categoryId > 0 ? $categoryId : null,
            ':client_id' => $clientId > 0 ? $clientId : null,
            ':type' => $type,
            ':amount' => $amount,
            ':description' => $description !== '' ? mb_substr($description, 0, 255, 'UTF-8') : null,
            ':notes' => $notes !== '' ? mb_substr($notes, 0, 4000, 'UTF-8') : null,
            ':transaction_date' => $transactionDate,
            ':transaction_time' => $transactionTime !== '' ? $transactionTime : null,
            ':reference_code' => $referenceCode !== '' ? mb_substr($referenceCode, 0, 80, 'UTF-8') : null,
            ':created_by' => $createdBy,
        ]);
    }

    $accountsToRecalc = array_merge($oldAccounts, [$accountId, $destinationAccountId]);
    gastos_recalculate_balances($pdo, $accountsToRecalc);

    if ($started && $pdo->inTransaction()) {
        $pdo->commit();
    }

    return ['ok' => true];
} catch (Throwable $e) {
    if (isset($started) && $started && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error gastos save_transaction: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el movimiento.'];
}
