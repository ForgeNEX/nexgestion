<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../erp_logistica_compras/lib.php';

function erp_receipts_ensure_schema(PDO $pdo): void
{
    erp_purchases_ensure_schema($pdo);
    $sqlite = erp_catalog_is_sqlite($pdo);

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_receipts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                receipt_number TEXT NOT NULL UNIQUE,
                purchase_order_id INTEGER NOT NULL,
                supplier_id INTEGER NOT NULL,
                warehouse_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'posted',
                lines_count INTEGER NOT NULL DEFAULT 0,
                total_units NUMERIC NOT NULL DEFAULT 0,
                notes TEXT NULL,
                received_at TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE RESTRICT,
                FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_receipt_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                receipt_id INTEGER NOT NULL,
                purchase_order_line_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                sku TEXT NOT NULL,
                unit_code TEXT NOT NULL DEFAULT 'unit',
                unit_name TEXT NOT NULL DEFAULT 'Unidad',
                unit_symbol TEXT NOT NULL DEFAULT 'ud',
                quantity_precision INTEGER NOT NULL DEFAULT 2,
                quantity_received NUMERIC NOT NULL DEFAULT 0,
                unit_cost NUMERIC NOT NULL DEFAULT 0,
                line_total NUMERIC NOT NULL DEFAULT 0,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (receipt_id) REFERENCES erp_purchase_receipts(id) ON DELETE CASCADE,
                FOREIGN KEY (purchase_order_line_id) REFERENCES erp_purchase_order_lines(id) ON DELETE RESTRICT,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_receipts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                receipt_number VARCHAR(60) NOT NULL UNIQUE,
                purchase_order_id INT NOT NULL,
                supplier_id INT NOT NULL,
                warehouse_id INT NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'posted',
                lines_count INT NOT NULL DEFAULT 0,
                total_units DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                notes MEDIUMTEXT NULL,
                received_at DATETIME NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_purchase_receipts_order (purchase_order_id),
                INDEX idx_erp_purchase_receipts_supplier (supplier_id),
                INDEX idx_erp_purchase_receipts_warehouse (warehouse_id),
                CONSTRAINT fk_erp_purchase_receipts_order FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_purchase_receipts_supplier FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_purchase_receipts_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_receipt_lines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                receipt_id INT NOT NULL,
                purchase_order_line_id INT NOT NULL,
                product_id INT NOT NULL,
                product_name VARCHAR(190) NOT NULL,
                sku VARCHAR(120) NOT NULL,
                unit_code VARCHAR(40) NOT NULL DEFAULT 'unit',
                unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
                unit_symbol VARCHAR(40) NOT NULL DEFAULT 'ud',
                quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
                quantity_received DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_erp_purchase_receipt_lines_receipt (receipt_id),
                INDEX idx_erp_purchase_receipt_lines_order_line (purchase_order_line_id),
                CONSTRAINT fk_erp_purchase_receipt_lines_receipt FOREIGN KEY (receipt_id) REFERENCES erp_purchase_receipts(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_purchase_receipt_lines_order_line FOREIGN KEY (purchase_order_line_id) REFERENCES erp_purchase_order_lines(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_purchase_receipt_lines_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    $quantityColumns = $sqlite
        ? ['unit_code' => "TEXT NOT NULL DEFAULT 'unit'", 'unit_name' => "TEXT NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "TEXT NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'INTEGER NOT NULL DEFAULT 2']
        : ['unit_code' => "VARCHAR(40) NOT NULL DEFAULT 'unit'", 'unit_name' => "VARCHAR(120) NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "VARCHAR(40) NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'TINYINT UNSIGNED NOT NULL DEFAULT 2'];
    foreach ($quantityColumns as $column => $definition) {
        if (!erp_purchases_column_exists($pdo, 'erp_purchase_receipt_lines', $column)) {
            $pdo->exec("ALTER TABLE erp_purchase_receipt_lines ADD COLUMN {$column} {$definition}");
        }
    }
}

function erp_receipts_generate_number(PDO $pdo): string
{
    do {
        $number = 'RE-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $stmt = $pdo->prepare('SELECT id FROM erp_purchase_receipts WHERE receipt_number = ? LIMIT 1');
        $stmt->execute([$number]);
        $exists = $stmt->fetchColumn() !== false;
    } while ($exists);
    return $number;
}

function erp_receipts_fetch_receipts(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            r.*,
            o.order_number,
            s.name AS supplier_name,
            s.supplier_code,
            w.name AS warehouse_name
        FROM erp_purchase_receipts r
        INNER JOIN erp_purchase_orders o ON o.id = r.purchase_order_id
        INNER JOIN erp_suppliers s ON s.id = r.supplier_id
        INNER JOIN erp_warehouses w ON w.id = r.warehouse_id
        ORDER BY COALESCE(r.received_at, r.created_at) DESC, r.id DESC
    ");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_receipts_fetch_receipt_by_id(PDO $pdo, int $receiptId): ?array
{
    if ($receiptId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT
            r.*,
            o.order_number,
            s.name AS supplier_name,
            s.supplier_code,
            w.name AS warehouse_name,
            w.code AS warehouse_code
        FROM erp_purchase_receipts r
        INNER JOIN erp_purchase_orders o ON o.id = r.purchase_order_id
        INNER JOIN erp_suppliers s ON s.id = r.supplier_id
        INNER JOIN erp_warehouses w ON w.id = r.warehouse_id
        WHERE r.id = ?
        LIMIT 1
    ");
    $stmt->execute([$receiptId]);
    $receipt = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$receipt) {
        return null;
    }

    $stmtLines = $pdo->prepare("
        SELECT
            rl.*
        FROM erp_purchase_receipt_lines rl
        WHERE rl.receipt_id = ?
        ORDER BY rl.id ASC
    ");
    $stmtLines->execute([$receiptId]);
    $receipt['lines'] = $stmtLines->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return $receipt;
}

function erp_receipts_fetch_receivable_orders(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            o.id,
            o.order_number,
            o.status,
            o.expected_at,
            o.created_at,
            s.name AS supplier_name,
            s.supplier_code,
            w.name AS warehouse_name,
            COUNT(l.id) AS lines_count,
            COALESCE(SUM(CASE WHEN l.quantity_received > 0 THEN 1 ELSE 0 END), 0) AS received_lines_count,
            COALESCE(SUM(CASE WHEN l.quantity_received + 0.00001 >= l.quantity_ordered THEN 1 ELSE 0 END), 0) AS completed_lines_count
        FROM erp_purchase_orders o
        INNER JOIN erp_suppliers s ON s.id = o.supplier_id
        INNER JOIN erp_warehouses w ON w.id = o.warehouse_id
        INNER JOIN erp_purchase_order_lines l ON l.purchase_order_id = o.id
        WHERE o.status IN ('sent', 'partial')
          AND l.quantity_received + 0.00001 < l.quantity_ordered
        GROUP BY o.id
        ORDER BY COALESCE(o.expected_at, o.created_at) ASC, o.id DESC
    ");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_receipts_create_from_purchase_order(PDO $pdo, int $purchaseOrderId, array $lineQuantities, ?string $receivedAt, ?string $notes, int $currentUserId): array
{
    $order = erp_purchases_fetch_order_by_id($pdo, $purchaseOrderId);
    if (!$order) {
        throw new RuntimeException('El pedido de compra no existe.');
    }
    if (in_array((string) ($order['status'] ?? ''), ['cancelled', 'received'], true)) {
        throw new RuntimeException('El pedido ya no admite nuevas recepciones.');
    }

    $receiptNumber = erp_receipts_generate_number($pdo);
    $receiptAt = ($receivedAt && trim($receivedAt) !== '') ? trim($receivedAt) : date('Y-m-d H:i:s');
    $notes = ($notes && trim($notes) !== '') ? trim($notes) : null;

    $preparedLines = [];
    $totalUnits = 0.0;
    foreach (($order['lines'] ?? []) as $line) {
        $lineId = (int) ($line['id'] ?? 0);
        $receiveQty = erp_catalog_normalize_quantity(
            $lineQuantities[$lineId] ?? 0,
            (int) ($line['quantity_precision'] ?? 2),
            true
        );
        if ($receiveQty <= 0) {
            continue;
        }
        $ordered = (float) ($line['quantity_ordered'] ?? 0);
        $already = (float) ($line['quantity_received'] ?? 0);
        $remaining = $ordered - $already;
        if ($remaining <= 0) {
            continue;
        }
        if ($receiveQty - $remaining > 0.00001) {
            throw new RuntimeException('La cantidad de una línea supera lo pendiente por recibir.');
        }
        $preparedLines[] = [
            'line_id' => $lineId,
            'product_id' => (int) ($line['product_id'] ?? 0),
            'product_name' => (string) ($line['product_name'] ?? ''),
            'sku' => (string) ($line['sku'] ?? ''),
            'unit_code' => (string) ($line['unit_code'] ?? 'unit'),
            'unit_name' => (string) ($line['unit_name'] ?? 'Unidad'),
            'unit_symbol' => (string) ($line['unit_symbol'] ?? 'ud'),
            'quantity_precision' => (int) ($line['quantity_precision'] ?? 2),
            'quantity' => $receiveQty,
            'unit_cost' => (float) ($line['unit_cost'] ?? 0),
            'line_total' => $receiveQty * (float) ($line['unit_cost'] ?? 0),
        ];
        $totalUnits += $receiveQty;
    }

    if ($preparedLines === []) {
        throw new InvalidArgumentException('Debes indicar al menos una línea con cantidad a recibir.');
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO erp_purchase_receipts (
                receipt_number, purchase_order_id, supplier_id, warehouse_id, status, lines_count, total_units, notes, received_at, created_by_user_id
            )
            VALUES (?, ?, ?, ?, 'posted', ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $receiptNumber,
            (int) $order['id'],
            (int) $order['supplier_id'],
            (int) $order['warehouse_id'],
            count($preparedLines),
            round($totalUnits, 4),
            $notes,
            $receiptAt,
            $currentUserId > 0 ? $currentUserId : null,
        ]);
        $receiptId = (int) $pdo->lastInsertId();

        $stmtLine = $pdo->prepare("
            INSERT INTO erp_purchase_receipt_lines (
                receipt_id, purchase_order_line_id, product_id, product_name, sku, unit_code, unit_name, unit_symbol, quantity_precision, quantity_received, unit_cost, line_total
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($preparedLines as $line) {
            $stmtLine->execute([
                $receiptId,
                $line['line_id'],
                $line['product_id'],
                $line['product_name'],
                $line['sku'],
                $line['unit_code'],
                $line['unit_name'],
                $line['unit_symbol'],
                $line['quantity_precision'],
                $line['quantity'],
                $line['unit_cost'],
                $line['line_total'],
            ]);
            erp_purchases_receive_line($pdo, $line['line_id'], $line['quantity'], $currentUserId);
        }

        if ($ownsTransaction) {
            $pdo->commit();
        }
        return [
            'receipt_id' => $receiptId,
            'receipt_number' => $receiptNumber,
        ];
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function erp_receipts_fetch_dashboard_snapshot(PDO $pdo): array
{
    $summary = [
        'receipts_7d' => 0,
        'lines_7d' => 0,
        'receipts_today' => 0,
        'orders_waiting' => 0,
    ];

    $dateExprToday = erp_catalog_is_sqlite($pdo) ? "date('now')" : "CURDATE()";
    $dateExpr7d = erp_catalog_is_sqlite($pdo) ? "datetime('now','-7 day')" : "DATE_SUB(NOW(), INTERVAL 7 DAY)";

    $stmt = $pdo->query("
        SELECT
            (SELECT COUNT(*) FROM erp_purchase_receipts WHERE created_at >= $dateExpr7d) AS receipts_7d,
            (SELECT COALESCE(SUM(lines_count),0) FROM erp_purchase_receipts WHERE created_at >= $dateExpr7d) AS lines_7d,
            (SELECT COUNT(*) FROM erp_purchase_receipts WHERE date(created_at) = $dateExprToday) AS receipts_today,
            (SELECT COUNT(*) FROM erp_purchase_orders WHERE status IN ('sent','partial')) AS orders_waiting
    ");
    if ($stmt) {
        $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: $summary;
    }

    return ['summary' => $summary];
}
