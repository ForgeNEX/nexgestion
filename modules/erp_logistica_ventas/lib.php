<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../erp_logistica_catalogo/lib.php';
require_once __DIR__ . '/../erp_logistica_almacenes/lib.php';

function erp_sales_table_exists(PDO $pdo, string $table): bool
{
    $table = trim($table);
    if ($table === '') {
        return false;
    }

    if (erp_catalog_is_sqlite($pdo)) {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
        $stmt->execute([$table]);
        return $stmt->fetchColumn() !== false;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
    $stmt->execute([$table]);
    return $stmt->fetchColumn() !== false;
}

function erp_sales_column_exists(PDO $pdo, string $table, string $column): bool
{
    if (!erp_sales_table_exists($pdo, $table)) {
        return false;
    }

    if (erp_catalog_is_sqlite($pdo)) {
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        $columns = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($columns as $info) {
            if ((string) ($info['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    $stmt->execute([$table, $column]);
    return $stmt->fetchColumn() !== false;
}

function erp_sales_quantity_snapshot(array $context): array
{
    return [
        'unit_code' => (string) ($context['unit_code'] ?? 'unit'),
        'unit_name' => (string) ($context['unit_name'] ?? 'Unidad'),
        'unit_symbol' => (string) ($context['unit_symbol'] ?? 'ud'),
        'quantity_precision' => (int) ($context['quantity_precision'] ?? 2),
    ];
}

function erp_sales_normalize_snapshot_quantity(mixed $value, int $precision, bool $allowZero = false): float
{
    return erp_catalog_normalize_quantity($value, $precision, $allowZero);
}

function erp_sales_ensure_schema(PDO $pdo): void
{
    erp_catalog_ensure_schema($pdo);
    erp_warehouse_ensure_schema($pdo);
    $sqlite = erp_catalog_is_sqlite($pdo);

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_number TEXT NOT NULL UNIQUE,
                client_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'draft',
                currency_code TEXT NOT NULL DEFAULT 'EUR',
                subtotal NUMERIC NOT NULL DEFAULT 0,
                total_tax NUMERIC NOT NULL DEFAULT 0,
                total_amount NUMERIC NOT NULL DEFAULT 0,
                notes TEXT NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_order_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                sku TEXT NOT NULL,
                unit_code TEXT NOT NULL DEFAULT 'unit',
                unit_name TEXT NOT NULL DEFAULT 'Unidad',
                unit_symbol TEXT NOT NULL DEFAULT 'ud',
                quantity_precision INTEGER NOT NULL DEFAULT 2,
                is_stock_managed INTEGER NOT NULL DEFAULT 1,
                quantity NUMERIC NOT NULL DEFAULT 1,
                unit_price NUMERIC NOT NULL DEFAULT 0,
                tax_percent NUMERIC NOT NULL DEFAULT 21,
                line_total NUMERIC NOT NULL DEFAULT 0,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_returns (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                return_number TEXT NOT NULL UNIQUE,
                order_id INTEGER NOT NULL,
                client_id INTEGER NOT NULL,
                warehouse_id INTEGER NULL,
                status TEXT NOT NULL DEFAULT 'requested',
                reason_code TEXT NOT NULL DEFAULT 'general',
                total_amount NUMERIC NOT NULL DEFAULT 0,
                notes TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_return_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                return_id INTEGER NOT NULL,
                order_line_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                sku TEXT NOT NULL,
                unit_code TEXT NOT NULL DEFAULT 'unit',
                unit_name TEXT NOT NULL DEFAULT 'Unidad',
                unit_symbol TEXT NOT NULL DEFAULT 'ud',
                quantity_precision INTEGER NOT NULL DEFAULT 2,
                quantity NUMERIC NOT NULL DEFAULT 1,
                unit_price NUMERIC NOT NULL DEFAULT 0,
                line_total NUMERIC NOT NULL DEFAULT 0,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (return_id) REFERENCES erp_sales_returns(id) ON DELETE CASCADE,
                FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE RESTRICT,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_customer_loyalty_accounts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id INTEGER NOT NULL UNIQUE,
                points_balance INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_customer_loyalty_movements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                account_id INTEGER NOT NULL,
                client_id INTEGER NOT NULL,
                order_id INTEGER NULL,
                return_id INTEGER NULL,
                movement_type TEXT NOT NULL DEFAULT 'adjustment',
                points_delta INTEGER NOT NULL DEFAULT 0,
                notes TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (account_id) REFERENCES erp_customer_loyalty_accounts(id) ON DELETE CASCADE
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_number VARCHAR(60) NOT NULL UNIQUE,
                client_id INT NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'draft',
                currency_code VARCHAR(10) NOT NULL DEFAULT 'EUR',
                subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                total_tax DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                notes MEDIUMTEXT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_sales_orders_client (client_id),
                INDEX idx_erp_sales_orders_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_order_lines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                product_id INT NOT NULL,
                product_name VARCHAR(190) NOT NULL,
                sku VARCHAR(120) NOT NULL,
                unit_code VARCHAR(40) NOT NULL DEFAULT 'unit',
                unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
                unit_symbol VARCHAR(40) NOT NULL DEFAULT 'ud',
                quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
                is_stock_managed TINYINT(1) NOT NULL DEFAULT 1,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
                unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                tax_percent DECIMAL(7,3) NOT NULL DEFAULT 21.000,
                line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_sales_line_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_sales_line_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_returns (
                id INT AUTO_INCREMENT PRIMARY KEY,
                return_number VARCHAR(60) NOT NULL UNIQUE,
                order_id INT NOT NULL,
                client_id INT NOT NULL,
                warehouse_id INT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'requested',
                reason_code VARCHAR(80) NOT NULL DEFAULT 'general',
                total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                notes MEDIUMTEXT NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_sales_returns_order (order_id),
                INDEX idx_erp_sales_returns_client (client_id),
                INDEX idx_erp_sales_returns_status (status),
                CONSTRAINT fk_erp_sales_return_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_return_lines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                return_id INT NOT NULL,
                order_line_id INT NOT NULL,
                product_id INT NOT NULL,
                product_name VARCHAR(190) NOT NULL,
                sku VARCHAR(120) NOT NULL,
                unit_code VARCHAR(40) NOT NULL DEFAULT 'unit',
                unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
                unit_symbol VARCHAR(40) NOT NULL DEFAULT 'ud',
                quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
                unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_sales_return_line_return FOREIGN KEY (return_id) REFERENCES erp_sales_returns(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_sales_return_line_order_line FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_sales_return_line_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_customer_loyalty_accounts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL UNIQUE,
                points_balance INT NOT NULL DEFAULT 0,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_loyalty_accounts_client (client_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_customer_loyalty_movements (
                id INT AUTO_INCREMENT PRIMARY KEY,
                account_id INT NOT NULL,
                client_id INT NOT NULL,
                order_id INT NULL,
                return_id INT NULL,
                movement_type VARCHAR(40) NOT NULL DEFAULT 'adjustment',
                points_delta INT NOT NULL DEFAULT 0,
                notes VARCHAR(255) NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_erp_loyalty_movements_client (client_id),
                CONSTRAINT fk_erp_loyalty_movement_account FOREIGN KEY (account_id) REFERENCES erp_customer_loyalty_accounts(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    if (!erp_sales_column_exists($pdo, 'erp_sales_orders', 'warehouse_id')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? "ALTER TABLE erp_sales_orders ADD COLUMN warehouse_id INTEGER NULL"
            : "ALTER TABLE erp_sales_orders ADD COLUMN warehouse_id INT NULL AFTER client_id"
        );
    }

    if (!erp_sales_column_exists($pdo, 'erp_sales_order_lines', 'reserved_quantity')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? "ALTER TABLE erp_sales_order_lines ADD COLUMN reserved_quantity NUMERIC NOT NULL DEFAULT 0"
            : "ALTER TABLE erp_sales_order_lines ADD COLUMN reserved_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000 AFTER line_total"
        );
    }

    // El impuesto forma parte de la fotografía comercial del pedido. No se
    // vuelve a leer del catálogo al crear un presupuesto desde este pedido.
    if (!erp_sales_column_exists($pdo, 'erp_sales_order_lines', 'tax_percent')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? "ALTER TABLE erp_sales_order_lines ADD COLUMN tax_percent NUMERIC NOT NULL DEFAULT 21"
            : "ALTER TABLE erp_sales_order_lines ADD COLUMN tax_percent DECIMAL(7,3) NOT NULL DEFAULT 21.000 AFTER unit_price"
        );
    }

    if (!erp_sales_column_exists($pdo, 'erp_sales_order_lines', 'is_stock_managed')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? 'ALTER TABLE erp_sales_order_lines ADD COLUMN is_stock_managed INTEGER NOT NULL DEFAULT 1'
            : 'ALTER TABLE erp_sales_order_lines ADD COLUMN is_stock_managed TINYINT(1) NOT NULL DEFAULT 1 AFTER sku'
        );
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? 'UPDATE erp_sales_order_lines SET is_stock_managed = COALESCE((SELECT p.is_stock_managed FROM erp_products p WHERE p.id = erp_sales_order_lines.product_id), 1)'
            : 'UPDATE erp_sales_order_lines l INNER JOIN erp_products p ON p.id = l.product_id SET l.is_stock_managed = p.is_stock_managed'
        );
    }

    if (!erp_sales_column_exists($pdo, 'erp_sales_order_lines', 'shipped_quantity')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? "ALTER TABLE erp_sales_order_lines ADD COLUMN shipped_quantity NUMERIC NOT NULL DEFAULT 0"
            : "ALTER TABLE erp_sales_order_lines ADD COLUMN shipped_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000 AFTER reserved_quantity"
        );
    }

    if (!erp_sales_column_exists($pdo, 'erp_sales_order_lines', 'returned_quantity')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? "ALTER TABLE erp_sales_order_lines ADD COLUMN returned_quantity NUMERIC NOT NULL DEFAULT 0"
            : "ALTER TABLE erp_sales_order_lines ADD COLUMN returned_quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000 AFTER shipped_quantity"
        );
    }

    foreach (['erp_sales_order_lines', 'erp_sales_return_lines'] as $table) {
        $definitions = $sqlite
            ? ['unit_code' => "TEXT NOT NULL DEFAULT 'unit'", 'unit_name' => "TEXT NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "TEXT NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'INTEGER NOT NULL DEFAULT 2']
            : ['unit_code' => "VARCHAR(40) NOT NULL DEFAULT 'unit'", 'unit_name' => "VARCHAR(120) NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "VARCHAR(40) NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'TINYINT UNSIGNED NOT NULL DEFAULT 2'];
        foreach ($definitions as $column => $definition) {
            if (!erp_sales_column_exists($pdo, $table, $column)) {
                $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
            }
        }
    }

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_order_reservations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                order_line_id INTEGER NOT NULL,
                warehouse_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity NUMERIC NOT NULL DEFAULT 0,
                status TEXT NOT NULL DEFAULT 'active',
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_order_reservations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                order_line_id INT NOT NULL,
                warehouse_id INT NOT NULL,
                product_id INT NOT NULL,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                status VARCHAR(40) NOT NULL DEFAULT 'active',
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_erp_sales_reservations_order (order_id),
                INDEX idx_erp_sales_reservations_line (order_line_id),
                INDEX idx_erp_sales_reservations_lookup (warehouse_id, product_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_commercial_links (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                document_type TEXT NOT NULL,
                document_id INTEGER NOT NULL,
                source_snapshot_hash TEXT NOT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(order_id, document_type),
                UNIQUE(document_type, document_id),
                FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_commercial_links (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                document_type VARCHAR(30) NOT NULL,
                document_id INT NOT NULL,
                source_snapshot_hash CHAR(64) NOT NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_erp_sales_commercial_order_type (order_id, document_type),
                UNIQUE KEY uq_erp_sales_commercial_document (document_type, document_id),
                CONSTRAINT fk_erp_sales_commercial_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

function erp_sales_status_options(): array
{
    return [
        'draft' => 'Borrador',
        'confirmed' => 'Confirmado',
        'prepared' => 'Preparado',
        'shipped' => 'Enviado',
        'delivered' => 'Entregado',
        'cancelled' => 'Cancelado',
    ];
}

function erp_sales_status_label(string $status): string
{
    $options = erp_sales_status_options();
    return $options[$status] ?? ucfirst($status);
}

function erp_sales_return_status_options(): array
{
    return [
        'requested' => 'Solicitada',
        'received' => 'Recibida',
        'resolved' => 'Resuelta',
        'rejected' => 'Rechazada',
    ];
}

function erp_sales_return_status_label(string $status): string
{
    $options = erp_sales_return_status_options();
    return $options[$status] ?? ucfirst($status);
}

function erp_sales_return_reason_options(): array
{
    return [
        'general' => 'General',
        'damage' => 'Daño / rotura',
        'wrong_item' => 'Producto incorrecto',
        'quality' => 'Incidencia de calidad',
        'commercial' => 'Acuerdo comercial',
    ];
}

function erp_sales_return_reason_label(string $reason): string
{
    $options = erp_sales_return_reason_options();
    return $options[$reason] ?? ucfirst(str_replace('_', ' ', $reason));
}

function erp_sales_loyalty_movement_options(): array
{
    return [
        'adjustment' => 'Ajuste manual',
        'purchase_bonus' => 'Bono por compra',
        'return_penalty' => 'Reversión por devolución',
        'manual_bonus' => 'Bono comercial',
        'manual_penalty' => 'Penalización',
    ];
}

function erp_sales_loyalty_movement_label(string $type): string
{
    $options = erp_sales_loyalty_movement_options();
    return $options[$type] ?? ucfirst(str_replace('_', ' ', $type));
}

function erp_sales_next_order_number(PDO $pdo): string
{
    $year = date('Y');
    $prefix = 'PED-' . $year . '-';
    $stmt = $pdo->prepare('SELECT order_number FROM erp_sales_orders WHERE order_number LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) ($stmt->fetchColumn() ?: '');
    $seq = 1;

    if ($last !== '' && preg_match('/^PED-\d{4}-(\d+)$/', $last, $matches)) {
        $seq = ((int) $matches[1]) + 1;
    }

    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function erp_sales_next_return_number(PDO $pdo): string
{
    $year = date('Y');
    $prefix = 'DEV-' . $year . '-';
    $stmt = $pdo->prepare('SELECT return_number FROM erp_sales_returns WHERE return_number LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) ($stmt->fetchColumn() ?: '');
    $seq = 1;

    if ($last !== '' && preg_match('/^DEV-\d{4}-(\d+)$/', $last, $matches)) {
        $seq = ((int) $matches[1]) + 1;
    }

    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function erp_sales_fetch_orders(PDO $pdo): array
{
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
        GROUP BY o.id
        ORDER BY o.created_at DESC, o.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_sales_fetch_client_options(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_sales_fetch_order_options(PDO $pdo, array $statuses = []): array
{
    $sql = "
        SELECT
            o.id,
            o.order_number,
            o.status,
            o.warehouse_id,
            o.total_amount,
            o.created_at,
            c.name AS client_name,
            w.name AS warehouse_name
        FROM erp_sales_orders o
        LEFT JOIN clients c ON c.id = o.client_id
        LEFT JOIN erp_warehouses w ON w.id = o.warehouse_id
    ";

    $params = [];
    if (!empty($statuses)) {
        $statuses = array_values(array_filter(array_map('strval', $statuses), static fn (string $v): bool => $v !== ''));
        if (!empty($statuses)) {
            $placeholders = implode(',', array_fill(0, count($statuses), '?'));
            $sql .= " WHERE o.status IN ({$placeholders})";
            $params = $statuses;
        }
    }

    $sql .= ' ORDER BY o.created_at DESC, o.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function erp_sales_fetch_returns(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            r.*,
            o.order_number,
            c.name AS client_name,
            w.name AS warehouse_name,
            COUNT(rl.id) AS lines_count
        FROM erp_sales_returns r
        INNER JOIN erp_sales_orders o ON o.id = r.order_id
        LEFT JOIN clients c ON c.id = r.client_id
        LEFT JOIN erp_warehouses w ON w.id = r.warehouse_id
        LEFT JOIN erp_sales_return_lines rl ON rl.return_id = r.id
        GROUP BY r.id, r.return_number, r.order_id, r.client_id, r.warehouse_id, r.status, r.reason_code, r.total_amount, r.notes, r.created_by_user_id, r.created_at, r.updated_at, o.order_number, c.name, w.name
        ORDER BY r.created_at DESC, r.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_sales_fetch_return_detail(PDO $pdo, int $returnId): ?array
{
    if ($returnId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT
            r.*,
            o.order_number,
            o.status AS order_status,
            c.name AS client_name,
            c.email AS client_email,
            w.name AS warehouse_name,
            w.code AS warehouse_code
        FROM erp_sales_returns r
        INNER JOIN erp_sales_orders o ON o.id = r.order_id
        LEFT JOIN clients c ON c.id = r.client_id
        LEFT JOIN erp_warehouses w ON w.id = r.warehouse_id
        WHERE r.id = ?
        LIMIT 1
    ");
    $stmt->execute([$returnId]);
    $return = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$return) {
        return null;
    }

    $lineStmt = $pdo->prepare("
        SELECT
            rl.*,
            ol.quantity AS ordered_quantity,
            ol.shipped_quantity,
            ol.is_stock_managed,
            ol.returned_quantity AS order_line_returned_quantity
        FROM erp_sales_return_lines rl
        INNER JOIN erp_sales_order_lines ol ON ol.id = rl.order_line_id
        WHERE rl.return_id = ?
        ORDER BY rl.id ASC
    ");
    $lineStmt->execute([$returnId]);
    $return['lines'] = $lineStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return $return;
}

function erp_sales_fetch_loyalty_accounts(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            a.*,
            c.name AS client_name,
            c.email AS client_email,
            COUNT(DISTINCT o.id) AS orders_count,
            COUNT(DISTINCT r.id) AS returns_count
        FROM erp_customer_loyalty_accounts a
        INNER JOIN clients c ON c.id = a.client_id
        LEFT JOIN erp_sales_orders o ON o.client_id = a.client_id
        LEFT JOIN erp_sales_returns r ON r.client_id = a.client_id
        GROUP BY a.id, a.client_id, a.points_balance, a.created_at, a.updated_at, c.name, c.email
        ORDER BY a.points_balance DESC, c.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_sales_fetch_loyalty_movements(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            m.*,
            c.name AS client_name,
            o.order_number,
            r.return_number
        FROM erp_customer_loyalty_movements m
        INNER JOIN clients c ON c.id = m.client_id
        LEFT JOIN erp_sales_orders o ON o.id = m.order_id
        LEFT JOIN erp_sales_returns r ON r.id = m.return_id
        ORDER BY m.created_at DESC, m.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_sales_fetch_client_hook_data(PDO $pdo, int $clientId): array
{
    $payload = [
        'summary' => [
            'orders_count' => 0,
            'orders_amount' => 0.0,
            'open_orders_count' => 0,
            'active_shipments_count' => 0,
            'open_returns_count' => 0,
            'loyalty_points' => 0,
        ],
        'recent_orders' => [],
        'recent_returns' => [],
        'loyalty_account' => null,
    ];

    if ($clientId <= 0) {
        return $payload;
    }

    $summaryStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS orders_count,
            COALESCE(SUM(total_amount), 0) AS orders_amount,
            COALESCE(SUM(CASE WHEN status IN ('draft', 'confirmed', 'prepared') THEN 1 ELSE 0 END), 0) AS open_orders_count
        FROM erp_sales_orders
        WHERE client_id = ?
    ");
    $summaryStmt->execute([$clientId]);
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $payload['summary']['orders_count'] = (int) ($summary['orders_count'] ?? 0);
    $payload['summary']['orders_amount'] = (float) ($summary['orders_amount'] ?? 0);
    $payload['summary']['open_orders_count'] = (int) ($summary['open_orders_count'] ?? 0);

    $shipmentsStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM erp_shipments s
        INNER JOIN erp_sales_orders o ON o.id = s.order_id
        WHERE o.client_id = ? AND s.status IN ('draft', 'packed', 'shipped')
    ");
    $shipmentsStmt->execute([$clientId]);
    $payload['summary']['active_shipments_count'] = (int) ($shipmentsStmt->fetchColumn() ?: 0);

    $returnsStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM erp_sales_returns
        WHERE client_id = ? AND status IN ('requested', 'received')
    ");
    $returnsStmt->execute([$clientId]);
    $payload['summary']['open_returns_count'] = (int) ($returnsStmt->fetchColumn() ?: 0);

    $loyaltyStmt = $pdo->prepare("
        SELECT id, client_id, points_balance, created_at, updated_at
        FROM erp_customer_loyalty_accounts
        WHERE client_id = ?
        LIMIT 1
    ");
    $loyaltyStmt->execute([$clientId]);
    $payload['loyalty_account'] = $loyaltyStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $payload['summary']['loyalty_points'] = (int) (($payload['loyalty_account']['points_balance'] ?? 0));

    $ordersStmt = $pdo->prepare("
        SELECT
            o.id,
            o.order_number,
            o.status,
            o.total_amount,
            o.created_at,
            w.name AS warehouse_name,
            COUNT(l.id) AS lines_count
        FROM erp_sales_orders o
        LEFT JOIN erp_warehouses w ON w.id = o.warehouse_id
        LEFT JOIN erp_sales_order_lines l ON l.order_id = o.id
        WHERE o.client_id = ?
        GROUP BY o.id, o.order_number, o.status, o.total_amount, o.created_at, w.name
        ORDER BY o.created_at DESC, o.id DESC
        LIMIT 5
    ");
    $ordersStmt->execute([$clientId]);
    $payload['recent_orders'] = $ordersStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $recentReturnsStmt = $pdo->prepare("
        SELECT
            r.id,
            r.return_number,
            r.status,
            r.reason_code,
            r.total_amount,
            r.created_at,
            w.name AS warehouse_name,
            COUNT(rl.id) AS lines_count
        FROM erp_sales_returns r
        LEFT JOIN erp_warehouses w ON w.id = r.warehouse_id
        LEFT JOIN erp_sales_return_lines rl ON rl.return_id = r.id
        WHERE r.client_id = ?
        GROUP BY r.id, r.return_number, r.status, r.reason_code, r.total_amount, r.created_at, w.name
        ORDER BY r.created_at DESC, r.id DESC
        LIMIT 5
    ");
    $recentReturnsStmt->execute([$clientId]);
    $payload['recent_returns'] = $recentReturnsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return $payload;
}

function erp_sales_fetch_prospect_hook_data(PDO $pdo, int $prospectId, int $convertedClientId = 0): array
{
    return [
        'prospect_id' => $prospectId,
        'converted_client_id' => $convertedClientId,
        'has_client' => $convertedClientId > 0,
        'client_hook' => $convertedClientId > 0 ? erp_sales_fetch_client_hook_data($pdo, $convertedClientId) : null,
    ];
}

function erp_sales_fetch_order_detail(PDO $pdo, int $orderId): ?array
{
    if ($orderId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT
            o.*,
            c.name AS client_name,
            w.name AS warehouse_name
        FROM erp_sales_orders o
        LEFT JOIN clients c ON c.id = o.client_id
        LEFT JOIN erp_warehouses w ON w.id = o.warehouse_id
        WHERE o.id = ?
        LIMIT 1
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$order) {
        return null;
    }

    $lineStmt = $pdo->prepare("
        SELECT
            l.*,
            p.price_sale AS current_price_sale,
            p.tax_rate AS current_tax_rate
        FROM erp_sales_order_lines l
        LEFT JOIN erp_products p ON p.id = l.product_id
        WHERE l.order_id = ?
        ORDER BY l.id ASC
    ");
    $lineStmt->execute([$orderId]);
    $order['lines'] = $lineStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return $order;
}

/**
 * Devuelve el vínculo comercial gestionado por el core para un pedido.
 * El ERP solo conserva la relación y su fotografía, nunca el ciclo fiscal.
 */
function erp_sales_fetch_commercial_link(PDO $pdo, int $orderId, string $documentType = 'budget'): ?array
{
    if ($orderId <= 0 || $documentType !== 'budget') {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT l.*, b.title AS document_title, b.status AS document_status, b.total AS document_total
        FROM erp_sales_commercial_links l
        LEFT JOIN core_budgets b ON b.id = l.document_id
        WHERE l.order_id = ? AND l.document_type = ?
        LIMIT 1
    ");
    $stmt->execute([$orderId, $documentType]);
    $link = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    return is_array($link) ? $link : null;
}

/**
 * Construye la carga para Finanzas core a partir de una fotografía del pedido.
 * No hay sincronización posterior: cualquier ajuste fiscal se hace en el core.
 */
function erp_sales_build_budget_payload(array $order): array
{
    $items = [];
    foreach (($order['lines'] ?? []) as $line) {
        if (!is_array($line)) {
            continue;
        }
        $name = trim((string) ($line['product_name'] ?? 'Producto ERP'));
        $sku = trim((string) ($line['sku'] ?? ''));
        $items[] = [
            'concept' => $sku !== '' ? $name . ' · SKU ' . $sku : $name,
            'qty' => max(0.01, (float) ($line['quantity'] ?? 0)),
            'unit_price' => max(0.0, (float) ($line['unit_price'] ?? 0)),
            'tax_percent' => max(0.0, (float) ($line['tax_percent'] ?? 21)),
            'line_discount_pct' => 0,
        ];
    }
    if ($items === []) {
        throw new InvalidArgumentException('El pedido no tiene líneas comerciales válidas.');
    }

    $orderNumber = trim((string) ($order['order_number'] ?? ''));
    return [
        'title' => 'Presupuesto · pedido ' . ($orderNumber !== '' ? $orderNumber : ('ERP-' . (int) ($order['id'] ?? 0))),
        'description' => 'Generado desde el pedido operativo ERP ' . ($orderNumber !== '' ? $orderNumber : '#' . (int) ($order['id'] ?? 0)) . ".\nLa facturación, aprobación y cualquier rectificación se gestionan únicamente desde Finanzas.",
        'status' => 'draft',
        'currency' => trim((string) ($order['currency_code'] ?? 'EUR')) ?: 'EUR',
        'client_id' => max(0, (int) ($order['client_id'] ?? 0)),
        'items' => $items,
    ];
}

function erp_sales_budget_snapshot_hash(array $order): string
{
    $payload = erp_sales_build_budget_payload($order);
    return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
}

/**
 * Crea una sola vez el presupuesto borrador del core y lo enlaza al pedido.
 */
function erp_sales_create_core_budget(PDO $pdo, int $orderId, int $actorUserId): array
{
    erp_sales_ensure_schema($pdo);
    $existing = erp_sales_fetch_commercial_link($pdo, $orderId);
    if ($existing !== null) {
        return ['created' => false, 'link' => $existing];
    }

    $order = erp_sales_fetch_order_detail($pdo, $orderId);
    if ($order === null) {
        throw new RuntimeException('El pedido indicado no existe.');
    }
    if ((int) ($order['client_id'] ?? 0) <= 0) {
        throw new InvalidArgumentException('El pedido debe tener un cliente antes de crear un presupuesto.');
    }

    require_once __DIR__ . '/../../src/Application/Service/CommercialDocumentService.php';
    $payload = erp_sales_build_budget_payload($order);
    $service = new \App\Application\Service\CommercialDocumentService($pdo);
    $created = $service->create('budget', $payload, $actorUserId);
    if (!($created['ok'] ?? false) || !is_array($created['data'] ?? null)) {
        throw new RuntimeException((string) ($created['error'] ?? 'No se pudo crear el presupuesto en Finanzas.'));
    }

    $documentId = (int) ($created['data']['id'] ?? 0);
    if ($documentId <= 0) {
        throw new RuntimeException('Finanzas no devolvió un identificador de presupuesto.');
    }

    try {
        $insert = $pdo->prepare('INSERT INTO erp_sales_commercial_links (order_id, document_type, document_id, source_snapshot_hash, created_by_user_id) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$orderId, 'budget', $documentId, erp_sales_budget_snapshot_hash($order), $actorUserId > 0 ? $actorUserId : null]);
    } catch (Throwable $e) {
        // La relación única hace la operación idempotente ante dobles clics.
        $existing = erp_sales_fetch_commercial_link($pdo, $orderId);
        if ($existing !== null) {
            return ['created' => false, 'link' => $existing];
        }
        throw $e;
    }

    return ['created' => true, 'link' => erp_sales_fetch_commercial_link($pdo, $orderId)];
}

function erp_sales_fetch_order_shipments(PDO $pdo, int $orderId): array
{
    if ($orderId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.shipment_number,
            s.status,
            s.carrier,
            s.tracking_code,
            s.created_at,
            s.shipped_at,
            s.delivered_at,
            w.name AS warehouse_name,
            COUNT(sl.id) AS lines_count
        FROM erp_shipments s
        LEFT JOIN erp_warehouses w ON w.id = s.warehouse_id
        LEFT JOIN erp_shipment_lines sl ON sl.shipment_id = s.id
        WHERE s.order_id = ?
        GROUP BY s.id, s.shipment_number, s.status, s.carrier, s.tracking_code, s.created_at, s.shipped_at, s.delivered_at, w.name
        ORDER BY s.created_at DESC, s.id DESC
    ");
    $stmt->execute([$orderId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function erp_sales_fetch_order_returns(PDO $pdo, int $orderId): array
{
    if ($orderId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT
            r.id,
            r.return_number,
            r.status,
            r.reason_code,
            r.total_amount,
            r.created_at,
            w.name AS warehouse_name,
            COUNT(rl.id) AS lines_count
        FROM erp_sales_returns r
        LEFT JOIN erp_warehouses w ON w.id = r.warehouse_id
        LEFT JOIN erp_sales_return_lines rl ON rl.return_id = r.id
        WHERE r.order_id = ?
        GROUP BY r.id, r.return_number, r.status, r.reason_code, r.total_amount, r.created_at, w.name
        ORDER BY r.created_at DESC, r.id DESC
    ");
    $stmt->execute([$orderId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function erp_sales_fetch_returnable_order_options(PDO $pdo): array
{
    return erp_sales_fetch_order_options($pdo, ['confirmed', 'prepared', 'shipped', 'delivered']);
}

function erp_sales_fetch_returnable_line_options(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            l.id,
            l.order_id,
            l.product_id,
            l.product_name,
            l.sku,
            l.quantity,
            l.returned_quantity,
            l.unit_code,
            l.unit_name,
            l.unit_symbol,
            l.quantity_precision,
            o.order_number,
            o.client_id,
            c.name AS client_name
        FROM erp_sales_order_lines l
        INNER JOIN erp_sales_orders o ON o.id = l.order_id
        LEFT JOIN clients c ON c.id = o.client_id
        WHERE o.status IN ('confirmed', 'prepared', 'shipped', 'delivered')
        ORDER BY o.created_at DESC, l.id DESC
    ");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    return array_values(array_filter($rows, static function (array $row): bool {
        $ordered = (float) ($row['quantity'] ?? 0);
        $returned = (float) ($row['returned_quantity'] ?? 0);
        return ($ordered - $returned) > 0.00001;
    }));
}

function erp_sales_fetch_loyalty_client_options(PDO $pdo): array
{
    return erp_sales_fetch_client_options($pdo);
}

function erp_sales_calculate_loyalty_points(float $baseAmount): int
{
    $baseAmount = max(0, $baseAmount);
    if ($baseAmount <= 0) {
        return 0;
    }

    return (int) floor($baseAmount / 10);
}

function erp_sales_loyalty_movement_exists(PDO $pdo, string $movementType, ?int $orderId = null, ?int $returnId = null): bool
{
    $sql = 'SELECT id FROM erp_customer_loyalty_movements WHERE movement_type = ?';
    $params = [$movementType];

    if ($orderId !== null) {
        $sql .= ' AND order_id = ?';
        $params[] = $orderId;
    }
    if ($returnId !== null) {
        $sql .= ' AND return_id = ?';
        $params[] = $returnId;
    }

    $sql .= ' LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() !== false;
}

function erp_sales_get_returned_quantity_for_order_line(PDO $pdo, int $orderLineId): float
{
    if ($orderLineId <= 0) {
        return 0.0;
    }

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(rl.quantity), 0)
        FROM erp_sales_return_lines rl
        INNER JOIN erp_sales_returns r ON r.id = rl.return_id
        WHERE rl.order_line_id = ? AND r.status <> 'rejected'
    ");
    $stmt->execute([$orderLineId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

function erp_sales_sync_returned_quantity_for_order_line(PDO $pdo, int $orderLineId): void
{
    if ($orderLineId <= 0) {
        return;
    }

    $returnedQty = erp_sales_get_returned_quantity_for_order_line($pdo, $orderLineId);
    $stmt = $pdo->prepare('UPDATE erp_sales_order_lines SET returned_quantity = ? WHERE id = ?');
    $stmt->execute([$returnedQty, $orderLineId]);
}

function erp_sales_get_reserved_quantity_for_order_line(PDO $pdo, int $orderLineId): float
{
    if ($orderLineId <= 0) {
        return 0.0;
    }

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(quantity), 0)
        FROM erp_sales_order_reservations
        WHERE order_line_id = ?
          AND status = 'active'
    ");
    $stmt->execute([$orderLineId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

function erp_sales_sync_reserved_quantity_for_order_line(PDO $pdo, int $orderLineId): void
{
    if ($orderLineId <= 0) {
        return;
    }

    $reservedQty = erp_sales_get_reserved_quantity_for_order_line($pdo, $orderLineId);
    $stmt = $pdo->prepare('UPDATE erp_sales_order_lines SET reserved_quantity = ? WHERE id = ?');
    $stmt->execute([$reservedQty, $orderLineId]);
}

function erp_sales_get_shipped_quantity_for_order_line(PDO $pdo, int $orderLineId): float
{
    if ($orderLineId <= 0 || !erp_sales_table_exists($pdo, 'erp_shipment_lines')) {
        return 0.0;
    }

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(quantity), 0)
        FROM erp_shipment_lines
        WHERE order_line_id = ?
    ");
    $stmt->execute([$orderLineId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

function erp_sales_sync_shipped_quantity_for_order_line(PDO $pdo, int $orderLineId): void
{
    if ($orderLineId <= 0) {
        return;
    }

    $shippedQty = erp_sales_get_shipped_quantity_for_order_line($pdo, $orderLineId);
    $stmt = $pdo->prepare('UPDATE erp_sales_order_lines SET shipped_quantity = ? WHERE id = ?');
    $stmt->execute([$shippedQty, $orderLineId]);
}

function erp_sales_increment_shipped_quantity_for_order_line(PDO $pdo, int $orderLineId, float $quantity): void
{
    if ($orderLineId <= 0 || !is_finite($quantity) || $quantity <= 0) {
        throw new InvalidArgumentException('La línea y la cantidad expedida deben ser válidas.');
    }

    $stmt = $pdo->prepare("
        UPDATE erp_sales_order_lines
        SET shipped_quantity = shipped_quantity + ?
        WHERE id = ?
          AND shipped_quantity + ? <= quantity + 0.00001
    ");
    $stmt->execute([$quantity, $orderLineId, $quantity]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('No se pudo registrar la cantidad expedida sin superar la cantidad pedida.');
    }
}

function erp_sales_get_reserved_quantity(PDO $pdo, int $warehouseId, int $productId, ?int $excludeOrderId = null): float
{
    if ($warehouseId <= 0 || $productId <= 0) {
        return 0.0;
    }

    $sql = "
        SELECT COALESCE(SUM(quantity), 0)
        FROM erp_sales_order_reservations
        WHERE warehouse_id = ?
          AND product_id = ?
          AND status = 'active'
    ";
    $params = [$warehouseId, $productId];
    if ($excludeOrderId !== null && $excludeOrderId > 0) {
        $sql .= ' AND order_id <> ?';
        $params[] = $excludeOrderId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (float) ($stmt->fetchColumn() ?: 0);
}

function erp_sales_get_available_stock(PDO $pdo, int $warehouseId, int $productId, ?int $excludeOrderId = null): float
{
    $physical = erp_warehouse_get_balance($pdo, $warehouseId, $productId);
    $reserved = erp_sales_get_reserved_quantity($pdo, $warehouseId, $productId, $excludeOrderId);
    return $physical - $reserved;
}

function erp_sales_release_reservations(PDO $pdo, int $orderId, string $targetStatus = 'released'): void
{
    if ($orderId <= 0) {
        return;
    }

    $update = $pdo->prepare("UPDATE erp_sales_order_reservations SET status = ? WHERE order_id = ? AND status = 'active'");
    $update->execute([$targetStatus, $orderId]);

    $stmt = $pdo->prepare("
        SELECT order_line_id, COALESCE(SUM(CASE WHEN status = 'active' THEN quantity ELSE 0 END), 0) AS active_qty
        FROM erp_sales_order_reservations
        WHERE order_id = ?
        GROUP BY order_line_id
    ");
    $stmt->execute([$orderId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $updateLine = $pdo->prepare('UPDATE erp_sales_order_lines SET reserved_quantity = ? WHERE id = ?');
    foreach ($rows as $row) {
        $updateLine->execute([(float) ($row['active_qty'] ?? 0), (int) ($row['order_line_id'] ?? 0)]);
    }
}

function erp_sales_consume_reservation_for_line(PDO $pdo, int $orderLineId, float $quantity, string $targetStatus = 'consumed'): void
{
    if ($orderLineId <= 0 || $quantity <= 0) {
        return;
    }

    $stmt = $pdo->prepare("
        SELECT id, quantity
        FROM erp_sales_order_reservations
        WHERE order_line_id = ?
          AND status = 'active'
        ORDER BY id ASC
    ");
    $stmt->execute([$orderLineId]);
    $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($reservations === []) {
        return;
    }

    $remaining = $quantity;
    $updateStatus = $pdo->prepare('UPDATE erp_sales_order_reservations SET status = ? WHERE id = ?');
    $updateQuantity = $pdo->prepare('UPDATE erp_sales_order_reservations SET quantity = ? WHERE id = ?');

    foreach ($reservations as $reservation) {
        if ($remaining <= 0) {
            break;
        }

        $reservationId = (int) ($reservation['id'] ?? 0);
        $reservedQty = (float) ($reservation['quantity'] ?? 0);
        if ($reservationId <= 0 || $reservedQty <= 0) {
            continue;
        }

        if ($reservedQty <= $remaining + 0.00001) {
            $updateStatus->execute([$targetStatus, $reservationId]);
            $remaining -= $reservedQty;
            continue;
        }

        $updateQuantity->execute([$reservedQty - $remaining, $reservationId]);
        $remaining = 0;
    }

    $lineStmt = $pdo->prepare("
        SELECT COALESCE(SUM(quantity), 0)
        FROM erp_sales_order_reservations
        WHERE order_line_id = ?
          AND status = 'active'
    ");
    $lineStmt->execute([$orderLineId]);
    $activeReserved = (float) ($lineStmt->fetchColumn() ?: 0);

    $updateLine = $pdo->prepare('UPDATE erp_sales_order_lines SET reserved_quantity = ? WHERE id = ?');
    $updateLine->execute([$activeReserved, $orderLineId]);
}

function erp_sales_order_is_fully_shipped(PDO $pdo, int $orderId): bool
{
    if ($orderId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM erp_sales_order_lines
        WHERE order_id = ?
          AND is_stock_managed = 1
          AND (quantity - shipped_quantity) > 0.00001
    ");
    $stmt->execute([$orderId]);
    return ((int) ($stmt->fetchColumn() ?: 0)) === 0;
}

function erp_sales_lines_require_stock(array $lines): bool
{
    foreach ($lines as $line) {
        if ((int) ($line['is_stock_managed'] ?? 1) === 1) {
            return true;
        }
    }

    return false;
}

function erp_sales_order_has_stock_managed_lines(PDO $pdo, int $orderId): bool
{
    if ($orderId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM erp_sales_order_lines WHERE order_id = ? AND is_stock_managed = 1');
    $stmt->execute([$orderId]);
    return (int) ($stmt->fetchColumn() ?: 0) > 0;
}

function erp_sales_reserve_order_stock(PDO $pdo, int $orderId, int $warehouseId, int $userId): void
{
    $order = erp_sales_fetch_order_detail($pdo, $orderId);
    if (!$order) {
        throw new RuntimeException('El pedido seleccionado no existe.');
    }
    if ($warehouseId <= 0) {
        throw new InvalidArgumentException('El almacén de reserva es obligatorio.');
    }
    if (empty($order['lines'])) {
        throw new RuntimeException('El pedido no tiene líneas reservables.');
    }

    $requiredByProduct = [];
    foreach ($order['lines'] as $line) {
        if ((int) ($line['is_stock_managed'] ?? 1) !== 1) {
            continue;
        }
        $required = max(0, (float) ($line['quantity'] ?? 0) - (float) ($line['reserved_quantity'] ?? 0));
        if ($required <= 0) {
            continue;
        }
        $productId = (int) ($line['product_id'] ?? 0);
        $requiredByProduct[$productId] = ($requiredByProduct[$productId] ?? 0.0) + $required;
    }

    foreach ($requiredByProduct as $productId => $required) {
        $available = erp_sales_get_available_stock($pdo, $warehouseId, (int) $productId, $orderId);
        if ($available + 0.00001 < $required) {
            $productName = '';
            foreach ($order['lines'] as $line) {
                if ((int) ($line['product_id'] ?? 0) === (int) $productId) {
                    $productName = (string) ($line['product_name'] ?? '');
                    break;
                }
            }
            throw new RuntimeException('No hay stock disponible suficiente para reservar ' . $productName . '.');
        }
    }

    $insert = $pdo->prepare("
        INSERT INTO erp_sales_order_reservations (order_id, order_line_id, warehouse_id, product_id, quantity, status, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, 'active', ?)
    ");
    $updateLine = $pdo->prepare('UPDATE erp_sales_order_lines SET reserved_quantity = reserved_quantity + ? WHERE id = ?');

    foreach ($order['lines'] as $line) {
        if ((int) ($line['is_stock_managed'] ?? 1) !== 1) {
            continue;
        }
        $required = max(0, (float) ($line['quantity'] ?? 0) - (float) ($line['reserved_quantity'] ?? 0));
        if ($required <= 0) {
            continue;
        }

        $insert->execute([
            $orderId,
            (int) $line['id'],
            $warehouseId,
            (int) $line['product_id'],
            $required,
            $userId > 0 ? $userId : null,
        ]);
        $updateLine->execute([$required, (int) $line['id']]);
    }

    $stmt = $pdo->prepare('UPDATE erp_sales_orders SET warehouse_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $stmt->execute([$warehouseId, $orderId]);
}

/**
 * Cierra una venta de mostrador como hecho logístico, no fiscal: consume la
 * reserva y registra la salida física sin crear factura ni documento Verifactu.
 */
function erp_sales_complete_counter_sale(PDO $pdo, int $orderId, int $userId = 0): array
{
    $order = erp_sales_fetch_order_detail($pdo, $orderId);
    if (!$order) {
        throw new RuntimeException('La venta de mostrador no existe.');
    }
    if ((string) ($order['status'] ?? '') === 'delivered' && erp_sales_order_is_fully_shipped($pdo, $orderId)) {
        return $order;
    }

    $requiresStock = erp_sales_lines_require_stock($order['lines'] ?? []);
    $warehouseId = (int) ($order['warehouse_id'] ?? 0);
    if ($requiresStock && $warehouseId <= 0) {
        throw new RuntimeException('La venta de mostrador requiere un almacén.');
    }

    foreach (($order['lines'] ?? []) as $line) {
        if ((int) ($line['is_stock_managed'] ?? 1) !== 1) {
            continue;
        }
        $orderLineId = (int) ($line['id'] ?? 0);
        $remaining = max(0.0, (float) ($line['quantity'] ?? 0) - (float) ($line['shipped_quantity'] ?? 0));
        if ($orderLineId <= 0 || $remaining <= 0.00001) {
            continue;
        }
        if ((float) ($line['reserved_quantity'] ?? 0) + 0.00001 < $remaining) {
            throw new RuntimeException('La venta de mostrador no tiene una reserva de stock completa.');
        }

        erp_warehouse_apply_exit(
            $pdo,
            $warehouseId,
            (int) ($line['product_id'] ?? 0),
            $remaining,
            'Venta de mostrador ' . (string) ($order['order_number'] ?? ('#' . $orderId)),
            $userId,
            null,
            false
        );
        erp_sales_consume_reservation_for_line($pdo, $orderLineId, $remaining, 'counter_sale');
        $updateLine = $pdo->prepare('UPDATE erp_sales_order_lines SET shipped_quantity = shipped_quantity + ? WHERE id = ?');
        $updateLine->execute([$remaining, $orderLineId]);
    }

    if (!erp_sales_order_is_fully_shipped($pdo, $orderId)) {
        throw new RuntimeException('No se pudo completar la salida de todas las líneas de la venta.');
    }
    erp_sales_update_order_status($pdo, $orderId, 'delivered');

    return erp_sales_fetch_order_detail($pdo, $orderId) ?: $order;
}

function erp_sales_normalize_order_lines(array $productIds, array $quantities): array
{
    $lines = [];
    $count = max(count($productIds), count($quantities));
    for ($i = 0; $i < $count; $i++) {
        $productId = (int) ($productIds[$i] ?? 0);
        $quantity = $quantities[$i] ?? 0;
        if ($productId <= 0 || !is_numeric($quantity) || (float) $quantity <= 0) {
            continue;
        }
        $lines[] = [
            'product_id' => $productId,
            'quantity' => $quantity,
        ];
    }

    if ($lines === []) {
        throw new InvalidArgumentException('Debes indicar al menos una línea válida.');
    }

    return $lines;
}

function erp_sales_create_order(PDO $pdo, int $clientId, array $lines, string $status = 'draft', string $notes = '', ?int $warehouseId = null, int $userId = 0): array
{
    if ($clientId <= 0 || $lines === []) {
        throw new InvalidArgumentException('Cliente y líneas del pedido son obligatorios.');
    }

    if (!array_key_exists($status, erp_sales_status_options())) {
        $status = 'draft';
    }

    $clientStmt = $pdo->prepare('SELECT id, name FROM clients WHERE id = ? LIMIT 1');
    $clientStmt->execute([$clientId]);
    $client = $clientStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$client) {
        throw new RuntimeException('El cliente seleccionado no existe.');
    }

    $productStmt = $pdo->prepare('SELECT id, sku, name, is_stock_managed, price_sale, tax_rate FROM erp_products WHERE id = ? LIMIT 1');
    $resolvedLines = [];
    $subtotal = 0.0;
    $tax = 0.0;
    foreach ($lines as $lineInput) {
        $productStmt->execute([(int) ($lineInput['product_id'] ?? 0)]);
        $product = $productStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$product) {
            throw new RuntimeException('Uno de los productos seleccionados no existe.');
        }
        $quantityContext = erp_catalog_fetch_product_quantity_context($pdo, (int) $product['id']);
        $quantity = erp_catalog_normalize_quantity(
            $lineInput['quantity'] ?? 0,
            (int) ($quantityContext['quantity_precision'] ?? 2)
        );
        $unitPrice = (float) ($product['price_sale'] ?? 0);
        $taxPercent = max(0.0, (float) ($product['tax_rate'] ?? 21));
        $lineTotal = round($unitPrice * $quantity, 2);
        $subtotal += $lineTotal;
        $tax += round($lineTotal * ($taxPercent / 100), 2);
        $resolvedLines[] = [
            'product_id' => (int) $product['id'],
            'product_name' => (string) $product['name'],
            'sku' => (string) $product['sku'],
            'is_stock_managed' => (int) ($product['is_stock_managed'] ?? 1),
            ...erp_sales_quantity_snapshot($quantityContext),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'tax_percent' => $taxPercent,
            'line_total' => $lineTotal,
        ];
    }

    $requiresStock = erp_sales_lines_require_stock($resolvedLines);
    if (in_array($status, ['confirmed', 'prepared'], true) && $requiresStock && ($warehouseId ?? 0) <= 0) {
        throw new InvalidArgumentException('Los pedidos confirmados o preparados con productos inventariables deben indicar almacén de reserva.');
    }
    if (!$requiresStock && ($warehouseId ?? 0) <= 0) {
        $warehouseId = null;
    }

    $tax = round($tax, 2);
    $total = $subtotal + $tax;
    $orderNumber = erp_sales_next_order_number($pdo);

    $insertOrder = $pdo->prepare("
        INSERT INTO erp_sales_orders (order_number, client_id, warehouse_id, status, subtotal, total_tax, total_amount, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $insertOrder->execute([
        $orderNumber,
        $clientId,
        $warehouseId,
        $status,
        $subtotal,
        $tax,
        $total,
        $notes !== '' ? $notes : null,
    ]);

    $orderId = (int) $pdo->lastInsertId();

    $insertLine = $pdo->prepare("
        INSERT INTO erp_sales_order_lines (order_id, product_id, product_name, sku, is_stock_managed, unit_code, unit_name, unit_symbol, quantity_precision, quantity, unit_price, tax_percent, line_total)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    foreach ($resolvedLines as $line) {
        $insertLine->execute([
            $orderId,
            $line['product_id'],
            $line['product_name'],
            $line['sku'],
            $line['is_stock_managed'],
            $line['unit_code'],
            $line['unit_name'],
            $line['unit_symbol'],
            $line['quantity_precision'],
            $line['quantity'],
            $line['unit_price'],
            $line['tax_percent'],
            $line['line_total'],
        ]);
    }

    if (in_array($status, ['confirmed', 'prepared'], true) && $requiresStock && ($warehouseId ?? 0) > 0) {
        erp_sales_reserve_order_stock($pdo, $orderId, (int) $warehouseId, $userId);
    }

    if (in_array($status, ['confirmed', 'prepared', 'shipped', 'delivered'], true)) {
        erp_sales_apply_purchase_loyalty($pdo, $clientId, $orderId, $total, $userId);
    }

    return [
        'order_id' => $orderId,
        'order_number' => $orderNumber,
        'total_amount' => $total,
        'client' => $client,
        'warehouse_id' => $warehouseId,
        'lines_count' => count($resolvedLines),
    ];
}

function erp_sales_create_return(PDO $pdo, int $orderLineId, int $warehouseId, mixed $quantity, string $status, string $reasonCode, string $notes, int $userId): array
{
    if ($orderLineId <= 0 || !is_numeric($quantity) || (float) $quantity <= 0) {
        throw new InvalidArgumentException('Línea y cantidad son obligatorios.');
    }

    $statusOptions = erp_sales_return_status_options();
    if (!array_key_exists($status, $statusOptions)) {
        $status = 'requested';
    }

    $reasonOptions = erp_sales_return_reason_options();
    if (!array_key_exists($reasonCode, $reasonOptions)) {
        $reasonCode = 'general';
    }

    $lineStmt = $pdo->prepare("
        SELECT
            l.*,
            o.order_number,
            o.client_id,
            o.id AS order_id
        FROM erp_sales_order_lines l
        INNER JOIN erp_sales_orders o ON o.id = l.order_id
        WHERE l.id = ?
        LIMIT 1
    ");
    $lineStmt->execute([$orderLineId]);
    $line = $lineStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$line) {
        throw new RuntimeException('La línea seleccionada no existe.');
    }

    $quantity = erp_sales_normalize_snapshot_quantity(
        $quantity,
        (int) ($line['quantity_precision'] ?? 2)
    );

    $isStockManaged = (int) ($line['is_stock_managed'] ?? 1) === 1;

    $lineId = (int) ($line['id'] ?? 0);
    $orderedQty = (float) ($line['quantity'] ?? 0);
    $returnedQty = erp_sales_get_returned_quantity_for_order_line($pdo, $lineId);
    $availableQty = max(0, $orderedQty - $returnedQty);
    if ($availableQty <= 0) {
        throw new RuntimeException('La línea ya está devuelta por completo.');
    }
    if ($quantity > $availableQty) {
        throw new RuntimeException('La cantidad supera el saldo devolvible del pedido.');
    }

    $warehouse = ['name' => 'No aplica'];
    if ($isStockManaged) {
        if ($warehouseId <= 0) {
            throw new InvalidArgumentException('La devolución de un producto inventariable debe indicar almacén.');
        }
        $warehouseStmt = $pdo->prepare('SELECT id, name FROM erp_warehouses WHERE id = ? LIMIT 1');
        $warehouseStmt->execute([$warehouseId]);
        $warehouse = $warehouseStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$warehouse) {
            throw new RuntimeException('El almacén seleccionado no existe.');
        }
    } else {
        $warehouseId = 0;
    }

    $returnNumber = erp_sales_next_return_number($pdo);
    $unitPrice = (float) ($line['unit_price'] ?? 0);
    $lineTotal = round($unitPrice * $quantity, 2);

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $insertReturn = $pdo->prepare("
            INSERT INTO erp_sales_returns (return_number, order_id, client_id, warehouse_id, status, reason_code, total_amount, notes, created_by_user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insertReturn->execute([
            $returnNumber,
            (int) ($line['order_id'] ?? 0),
            (int) ($line['client_id'] ?? 0),
            $isStockManaged ? $warehouseId : null,
            $status,
            $reasonCode,
            $lineTotal,
            $notes !== '' ? $notes : null,
            $userId > 0 ? $userId : null,
        ]);

        $returnId = (int) $pdo->lastInsertId();
        $insertLine = $pdo->prepare("
            INSERT INTO erp_sales_return_lines (return_id, order_line_id, product_id, product_name, sku, unit_code, unit_name, unit_symbol, quantity_precision, quantity, unit_price, line_total)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insertLine->execute([
            $returnId,
            $lineId,
            (int) ($line['product_id'] ?? 0),
            (string) ($line['product_name'] ?? ''),
            (string) ($line['sku'] ?? ''),
            (string) ($line['unit_code'] ?? 'unit'),
            (string) ($line['unit_name'] ?? 'Unidad'),
            (string) ($line['unit_symbol'] ?? 'ud'),
            (int) ($line['quantity_precision'] ?? 2),
            $quantity,
            $unitPrice,
            $lineTotal,
        ]);

        if ($isStockManaged && in_array($status, ['received', 'resolved'], true)) {
            $movementNote = '[DEVOLUCIÓN ' . $returnNumber . '] ' . trim($notes);
            erp_warehouse_register_movement(
                $pdo,
                $warehouseId,
                (int) ($line['product_id'] ?? 0),
                $quantity,
                'return_in',
                trim($movementNote) !== '' ? trim($movementNote) : $returnNumber,
                $userId,
                false
            );
        }

        if (in_array($status, ['received', 'resolved'], true)) {
            erp_sales_apply_return_loyalty($pdo, (int) ($line['client_id'] ?? 0), $returnId, $lineTotal, $userId);
        }

        erp_sales_sync_returned_quantity_for_order_line($pdo, $lineId);

        if ($ownsTransaction) {
            $pdo->commit();
        }
        return [
            'return_id' => $returnId,
            'return_number' => $returnNumber,
            'order_number' => (string) ($line['order_number'] ?? ''),
            'warehouse_name' => (string) ($warehouse['name'] ?? ''),
        ];
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function erp_sales_loyalty_ensure_account(PDO $pdo, int $clientId): int
{
    if ($clientId <= 0) {
        throw new InvalidArgumentException('Cliente no válido.');
    }

    $stmt = $pdo->prepare('SELECT id FROM erp_customer_loyalty_accounts WHERE client_id = ? LIMIT 1');
    $stmt->execute([$clientId]);
    $accountId = (int) ($stmt->fetchColumn() ?: 0);
    if ($accountId > 0) {
        return $accountId;
    }

    $insert = $pdo->prepare('INSERT INTO erp_customer_loyalty_accounts (client_id, points_balance) VALUES (?, 0)');
    $insert->execute([$clientId]);
    return (int) $pdo->lastInsertId();
}

function erp_sales_adjust_loyalty(PDO $pdo, int $clientId, int $pointsDelta, string $movementType, string $notes, int $userId, ?int $orderId = null, ?int $returnId = null): int
{
    if ($clientId <= 0) {
        throw new InvalidArgumentException('El cliente es obligatorio.');
    }
    if ($pointsDelta === 0) {
        throw new InvalidArgumentException('El ajuste de puntos no puede ser cero.');
    }

    $options = erp_sales_loyalty_movement_options();
    if (!array_key_exists($movementType, $options)) {
        $movementType = 'adjustment';
    }

    $accountId = erp_sales_loyalty_ensure_account($pdo, $clientId);
    $insert = $pdo->prepare("
        INSERT INTO erp_customer_loyalty_movements (account_id, client_id, order_id, return_id, movement_type, points_delta, notes, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $accountId,
        $clientId,
        $orderId,
        $returnId,
        $movementType,
        $pointsDelta,
        $notes !== '' ? $notes : null,
        $userId > 0 ? $userId : null,
    ]);

    $update = $pdo->prepare('UPDATE erp_customer_loyalty_accounts SET points_balance = points_balance + ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $update->execute([$pointsDelta, $accountId]);

    return $accountId;
}

function erp_sales_apply_purchase_loyalty(PDO $pdo, int $clientId, int $orderId, float $totalAmount, int $userId): void
{
    if ($clientId <= 0 || $orderId <= 0) {
        return;
    }
    if (erp_sales_loyalty_movement_exists($pdo, 'purchase_bonus', $orderId, null)) {
        return;
    }

    $points = erp_sales_calculate_loyalty_points($totalAmount);
    if ($points <= 0) {
        return;
    }

    erp_sales_adjust_loyalty(
        $pdo,
        $clientId,
        $points,
        'purchase_bonus',
        'Puntos automáticos por pedido',
        $userId,
        $orderId,
        null
    );
}

function erp_sales_apply_return_loyalty(PDO $pdo, int $clientId, int $returnId, float $totalAmount, int $userId): void
{
    if ($clientId <= 0 || $returnId <= 0) {
        return;
    }
    if (erp_sales_loyalty_movement_exists($pdo, 'return_penalty', null, $returnId)) {
        return;
    }

    $points = erp_sales_calculate_loyalty_points($totalAmount);
    if ($points <= 0) {
        return;
    }

    erp_sales_adjust_loyalty(
        $pdo,
        $clientId,
        -1 * $points,
        'return_penalty',
        'Reversión automática por devolución',
        $userId,
        null,
        $returnId
    );
}

function erp_sales_update_order_status(PDO $pdo, int $orderId, string $status): void
{
    if ($orderId <= 0) {
        throw new InvalidArgumentException('Pedido no válido.');
    }
    if (!array_key_exists($status, erp_sales_status_options())) {
        throw new InvalidArgumentException('Estado de pedido no válido.');
    }

    if (in_array($status, ['cancelled'], true)) {
        erp_sales_release_reservations($pdo, $orderId, 'released');
    }

    $stmt = $pdo->prepare('UPDATE erp_sales_orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $stmt->execute([$status, $orderId]);
}

function erp_sales_update_order_management(PDO $pdo, int $orderId, string $status, string $notes, ?int $warehouseId = null, int $userId = 0): array
{
    $order = erp_sales_fetch_order_detail($pdo, $orderId);
    if (!$order) {
        throw new RuntimeException('El pedido seleccionado no existe.');
    }
    if (!array_key_exists($status, erp_sales_status_options())) {
        throw new InvalidArgumentException('Estado de pedido no válido.');
    }

    $warehouseId = $warehouseId !== null && $warehouseId > 0 ? $warehouseId : null;
    $currentWarehouseId = (int) ($order['warehouse_id'] ?? 0);

    $reservedTotal = 0.0;
    $shippedTotal = 0.0;
    foreach (($order['lines'] ?? []) as $line) {
        $reservedTotal += (float) ($line['reserved_quantity'] ?? 0);
        $shippedTotal += (float) ($line['shipped_quantity'] ?? 0);
    }
    $requiresStock = erp_sales_lines_require_stock($order['lines'] ?? []);

    if ($warehouseId !== $currentWarehouseId) {
        if ($reservedTotal > 0.00001) {
            throw new RuntimeException('No puedes cambiar el almacén mientras el pedido tenga reservas activas.');
        }
        if ($shippedTotal > 0.00001) {
            throw new RuntimeException('No puedes cambiar el almacén de un pedido con expediciones ya registradas.');
        }
    }

    if ($status === 'delivered' && !erp_sales_order_is_fully_shipped($pdo, $orderId)) {
        throw new RuntimeException('No puedes marcar como entregado un pedido que todavía tiene unidades pendientes de expedición.');
    }

    if (in_array($status, ['confirmed', 'prepared'], true) && $requiresStock && $warehouseId === null) {
        throw new InvalidArgumentException('Los pedidos confirmados o preparados con productos inventariables deben indicar almacén de reserva.');
    }

    $stmt = $pdo->prepare('UPDATE erp_sales_orders SET notes = ?, warehouse_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $stmt->execute([
        $notes !== '' ? $notes : null,
        $warehouseId,
        $orderId,
    ]);

    if (in_array($status, ['confirmed', 'prepared'], true) && $requiresStock && $warehouseId !== null) {
        // También cubre el salto borrador → confirmado desde la ficha del pedido.
        erp_sales_reserve_order_stock($pdo, $orderId, $warehouseId, $userId);
    }

    erp_sales_update_order_status($pdo, $orderId, $status);

    return erp_sales_fetch_order_detail($pdo, $orderId) ?: $order;
}

function erp_sales_update_return_management(PDO $pdo, int $returnId, string $status, string $reasonCode, string $notes, ?int $warehouseId = null, int $userId = 0): array
{
    $return = erp_sales_fetch_return_detail($pdo, $returnId);
    if (!$return) {
        throw new RuntimeException('La devolución seleccionada no existe.');
    }

    $statusOptions = erp_sales_return_status_options();
    if (!array_key_exists($status, $statusOptions)) {
        throw new InvalidArgumentException('Estado de devolución no válido.');
    }

    $reasonOptions = erp_sales_return_reason_options();
    if (!array_key_exists($reasonCode, $reasonOptions)) {
        throw new InvalidArgumentException('Motivo de devolución no válido.');
    }

    $currentStatus = (string) ($return['status'] ?? 'requested');
    $currentWarehouseId = (int) ($return['warehouse_id'] ?? 0);
    $warehouseId = $warehouseId !== null && $warehouseId > 0 ? $warehouseId : null;

    $requiresStock = erp_sales_lines_require_stock($return['lines'] ?? []);
    $currentEffectsApplied = in_array($currentStatus, ['received', 'resolved'], true);
    $newEffectsApplied = in_array($status, ['received', 'resolved'], true);
    $currentStockApplied = $requiresStock && $currentEffectsApplied;
    $newStockApplied = $requiresStock && $newEffectsApplied;

    if ($currentStatus === 'rejected' && $status !== 'rejected') {
        throw new RuntimeException('No se puede reabrir una devolución rechazada en esta iteración.');
    }
    if ($currentEffectsApplied && !$newEffectsApplied) {
        throw new RuntimeException('No se puede revertir una devolución que ya aplicó sus efectos.');
    }
    if ($warehouseId !== null && $warehouseId !== $currentWarehouseId && $currentStockApplied) {
        throw new RuntimeException('No se puede cambiar el almacén de una devolución que ya reingresó stock.');
    }
    if ($warehouseId === null && $requiresStock) {
        $warehouseId = $currentWarehouseId;
    }

    if ($requiresStock && $warehouseId <= 0) {
        throw new RuntimeException('La devolución debe tener un almacén de retorno válido.');
    }

    if ($requiresStock) {
        $warehouseStmt = $pdo->prepare('SELECT id FROM erp_warehouses WHERE id = ? LIMIT 1');
        $warehouseStmt->execute([$warehouseId]);
        if (!$warehouseStmt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('El almacén seleccionado no existe.');
        }
    } else {
        $warehouseId = null;
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare("
            UPDATE erp_sales_returns
            SET status = ?,
                reason_code = ?,
                notes = ?,
                warehouse_id = ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $stmt->execute([
            $status,
            $reasonCode,
            $notes !== '' ? $notes : null,
            $warehouseId,
            $returnId,
        ]);

        if (!$currentStockApplied && $newStockApplied) {
            foreach (($return['lines'] ?? []) as $line) {
                if ((int) ($line['is_stock_managed'] ?? 1) !== 1) {
                    continue;
                }
                $movementNote = '[DEVOLUCIÓN ' . (string) ($return['return_number'] ?? '') . '] ' . trim($notes);
                erp_warehouse_register_movement(
                    $pdo,
                    $warehouseId,
                    (int) ($line['product_id'] ?? 0),
                    (float) ($line['quantity'] ?? 0),
                    'return_in',
                    trim($movementNote) !== '' ? trim($movementNote) : (string) ($return['return_number'] ?? ''),
                    $userId,
                    false
                );
            }

        }

        if (!$currentEffectsApplied && $newEffectsApplied) {
            erp_sales_apply_return_loyalty(
                $pdo,
                (int) ($return['client_id'] ?? 0),
                $returnId,
                (float) ($return['total_amount'] ?? 0),
                $userId
            );
        }

        foreach (($return['lines'] ?? []) as $line) {
            erp_sales_sync_returned_quantity_for_order_line($pdo, (int) ($line['order_line_id'] ?? 0));
        }

        $updatedReturn = erp_sales_fetch_return_detail($pdo, $returnId) ?: $return;
        if ($ownsTransaction) {
            $pdo->commit();
        }
        return $updatedReturn;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function erp_sales_fetch_erp_dashboard_data(PDO $pdo): array
{
    $isSqlite = erp_catalog_is_sqlite($pdo);
    $summary = [
        'products_total' => 0,
        'products_active' => 0,
        'warehouses_total' => 0,
        'stock_products' => 0,
        'reservations_active' => 0,
        'orders_pipeline' => 0,
        'orders_pipeline_amount' => 0.0,
        'shipments_open' => 0,
        'returns_open' => 0,
        'warranties_open' => 0,
        'tpv_today' => 0,
    ];

    $summarySql = $isSqlite
        ? "
            SELECT
                (SELECT COUNT(*) FROM erp_products) AS products_total,
                (SELECT COUNT(*) FROM erp_products WHERE is_active = 1) AS products_active,
                (SELECT COUNT(*) FROM erp_warehouses WHERE is_active = 1) AS warehouses_total,
                (SELECT COUNT(DISTINCT s.product_id) FROM erp_stock_balances s INNER JOIN erp_products p ON p.id = s.product_id WHERE p.is_stock_managed = 1 AND s.quantity <> 0) AS stock_products,
                (SELECT COUNT(*) FROM erp_sales_order_reservations r INNER JOIN erp_sales_order_lines l ON l.id = r.order_line_id WHERE r.status = 'active' AND l.is_stock_managed = 1) AS reservations_active,
                (SELECT COUNT(*) FROM erp_sales_orders WHERE status IN ('confirmed', 'prepared')) AS orders_pipeline,
                (SELECT COALESCE(SUM(total_amount), 0) FROM erp_sales_orders WHERE status IN ('confirmed', 'prepared')) AS orders_pipeline_amount,
                (SELECT COUNT(*) FROM erp_shipments WHERE status IN ('prepared', 'dispatched', 'incidence')) AS shipments_open,
                (SELECT COUNT(*) FROM erp_sales_returns WHERE status IN ('requested', 'received')) AS returns_open,
                (SELECT COUNT(*) FROM erp_warranty_cases WHERE status IN ('open', 'review')) AS warranties_open,
                (SELECT COUNT(*) FROM erp_sales_orders WHERE DATE(created_at) = DATE('now') AND notes LIKE '%[TPV]%') AS tpv_today
        "
        : "
            SELECT
                (SELECT COUNT(*) FROM erp_products) AS products_total,
                (SELECT COUNT(*) FROM erp_products WHERE is_active = 1) AS products_active,
                (SELECT COUNT(*) FROM erp_warehouses WHERE is_active = 1) AS warehouses_total,
                (SELECT COUNT(DISTINCT s.product_id) FROM erp_stock_balances s INNER JOIN erp_products p ON p.id = s.product_id WHERE p.is_stock_managed = 1 AND s.quantity <> 0) AS stock_products,
                (SELECT COUNT(*) FROM erp_sales_order_reservations r INNER JOIN erp_sales_order_lines l ON l.id = r.order_line_id WHERE r.status = 'active' AND l.is_stock_managed = 1) AS reservations_active,
                (SELECT COUNT(*) FROM erp_sales_orders WHERE status IN ('confirmed', 'prepared')) AS orders_pipeline,
                (SELECT COALESCE(SUM(total_amount), 0) FROM erp_sales_orders WHERE status IN ('confirmed', 'prepared')) AS orders_pipeline_amount,
                (SELECT COUNT(*) FROM erp_shipments WHERE status IN ('prepared', 'dispatched', 'incidence')) AS shipments_open,
                (SELECT COUNT(*) FROM erp_sales_returns WHERE status IN ('requested', 'received')) AS returns_open,
                (SELECT COUNT(*) FROM erp_warranty_cases WHERE status IN ('open', 'review')) AS warranties_open,
                (SELECT COUNT(*) FROM erp_sales_orders WHERE DATE(created_at) = CURRENT_DATE AND notes LIKE '%[TPV]%') AS tpv_today
        ";
    $stmt = $pdo->query($summarySql);
    $row = $stmt ? ($stmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];
    if ($row) {
        $summary = array_merge($summary, $row);
    }

    $dailySeries = [];
    if ($isSqlite) {
        $seriesStmt = $pdo->query("
            SELECT
                DATE(created_at) AS metric_day,
                COUNT(*) AS orders_count,
                COALESCE(SUM(total_amount), 0) AS orders_amount
            FROM erp_sales_orders
            WHERE created_at >= datetime('now', '-6 day')
            GROUP BY DATE(created_at)
            ORDER BY metric_day ASC
        ");
    } else {
        $seriesStmt = $pdo->query("
            SELECT
                DATE(created_at) AS metric_day,
                COUNT(*) AS orders_count,
                COALESCE(SUM(total_amount), 0) AS orders_amount
            FROM erp_sales_orders
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 DAY)
            GROUP BY DATE(created_at)
            ORDER BY metric_day ASC
        ");
    }
    $dailyMap = [];
    foreach (($seriesStmt ? $seriesStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $item) {
        $dailyMap[(string) ($item['metric_day'] ?? '')] = $item;
    }
    for ($i = 6; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime('-' . $i . ' day'));
        $item = $dailyMap[$day] ?? [];
        $dailySeries[] = [
            'label' => date('d/m', strtotime($day)),
            'orders_count' => (int) ($item['orders_count'] ?? 0),
            'orders_amount' => (float) ($item['orders_amount'] ?? 0),
        ];
    }

    $warehousePressure = [];
    $stmt = $pdo->query("
        SELECT
            w.id,
            w.name,
            w.code,
            u.code AS unit_code,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            u.quantity_precision,
            COALESCE(SUM(s.quantity), 0) AS stock_units,
            COALESCE((
                SELECT SUM(r.quantity)
                FROM erp_sales_order_reservations r
                INNER JOIN erp_sales_order_lines l ON l.id = r.order_line_id
                WHERE r.warehouse_id = w.id
                  AND r.status = 'active'
                  AND l.is_stock_managed = 1
                  AND l.unit_code = u.code
            ), 0) AS reserved_units
        FROM erp_stock_balances s
        INNER JOIN erp_warehouses w ON w.id = s.warehouse_id
        INNER JOIN erp_products p ON p.id = s.product_id AND p.is_stock_managed = 1
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE w.is_active = 1
        GROUP BY w.id, w.name, w.code, u.code, u.name, u.symbol, u.quantity_precision
        ORDER BY reserved_units DESC, stock_units DESC, w.name ASC
    ");
    $warehousePressure = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $topProducts = [];
    $stmt = $pdo->query("
        SELECT
            p.id,
            p.name,
            p.sku,
            ol.unit_code,
            ol.unit_name,
            ol.unit_symbol,
            ol.quantity_precision,
            COALESCE(SUM(ol.quantity), 0) AS sold_units,
            COALESCE(SUM(ol.shipped_quantity), 0) AS shipped_units,
            COALESCE(SUM(ol.returned_quantity), 0) AS returned_units,
            COALESCE(SUM(ol.line_total), 0) AS sales_amount
        FROM erp_products p
        LEFT JOIN erp_sales_order_lines ol ON ol.product_id = p.id
        GROUP BY p.id, p.name, p.sku, ol.unit_code, ol.unit_name, ol.unit_symbol, ol.quantity_precision
        HAVING COALESCE(SUM(ol.quantity), 0) > 0
        ORDER BY sales_amount DESC, p.name ASC
        LIMIT 6
    ");
    $topProducts = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    $focus = [];
    if ($isSqlite) {
        $stmt = $pdo->query("
            SELECT order_id, order_number, client_name, warehouse_name, reserved_age_days
            FROM (
                SELECT
                    o.id AS order_id,
                    o.order_number,
                    c.name AS client_name,
                    w.name AS warehouse_name,
                    CAST((julianday('now') - julianday(MIN(r.created_at))) AS INTEGER) AS reserved_age_days
                FROM erp_sales_order_reservations r
                INNER JOIN erp_sales_orders o ON o.id = r.order_id
                LEFT JOIN clients c ON c.id = o.client_id
                LEFT JOIN erp_warehouses w ON w.id = r.warehouse_id
                WHERE r.status = 'active'
                GROUP BY o.id, o.order_number, c.name, w.name
            ) t
            WHERE reserved_age_days >= 2
            ORDER BY reserved_age_days DESC, order_number ASC
            LIMIT 4
        ");
    } else {
        $stmt = $pdo->query("
            SELECT
                o.id AS order_id,
                o.order_number,
                c.name AS client_name,
                w.name AS warehouse_name,
                TIMESTAMPDIFF(DAY, MIN(r.created_at), NOW()) AS reserved_age_days
            FROM erp_sales_order_reservations r
            INNER JOIN erp_sales_orders o ON o.id = r.order_id
            LEFT JOIN clients c ON c.id = o.client_id
            LEFT JOIN erp_warehouses w ON w.id = r.warehouse_id
            WHERE r.status = 'active'
            GROUP BY o.id, o.order_number, c.name, w.name
            HAVING reserved_age_days >= 2
            ORDER BY reserved_age_days DESC, o.order_number ASC
            LIMIT 4
        ");
    }
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $focus[] = [
            'type' => 'reservation',
            'title' => 'Reserva antigua',
            'primary' => (string) ($row['order_number'] ?? ''),
            'secondary' => trim((string) (($row['client_name'] ?? '') . ' · ' . ($row['warehouse_name'] ?? ''))),
            'badge' => (string) ((int) ($row['reserved_age_days'] ?? 0)) . ' días',
            'href' => 'admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) ($row['order_id'] ?? 0),
        ];
    }

    $stmt = $pdo->query("
        SELECT id, order_number, client_name, created_at
        FROM (
            SELECT
                o.id,
                o.order_number,
                c.name AS client_name,
                o.created_at
            FROM erp_sales_orders o
            LEFT JOIN clients c ON c.id = o.client_id
            WHERE o.status = 'prepared'
        ) t
        ORDER BY created_at ASC
        LIMIT 4
    ");
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $focus[] = [
            'type' => 'order',
            'title' => 'Pedido preparado',
            'primary' => (string) ($row['order_number'] ?? ''),
            'secondary' => (string) ($row['client_name'] ?? 'Cliente'),
            'badge' => 'Preparado',
            'href' => 'admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) ($row['id'] ?? 0),
        ];
    }

    $stmt = $pdo->query("
        SELECT id, return_number, order_number, status
        FROM (
            SELECT
                r.id,
                r.return_number,
                o.order_number,
                r.status
            FROM erp_sales_returns r
            INNER JOIN erp_sales_orders o ON o.id = r.order_id
            WHERE r.status IN ('requested', 'received')
        ) t
        ORDER BY id DESC
        LIMIT 4
    ");
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $focus[] = [
            'type' => 'return',
            'title' => 'Devolución abierta',
            'primary' => (string) ($row['return_number'] ?? ''),
            'secondary' => (string) ('Pedido ' . ($row['order_number'] ?? '')),
            'badge' => erp_sales_return_status_label((string) ($row['status'] ?? 'requested')),
            'href' => 'admin.php?view=erp_log_ventas_devoluciones&open_detail=return&return_id=' . (int) ($row['id'] ?? 0),
        ];
    }

    $stmt = $pdo->query("
        SELECT id, shipment_number, order_number, status
        FROM (
            SELECT
                s.id,
                s.shipment_number,
                o.order_number,
                s.status
            FROM erp_shipments s
            INNER JOIN erp_sales_orders o ON o.id = s.order_id
            WHERE s.status IN ('prepared', 'incidence')
        ) t
        ORDER BY id DESC
        LIMIT 4
    ");
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $focus[] = [
            'type' => 'shipment',
            'title' => 'Expedición activa',
            'primary' => (string) ($row['shipment_number'] ?? ''),
            'secondary' => (string) ('Pedido ' . ($row['order_number'] ?? '')),
            'badge' => erp_shipping_status_label((string) ($row['status'] ?? 'prepared')),
            'href' => 'admin.php?view=erp_log_env_trazabilidad&open_detail=shipment&shipment_id=' . (int) ($row['id'] ?? 0),
        ];
    }

    $recentActivity = [];
    $ordersActivity = $pdo->query("
        SELECT id, order_number AS ref_code, created_at, total_amount, 'pedido' AS activity_type
        FROM erp_sales_orders
        ORDER BY created_at DESC, id DESC
        LIMIT 4
    ");
    foreach (($ordersActivity ? $ordersActivity->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $recentActivity[] = [
            'type' => 'pedido',
            'ref' => (string) ($row['ref_code'] ?? ''),
            'meta' => number_format((float) ($row['total_amount'] ?? 0), 2, ',', '.') . ' EUR',
            'created_at' => (string) ($row['created_at'] ?? ''),
            'href' => 'admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) ($row['id'] ?? 0),
        ];
    }
    $shipmentsActivity = $pdo->query("
        SELECT id, shipment_number AS ref_code, created_at, status, 'expedicion' AS activity_type
        FROM erp_shipments
        ORDER BY created_at DESC, id DESC
        LIMIT 4
    ");
    foreach (($shipmentsActivity ? $shipmentsActivity->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $recentActivity[] = [
            'type' => 'expedicion',
            'ref' => (string) ($row['ref_code'] ?? ''),
            'meta' => erp_shipping_status_label((string) ($row['status'] ?? 'prepared')),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'href' => 'admin.php?view=erp_log_env_trazabilidad&open_detail=shipment&shipment_id=' . (int) ($row['id'] ?? 0),
        ];
    }
    $returnsActivity = $pdo->query("
        SELECT id, return_number AS ref_code, created_at, status, 'devolucion' AS activity_type
        FROM erp_sales_returns
        ORDER BY created_at DESC, id DESC
        LIMIT 4
    ");
    foreach (($returnsActivity ? $returnsActivity->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
        $recentActivity[] = [
            'type' => 'devolucion',
            'ref' => (string) ($row['ref_code'] ?? ''),
            'meta' => erp_sales_return_status_label((string) ($row['status'] ?? 'requested')),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'href' => 'admin.php?view=erp_log_ventas_devoluciones&open_detail=return&return_id=' . (int) ($row['id'] ?? 0),
        ];
    }
    usort($recentActivity, static function (array $a, array $b): int {
        return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
    });
    $recentActivity = array_slice($recentActivity, 0, 8);

    return [
        'summary' => $summary,
        'daily_series' => $dailySeries,
        'warehouse_pressure' => $warehousePressure,
        'top_products' => $topProducts,
        'focus' => array_slice($focus, 0, 8),
        'recent_activity' => $recentActivity,
    ];
}

function erp_sales_fetch_integrity_snapshot(PDO $pdo): array
{
    $snapshot = [
        'critical_count' => 0,
        'warning_count' => 0,
        'issues' => [],
    ];

    $stmt = $pdo->query("
        SELECT
            ol.id AS order_line_id,
            ol.order_id,
            o.order_number,
            o.status AS order_status,
            ol.product_name,
            ol.sku,
            ol.is_stock_managed,
            ol.quantity,
            ol.reserved_quantity,
            ol.shipped_quantity,
            ol.returned_quantity,
            ol.unit_symbol,
            ol.quantity_precision,
            COALESCE((
                SELECT SUM(r.quantity)
                FROM erp_sales_order_reservations r
                WHERE r.order_line_id = ol.id AND r.status = 'active'
            ), 0) AS actual_reserved_quantity,
            COALESCE((
                SELECT SUM(sl.quantity)
                FROM erp_shipment_lines sl
                WHERE sl.order_line_id = ol.id
            ), 0) AS actual_shipped_quantity,
            COALESCE((
                SELECT SUM(rl.quantity)
                FROM erp_sales_return_lines rl
                INNER JOIN erp_sales_returns sr ON sr.id = rl.return_id
                WHERE rl.order_line_id = ol.id
                  AND sr.status <> 'rejected'
            ), 0) AS actual_returned_quantity
        FROM erp_sales_order_lines ol
        INNER JOIN erp_sales_orders o ON o.id = ol.order_id
        ORDER BY o.id DESC, ol.id ASC
    ");
    $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

    foreach ($rows as $row) {
        $ordered = (float) ($row['quantity'] ?? 0);
        $storedReserved = (float) ($row['reserved_quantity'] ?? 0);
        $storedShipped = (float) ($row['shipped_quantity'] ?? 0);
        $storedReturned = (float) ($row['returned_quantity'] ?? 0);
        $actualReserved = (float) ($row['actual_reserved_quantity'] ?? 0);
        $actualShipped = (float) ($row['actual_shipped_quantity'] ?? 0);
        $actualReturned = (float) ($row['actual_returned_quantity'] ?? 0);
        $quantityPrecision = (int) ($row['quantity_precision'] ?? 2);
        $unitSymbol = (string) ($row['unit_symbol'] ?? '');
        $isStockManaged = (int) ($row['is_stock_managed'] ?? 1) === 1;
        $pending = $isStockManaged ? max(0.0, $ordered - $actualShipped) : 0.0;
        $href = 'admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) ($row['order_id'] ?? 0);

        if (abs($storedReserved - $actualReserved) > 0.00001 || abs($storedShipped - $actualShipped) > 0.00001 || abs($storedReturned - $actualReturned) > 0.00001) {
            $snapshot['warning_count']++;
            $snapshot['issues'][] = [
                'severity' => 'warning',
                'title' => 'Métrica derivada desalineada',
                'primary' => (string) ($row['order_number'] ?? ''),
                'detail' => trim((string) (($row['product_name'] ?? '') . ' · ' . ($row['sku'] ?? ''))),
                'badge' => 'Sincronizar',
                'href' => $href,
            ];
        }

        if ($actualReserved > $ordered + 0.00001 || $actualShipped > $ordered + 0.00001 || $actualReturned > $ordered + 0.00001 || ($isStockManaged && $actualReturned > $actualShipped + 0.00001)) {
            $snapshot['critical_count']++;
            $snapshot['issues'][] = [
                'severity' => 'critical',
                'title' => 'Cantidades incompatibles',
                'primary' => (string) ($row['order_number'] ?? ''),
                'detail' => trim((string) (($row['product_name'] ?? '') . ' · pedidas ' . erp_catalog_format_quantity($ordered, $quantityPrecision, $unitSymbol) . ' / reservadas ' . erp_catalog_format_quantity($actualReserved, $quantityPrecision, $unitSymbol) . ' / expedidas ' . erp_catalog_format_quantity($actualShipped, $quantityPrecision, $unitSymbol) . ' / devueltas ' . erp_catalog_format_quantity($actualReturned, $quantityPrecision, $unitSymbol))),
                'badge' => 'Crítico',
                'href' => $href,
            ];
        }

        if ($isStockManaged && (string) ($row['order_status'] ?? '') === 'delivered' && $pending > 0.00001) {
            $snapshot['critical_count']++;
            $snapshot['issues'][] = [
                'severity' => 'critical',
                'title' => 'Pedido entregado con pendiente',
                'primary' => (string) ($row['order_number'] ?? ''),
                'detail' => trim((string) (($row['product_name'] ?? '') . ' · pendientes ' . erp_catalog_format_quantity($pending, $quantityPrecision, $unitSymbol))),
                'badge' => 'Estado inválido',
                'href' => $href,
            ];
        }
    }

    $stmt = $pdo->query("
        SELECT
            o.id AS order_id,
            o.order_number,
            c.name AS client_name,
            w.name AS warehouse_name,
            MIN(r.created_at) AS first_reserved_at
        FROM erp_sales_order_reservations r
        INNER JOIN erp_sales_orders o ON o.id = r.order_id
        LEFT JOIN clients c ON c.id = o.client_id
        LEFT JOIN erp_warehouses w ON w.id = r.warehouse_id
        WHERE r.status = 'active'
        GROUP BY o.id, o.order_number, c.name, w.name
    ");
    $reservationRows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($reservationRows as $row) {
        $createdAt = trim((string) ($row['first_reserved_at'] ?? ''));
        $ageDays = $createdAt !== '' ? (int) floor((time() - (strtotime($createdAt) ?: time())) / 86400) : 0;
        if ($ageDays >= 3) {
            $snapshot['warning_count']++;
            $snapshot['issues'][] = [
                'severity' => 'warning',
                'title' => 'Reserva envejecida',
                'primary' => (string) ($row['order_number'] ?? ''),
                'detail' => trim((string) (($row['client_name'] ?? 'Cliente') . ' · ' . ($row['warehouse_name'] ?? 'Sin almacén'))),
                'badge' => $ageDays . ' días',
                'href' => 'admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) ($row['order_id'] ?? 0),
            ];
        }
    }

    $stmt = $pdo->query("
        SELECT s.id, s.shipment_number, s.status, s.shipped_at, s.delivered_at
        FROM erp_shipments s
        WHERE s.status IN ('dispatched', 'delivered')
        ORDER BY s.id DESC
    ");
    $shipmentRows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($shipmentRows as $row) {
        $status = (string) ($row['status'] ?? '');
        $shippedAt = trim((string) ($row['shipped_at'] ?? ''));
        $deliveredAt = trim((string) ($row['delivered_at'] ?? ''));
        if (($status === 'dispatched' && $shippedAt === '') || ($status === 'delivered' && ($shippedAt === '' || $deliveredAt === ''))) {
            $snapshot['warning_count']++;
            $snapshot['issues'][] = [
                'severity' => 'warning',
                'title' => 'Expedición sin hitos completos',
                'primary' => (string) ($row['shipment_number'] ?? ''),
                'detail' => erp_shipping_status_label($status),
                'badge' => 'Timestamps',
                'href' => 'admin.php?view=erp_log_env_trazabilidad&open_detail=shipment&shipment_id=' . (int) ($row['id'] ?? 0),
            ];
        }
    }

    $snapshot['issues'] = array_slice($snapshot['issues'], 0, 12);
    return $snapshot;
}

function erp_sales_run_integrity_audit(PDO $pdo, int $userId = 0): array
{
    $result = [
        'lines_repaired' => 0,
        'orders_released' => 0,
        'orders_progressed' => 0,
        'active_issues' => 0,
        'critical_issues' => 0,
        'warning_issues' => 0,
    ];

    $stmt = $pdo->query('SELECT id, order_id, reserved_quantity, shipped_quantity, returned_quantity FROM erp_sales_order_lines ORDER BY id ASC');
    $lineRows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($lineRows as $row) {
        $orderLineId = (int) ($row['id'] ?? 0);
        if ($orderLineId <= 0) {
            continue;
        }

        $storedReserved = (float) ($row['reserved_quantity'] ?? 0);
        $storedShipped = (float) ($row['shipped_quantity'] ?? 0);
        $storedReturned = (float) ($row['returned_quantity'] ?? 0);
        $actualReserved = erp_sales_get_reserved_quantity_for_order_line($pdo, $orderLineId);
        $actualShipped = erp_sales_get_shipped_quantity_for_order_line($pdo, $orderLineId);
        $actualReturned = erp_sales_get_returned_quantity_for_order_line($pdo, $orderLineId);

        if (abs($storedReserved - $actualReserved) > 0.00001) {
            erp_sales_sync_reserved_quantity_for_order_line($pdo, $orderLineId);
            $result['lines_repaired']++;
        }
        if (abs($storedShipped - $actualShipped) > 0.00001) {
            erp_sales_sync_shipped_quantity_for_order_line($pdo, $orderLineId);
            $result['lines_repaired']++;
        }
        if (abs($storedReturned - $actualReturned) > 0.00001) {
            erp_sales_sync_returned_quantity_for_order_line($pdo, $orderLineId);
            $result['lines_repaired']++;
        }
    }

    $stmt = $pdo->query('SELECT id, status FROM erp_sales_orders ORDER BY id ASC');
    $orderRows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($orderRows as $row) {
        $orderId = (int) ($row['id'] ?? 0);
        $status = (string) ($row['status'] ?? 'draft');
        if ($orderId <= 0) {
            continue;
        }

        $activeReservationsStmt = $pdo->prepare("SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ? AND status = 'active'");
        $activeReservationsStmt->execute([$orderId]);
        $activeReservations = (int) ($activeReservationsStmt->fetchColumn() ?: 0);

        if (($status === 'cancelled' || erp_sales_order_is_fully_shipped($pdo, $orderId)) && $activeReservations > 0) {
            erp_sales_release_reservations($pdo, $orderId, 'released');
            $result['orders_released']++;
        }

        if (
            in_array($status, ['confirmed', 'prepared'], true)
            && erp_sales_order_has_stock_managed_lines($pdo, $orderId)
            && erp_sales_order_is_fully_shipped($pdo, $orderId)
        ) {
            erp_sales_update_order_status($pdo, $orderId, 'shipped');
            $result['orders_progressed']++;
        }
    }

    $snapshot = erp_sales_fetch_integrity_snapshot($pdo);
    $result['active_issues'] = count($snapshot['issues'] ?? []);
    $result['critical_issues'] = (int) ($snapshot['critical_count'] ?? 0);
    $result['warning_issues'] = (int) ($snapshot['warning_count'] ?? 0);

    return $result;
}
