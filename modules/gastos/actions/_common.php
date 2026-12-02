<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */


/**
 * Helpers internos del modulo gastos.
 */

function gastos_current_user_id(): ?int
{
    if (isset($GLOBALS['current_user_id']) && (int) $GLOBALS['current_user_id'] > 0) {
        return (int) $GLOBALS['current_user_id'];
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $sessionUserId = (int) ($_SESSION['user_id'] ?? 0);
    return $sessionUserId > 0 ? $sessionUserId : null;
}

function gastos_is_sqlite(PDO $pdo): bool
{
    return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

function gastos_amount(string $raw): ?float
{
    $normalized = str_replace(',', '.', trim($raw));
    if ($normalized === '' || !is_numeric($normalized)) {
        return null;
    }
    $amount = (float) $normalized;
    if (!is_finite($amount) || $amount <= 0) {
        return null;
    }
    return round($amount, 2);
}

function gastos_transaction_exists(PDO $pdo, int $transactionId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM expenses_transactions WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $transactionId]);
    return $stmt->fetchColumn() !== false;
}

function gastos_account_exists(PDO $pdo, int $accountId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM expenses_accounts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $accountId]);
    return $stmt->fetchColumn() !== false;
}

function gastos_category_exists(PDO $pdo, int $categoryId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM expenses_categories WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $categoryId]);
    return $stmt->fetchColumn() !== false;
}

function gastos_client_exists(PDO $pdo, int $clientId): bool
{
    $stmt = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $clientId]);
    return $stmt->fetchColumn() !== false;
}

function gastos_recalculate_balances(PDO $pdo, array $accountIds): void
{
    $accountIds = array_values(array_unique(array_filter(array_map('intval', $accountIds), static function (int $id): bool {
        return $id > 0;
    })));

    if ($accountIds === []) {
        return;
    }

    $sumSql = '
        SELECT
            COALESCE(SUM(CASE
                WHEN t.type = \'ingreso\' AND t.account_id = :account_id_1 THEN t.amount
                WHEN t.type = \'gasto\' AND t.account_id = :account_id_2 THEN -t.amount
                WHEN t.type = \'transferencia\' AND t.account_id = :account_id_3 THEN -t.amount
                WHEN t.type = \'transferencia\' AND t.destination_account_id = :account_id_4 THEN t.amount
                ELSE 0
            END), 0)
        FROM expenses_transactions t
        WHERE t.account_id = :account_id_5 OR t.destination_account_id = :account_id_6
    ';
    $sumStmt = $pdo->prepare($sumSql);

    $updateSql = '
        UPDATE expenses_accounts
        SET current_balance = opening_balance + :delta,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :account_id
    ';
    $updateStmt = $pdo->prepare($updateSql);

    foreach ($accountIds as $accountId) {
        $sumStmt->execute([
            ':account_id_1' => $accountId,
            ':account_id_2' => $accountId,
            ':account_id_3' => $accountId,
            ':account_id_4' => $accountId,
            ':account_id_5' => $accountId,
            ':account_id_6' => $accountId,
        ]);
        $delta = (float) $sumStmt->fetchColumn();

        $updateStmt->execute([
            ':delta' => $delta,
            ':account_id' => $accountId,
        ]);
    }
}

function gastos_storage_base(): string
{
    return app_module_upload_dir('gastos', 'transactions');
}

function gastos_ensure_storage_dir(): string
{
    $dir = app_module_upload_dir('gastos', 'transactions');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function gastos_safe_unlink(?string $relativePath): void
{
    if (!is_string($relativePath) || trim($relativePath) === '') {
        return;
    }

    $projectRoot = realpath(__DIR__ . '/../../..');
    if ($projectRoot === false) {
        return;
    }

    $candidate = $projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath);
    $candidateReal = realpath($candidate);
    if ($candidateReal === false) {
        return;
    }

    if (strpos($candidateReal, $projectRoot) !== 0 || !is_file($candidateReal)) {
        return;
    }

    @unlink($candidateReal);
}
