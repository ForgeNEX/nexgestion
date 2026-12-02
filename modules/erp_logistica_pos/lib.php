<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../erp_logistica_ventas/lib.php';
require_once __DIR__ . '/../erp_logistica_almacenes/lib.php';

function erp_pos_ensure_schema(PDO $pdo): void
{
    erp_sales_ensure_schema($pdo);
    erp_warehouse_ensure_schema($pdo);
    if (erp_catalog_is_sqlite($pdo)) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS erp_pos_cash_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, session_code TEXT NOT NULL UNIQUE, warehouse_id INTEGER NOT NULL, opened_by_user_id INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'open', opening_cash NUMERIC NOT NULL DEFAULT 0, expected_cash NUMERIC NULL, counted_cash NUMERIC NULL, cash_difference NUMERIC NULL, notes TEXT NULL, opened_at TEXT NULL DEFAULT CURRENT_TIMESTAMP, closed_at TEXT NULL, closed_by_user_id INTEGER NULL, created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS erp_pos_payments (id INTEGER PRIMARY KEY AUTOINCREMENT, cash_session_id INTEGER NOT NULL, order_id INTEGER NOT NULL UNIQUE, payment_method TEXT NOT NULL DEFAULT 'cash', amount NUMERIC NOT NULL DEFAULT 0, created_by_user_id INTEGER NULL, created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP)");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS erp_pos_cash_sessions (id INT AUTO_INCREMENT PRIMARY KEY, session_code VARCHAR(60) NOT NULL UNIQUE, warehouse_id INT NOT NULL, opened_by_user_id INT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'open', opening_cash DECIMAL(12,2) NOT NULL DEFAULT 0, expected_cash DECIMAL(12,2) NULL, counted_cash DECIMAL(12,2) NULL, cash_difference DECIMAL(12,2) NULL, notes MEDIUMTEXT NULL, opened_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP, closed_at DATETIME NULL, closed_by_user_id INT NULL, created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_erp_pos_cash_open (warehouse_id, opened_by_user_id, status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS erp_pos_payments (id INT AUTO_INCREMENT PRIMARY KEY, cash_session_id INT NOT NULL, order_id INT NOT NULL UNIQUE, payment_method VARCHAR(30) NOT NULL DEFAULT 'cash', amount DECIMAL(12,2) NOT NULL DEFAULT 0, created_by_user_id INT NULL, created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_erp_pos_payment_session (cash_session_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

function erp_pos_payment_method_options(): array
{
    return ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'transfer' => 'Transferencia', 'other' => 'Otro'];
}

