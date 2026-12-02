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
$guard = gastos_action_bootstrap(__FILE__, ['gastos_panel.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$transactionId = (int) ($_POST['transaction_id'] ?? 0);
if ($transactionId <= 0) {
    return ['ok' => false, 'error' => 'Debes indicar el movimiento a eliminar.'];
}

try {
    $txStmt = $pdo->prepare('
        SELECT id, account_id, destination_account_id
        FROM expenses_transactions
        WHERE id = :id
        LIMIT 1
    ');
    $txStmt->execute([':id' => $transactionId]);
    $tx = $txStmt->fetch(PDO::FETCH_ASSOC);
    if (!$tx) {
        return ['ok' => false, 'error' => 'El movimiento no existe.'];
    }

    $fileStmt = $pdo->prepare('
        SELECT id, storage_path
        FROM expenses_transaction_files
        WHERE transaction_id = :transaction_id
    ');
    $fileStmt->execute([':transaction_id' => $transactionId]);
    $files = $fileStmt->fetchAll(PDO::FETCH_ASSOC);

    $started = false;
    if (!$pdo->inTransaction()) {
        $started = $pdo->beginTransaction();
    }

    $deleteFiles = $pdo->prepare('DELETE FROM expenses_transaction_files WHERE transaction_id = :transaction_id');
    $deleteFiles->execute([':transaction_id' => $transactionId]);

    $deleteTx = $pdo->prepare('DELETE FROM expenses_transactions WHERE id = :id');
    $deleteTx->execute([':id' => $transactionId]);

    gastos_recalculate_balances($pdo, [
        (int) ($tx['account_id'] ?? 0),
        (int) ($tx['destination_account_id'] ?? 0),
    ]);

    if ($started && $pdo->inTransaction()) {
        $pdo->commit();
    }

    foreach ($files as $row) {
        gastos_safe_unlink((string) ($row['storage_path'] ?? ''));
    }

    return ['ok' => true];
} catch (Throwable $e) {
    if (isset($started) && $started && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error gastos delete_transaction: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el movimiento.'];
}