function erp_pos_next_cash_session_code(PDO $pdo): string
{
    $prefix = 'CAJ-' . date('Ymd') . '-';
    $stmt = $pdo->prepare('SELECT session_code FROM erp_pos_cash_sessions WHERE session_code LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) ($stmt->fetchColumn() ?: '');
    $sequence = preg_match('/-(\d+)$/', $last, $matches) ? ((int) $matches[1] + 1) : 1;
    return $prefix . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
}

function erp_pos_fetch_open_cash_session(PDO $pdo, int $warehouseId, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM erp_pos_cash_sessions WHERE warehouse_id = ? AND opened_by_user_id = ? AND status = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$warehouseId, $userId, 'open']);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function erp_pos_fetch_cash_sessions(PDO $pdo, int $limit = 30): array
{
    $limit = max(1, min(100, $limit));
    $stmt = $pdo->query("SELECT s.*, w.name AS warehouse_name, COALESCE(SUM(CASE WHEN p.payment_method = 'cash' THEN p.amount ELSE 0 END), 0) AS cash_sales, COALESCE(SUM(p.amount), 0) AS sales_total, COUNT(p.id) AS sales_count FROM erp_pos_cash_sessions s INNER JOIN erp_warehouses w ON w.id = s.warehouse_id LEFT JOIN erp_pos_payments p ON p.cash_session_id = s.id GROUP BY s.id ORDER BY s.opened_at DESC, s.id DESC LIMIT {$limit}");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_pos_open_cash_session(PDO $pdo, int $warehouseId, int $userId, float $openingCash, string $notes = ''): array
{
    if ($warehouseId <= 0 || $userId <= 0 || $openingCash < 0) {
        throw new InvalidArgumentException('Almacén, responsable y fondo inicial válido son obligatorios.');
    }
    if (erp_pos_fetch_open_cash_session($pdo, $warehouseId, $userId)) {
        throw new RuntimeException('Ya hay una caja abierta para este almacén y usuario.');
    }
    $code = erp_pos_next_cash_session_code($pdo);
    $stmt = $pdo->prepare('INSERT INTO erp_pos_cash_sessions (session_code, warehouse_id, opened_by_user_id, opening_cash, notes) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$code, $warehouseId, $userId, $openingCash, $notes !== '' ? $notes : null]);
    return ['id' => (int) $pdo->lastInsertId(), 'session_code' => $code];
}

function erp_pos_close_cash_session(PDO $pdo, int $sessionId, int $userId, float $countedCash, string $notes = ''): array
{
    if ($sessionId <= 0 || $countedCash < 0) {
        throw new InvalidArgumentException('Caja y efectivo contado válidos son obligatorios.');
    }
    $stmt = $pdo->prepare('SELECT * FROM erp_pos_cash_sessions WHERE id = ? AND status = ? LIMIT 1');
    $stmt->execute([$sessionId, 'open']);
    $session = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$session) {
        throw new RuntimeException('La caja ya está cerrada o no existe.');
    }
    if ($userId > 0 && (int) $session['opened_by_user_id'] !== $userId) {
        throw new RuntimeException('Solo la persona que abrió la caja puede cerrarla.');
    }
    $cash = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM erp_pos_payments WHERE cash_session_id = ? AND payment_method = 'cash'");
    $cash->execute([$sessionId]);
    $expected = (float) $session['opening_cash'] + (float) ($cash->fetchColumn() ?: 0);
    $difference = $countedCash - $expected;
    $update = $pdo->prepare("UPDATE erp_pos_cash_sessions SET status = 'closed', expected_cash = ?, counted_cash = ?, cash_difference = ?, notes = ?, closed_at = CURRENT_TIMESTAMP, closed_by_user_id = ? WHERE id = ?");
    $update->execute([$expected, $countedCash, $difference, $notes !== '' ? $notes : ($session['notes'] ?: null), $userId > 0 ? $userId : null, $sessionId]);
    return ['session_code' => (string) $session['session_code'], 'expected_cash' => $expected, 'cash_difference' => $difference];
}

function erp_pos_fetch_recent_sales(PDO $pdo, int $limit = 12): array
{
    $limit = max(1, min(50, $limit));
    $stmt = $pdo->query("
        SELECT
            o.*,
            c.name AS client_name,
            w.name AS warehouse_name,
            COUNT(l.id) AS lines_count
        FROM erp_sales_orders o
        LEFT JOIN clients c ON c.id = o.client_id
        LEFT JOIN erp_warehouses w ON w.id = o.warehouse_id
        LEFT JOIN erp_sales_order_lines l ON l.order_id = o.id
        WHERE o.notes LIKE '[TPV]%' OR o.notes LIKE '[KIOSKO]%'
        GROUP BY o.id
        ORDER BY o.created_at DESC, o.id DESC
        LIMIT {$limit}
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_pos_create_sale(PDO $pdo, int $clientId, array $lines, int $warehouseId, string $channel, string $notes = '', int $userId = 0, string $paymentMethod = 'cash'): array
{
    $channel = strtoupper(trim($channel));
    if (!in_array($channel, ['TPV', 'KIOSKO'], true)) {
        $channel = 'TPV';
    }

    if ($warehouseId <= 0) {
        throw new InvalidArgumentException('El almacén es obligatorio para registrar la venta.');
    }
    if (!array_key_exists($paymentMethod, erp_pos_payment_method_options())) {
        throw new InvalidArgumentException('El medio de pago no es válido.');
    }
    $cashSession = erp_pos_fetch_open_cash_session($pdo, $warehouseId, $userId);
    if (!$cashSession) {
        throw new RuntimeException('Abre una caja para este almacén antes de registrar ventas TPV o kiosko.');
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $fullNotes = '[' . $channel . ']';
        if ($notes !== '') {
            $fullNotes .= ' ' . $notes;
        }

        $sale = erp_sales_create_order($pdo, $clientId, $lines, 'confirmed', $fullNotes, $warehouseId, $userId);
        $sale['order'] = erp_sales_complete_counter_sale($pdo, (int) ($sale['order_id'] ?? 0), $userId);
        $payment = $pdo->prepare('INSERT INTO erp_pos_payments (cash_session_id, order_id, payment_method, amount, created_by_user_id) VALUES (?, ?, ?, ?, ?)');
        $payment->execute([(int) $cashSession['id'], (int) $sale['order_id'], $paymentMethod, (float) ($sale['total_amount'] ?? 0), $userId > 0 ? $userId : null]);
        $sale['cash_session_code'] = (string) $cashSession['session_code'];

        if ($ownsTransaction) {
            $pdo->commit();
        }
        return $sale;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
