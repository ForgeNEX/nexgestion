<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../erp_logistica_ventas/lib.php';
require_once __DIR__ . '/../erp_logistica_almacenes/lib.php';

function erp_shipping_table_exists(PDO $pdo, string $table): bool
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

function erp_shipping_ensure_multi_shipment_schema(PDO $pdo): void
{
    if (!erp_shipping_table_exists($pdo, 'erp_shipments')) {
        return;
    }

    if (erp_catalog_is_sqlite($pdo)) {
        $stmt = $pdo->prepare("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'erp_shipments' LIMIT 1");
        $stmt->execute();
        $createSql = (string) ($stmt->fetchColumn() ?: '');
        if ($createSql === '' || stripos($createSql, 'order_id INTEGER NOT NULL UNIQUE') === false) {
            return;
        }

        $pdo->exec('ALTER TABLE erp_shipments RENAME TO erp_shipments_legacy');
        $pdo->exec("
            CREATE TABLE erp_shipments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                shipment_number TEXT NOT NULL UNIQUE,
                order_id INTEGER NOT NULL,
                warehouse_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'prepared',
                carrier TEXT NULL,
                tracking_code TEXT NULL,
                notes TEXT NULL,
                shipped_at TEXT NULL,
                delivered_at TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            INSERT INTO erp_shipments (id, shipment_number, order_id, warehouse_id, status, carrier, tracking_code, notes, shipped_at, delivered_at, created_by_user_id, created_at, updated_at)
            SELECT id, shipment_number, order_id, warehouse_id, status, carrier, tracking_code, notes, shipped_at, delivered_at, created_by_user_id, created_at, updated_at
            FROM erp_shipments_legacy
        ");
        $pdo->exec('DROP TABLE erp_shipments_legacy');
        return;
    }

    $stmt = $pdo->query("SHOW INDEX FROM erp_shipments WHERE Non_unique = 0");
    $indexes = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    foreach ($indexes as $index) {
        $column = (string) ($index['Column_name'] ?? '');
        $keyName = (string) ($index['Key_name'] ?? '');
        if ($column === 'order_id' && $keyName !== 'PRIMARY') {
            $pdo->exec('ALTER TABLE erp_shipments DROP INDEX `' . str_replace('`', '``', $keyName) . '`');
        }
    }
}

function erp_shipping_ensure_schema(PDO $pdo): void
{
    erp_sales_ensure_schema($pdo);
    erp_warehouse_ensure_schema($pdo);
    $sqlite = erp_catalog_is_sqlite($pdo);

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_shipments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                shipment_number TEXT NOT NULL UNIQUE,
                order_id INTEGER NOT NULL,
                warehouse_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'prepared',
                carrier TEXT NULL,
                tracking_code TEXT NULL,
                notes TEXT NULL,
                shipped_at TEXT NULL,
                delivered_at TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_shipment_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                shipment_id INTEGER NOT NULL,
                order_line_id INTEGER NOT NULL,
                source_location_id INTEGER NULL,
                product_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                sku TEXT NOT NULL,
                unit_code TEXT NOT NULL DEFAULT 'unit',
                unit_name TEXT NOT NULL DEFAULT 'Unidad',
                unit_symbol TEXT NOT NULL DEFAULT 'ud',
                quantity_precision INTEGER NOT NULL DEFAULT 2,
                quantity NUMERIC NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE CASCADE,
                FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE CASCADE,
                FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE SET NULL,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_warranty_cases (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                case_number TEXT NOT NULL UNIQUE,
                order_id INTEGER NOT NULL,
                shipment_id INTEGER NULL,
                client_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'open',
                issue_type TEXT NOT NULL DEFAULT 'general',
                notes TEXT NULL,
                resolution_notes TEXT NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
                FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE SET NULL
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_delivery_notes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                delivery_note_number TEXT NOT NULL UNIQUE,
                shipment_id INTEGER NOT NULL UNIQUE,
                order_id INTEGER NOT NULL,
                client_id INTEGER NOT NULL,
                warehouse_id INTEGER NOT NULL,
                notes TEXT NULL,
                issued_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE RESTRICT,
                FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE RESTRICT,
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_delivery_note_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                delivery_note_id INTEGER NOT NULL,
                shipment_line_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                sku TEXT NOT NULL,
                unit_code TEXT NOT NULL DEFAULT 'unit',
                unit_name TEXT NOT NULL DEFAULT 'Unidad',
                unit_symbol TEXT NOT NULL DEFAULT 'ud',
                quantity_precision INTEGER NOT NULL DEFAULT 2,
                quantity NUMERIC NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (delivery_note_id) REFERENCES erp_sales_delivery_notes(id) ON DELETE CASCADE,
                FOREIGN KEY (shipment_line_id) REFERENCES erp_shipment_lines(id) ON DELETE RESTRICT
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_shipments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                shipment_number VARCHAR(60) NOT NULL UNIQUE,
                order_id INT NOT NULL,
                warehouse_id INT NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'prepared',
                carrier VARCHAR(120) NULL,
                tracking_code VARCHAR(120) NULL,
                notes VARCHAR(255) NULL,
                shipped_at DATETIME NULL,
                delivered_at DATETIME NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_shipments_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_shipments_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
                INDEX idx_erp_shipments_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_shipment_lines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                shipment_id INT NOT NULL,
                order_line_id INT NOT NULL,
                source_location_id INT NULL,
                product_id INT NOT NULL,
                product_name VARCHAR(190) NOT NULL,
                sku VARCHAR(120) NOT NULL,
                unit_code VARCHAR(40) NOT NULL DEFAULT 'unit',
                unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
                unit_symbol VARCHAR(40) NOT NULL DEFAULT 'ud',
                quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_shipment_lines_shipment FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_shipment_lines_order_line FOREIGN KEY (order_line_id) REFERENCES erp_sales_order_lines(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_shipment_lines_source_location FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE SET NULL,
                CONSTRAINT fk_erp_shipment_lines_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT,
                INDEX idx_erp_shipment_lines_source_location (source_location_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_warranty_cases (
                id INT AUTO_INCREMENT PRIMARY KEY,
                case_number VARCHAR(60) NOT NULL UNIQUE,
                order_id INT NOT NULL,
                shipment_id INT NULL,
                client_id INT NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'open',
                issue_type VARCHAR(60) NOT NULL DEFAULT 'general',
                notes MEDIUMTEXT NULL,
                resolution_notes MEDIUMTEXT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_warranty_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_warranty_shipment FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE SET NULL,
                INDEX idx_erp_warranty_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_delivery_notes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                delivery_note_number VARCHAR(60) NOT NULL UNIQUE,
                shipment_id INT NOT NULL UNIQUE,
                order_id INT NOT NULL,
                client_id INT NOT NULL,
                warehouse_id INT NOT NULL,
                notes MEDIUMTEXT NULL,
                issued_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_delivery_note_shipment FOREIGN KEY (shipment_id) REFERENCES erp_shipments(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_delivery_note_order FOREIGN KEY (order_id) REFERENCES erp_sales_orders(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_delivery_note_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT,
                INDEX idx_erp_delivery_note_client (client_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_sales_delivery_note_lines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                delivery_note_id INT NOT NULL,
                shipment_line_id INT NOT NULL,
                product_id INT NOT NULL,
                product_name VARCHAR(190) NOT NULL,
                sku VARCHAR(120) NOT NULL,
                unit_code VARCHAR(40) NOT NULL DEFAULT 'unit',
                unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
                unit_symbol VARCHAR(40) NOT NULL DEFAULT 'ud',
                quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_delivery_note_line_header FOREIGN KEY (delivery_note_id) REFERENCES erp_sales_delivery_notes(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_delivery_note_line_shipment FOREIGN KEY (shipment_line_id) REFERENCES erp_shipment_lines(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    erp_shipping_ensure_multi_shipment_schema($pdo);

    if (!erp_warehouse_column_exists($pdo, 'erp_shipment_lines', 'source_location_id')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? "ALTER TABLE erp_shipment_lines ADD COLUMN source_location_id INTEGER NULL"
            : "ALTER TABLE erp_shipment_lines ADD COLUMN source_location_id INT NULL AFTER order_line_id"
        );
    }

    $quantityColumns = $sqlite
        ? ['unit_code' => "TEXT NOT NULL DEFAULT 'unit'", 'unit_name' => "TEXT NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "TEXT NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'INTEGER NOT NULL DEFAULT 2']
        : ['unit_code' => "VARCHAR(40) NOT NULL DEFAULT 'unit'", 'unit_name' => "VARCHAR(120) NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "VARCHAR(40) NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'TINYINT UNSIGNED NOT NULL DEFAULT 2'];
    foreach (['erp_shipment_lines', 'erp_sales_delivery_note_lines'] as $table) {
        foreach ($quantityColumns as $column => $definition) {
            if (!erp_warehouse_column_exists($pdo, $table, $column)) {
                $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
            }
        }
    }

    if ($sqlite) {
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_erp_shipments_status ON erp_shipments(status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_erp_shipments_order ON erp_shipments(order_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_erp_shipment_lines_source_location ON erp_shipment_lines(source_location_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_erp_warranty_status ON erp_warranty_cases(status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_erp_delivery_note_client ON erp_sales_delivery_notes(client_id)');
    }
}

function erp_shipping_status_options(): array
{
    return [
        'prepared' => 'Preparado',
        'dispatched' => 'Expedido',
        'delivered' => 'Entregado',
        'incidence' => 'Incidencia',
    ];
}

function erp_shipping_status_label(string $status): string
{
    $options = erp_shipping_status_options();
    return $options[$status] ?? ucfirst($status);
}

function erp_shipping_warranty_status_options(): array
{
    return [
        'open' => 'Abierta',
        'review' => 'En revisión',
        'resolved' => 'Resuelta',
        'rejected' => 'Rechazada',
    ];
}

function erp_shipping_warranty_status_label(string $status): string
{
    $options = erp_shipping_warranty_status_options();
    return $options[$status] ?? ucfirst($status);
}

function erp_shipping_issue_type_options(): array
{
    return [
        'general' => 'General',
        'damage' => 'Daño en transporte',
        'missing' => 'Faltante',
        'return' => 'Devolución',
        'quality' => 'Calidad',
    ];
}

function erp_shipping_issue_type_label(string $issueType): string
{
    $options = erp_shipping_issue_type_options();
    return $options[$issueType] ?? ucfirst(str_replace('_', ' ', $issueType));
}

function erp_shipping_next_number(PDO $pdo): string
{
    $year = date('Y');
    $prefix = 'ENV-' . $year . '-';
    $stmt = $pdo->prepare('SELECT shipment_number FROM erp_shipments WHERE shipment_number LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) ($stmt->fetchColumn() ?: '');
    $seq = 1;
    if ($last !== '' && preg_match('/^ENV-\d{4}-(\d+)$/', $last, $matches)) {
        $seq = ((int) $matches[1]) + 1;
    }
    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function erp_shipping_next_warranty_number(PDO $pdo): string
{
    $year = date('Y');
    $prefix = 'GAR-' . $year . '-';
    $stmt = $pdo->prepare('SELECT case_number FROM erp_warranty_cases WHERE case_number LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) ($stmt->fetchColumn() ?: '');
    $seq = 1;
    if ($last !== '' && preg_match('/^GAR-\d{4}-(\d+)$/', $last, $matches)) {
        $seq = ((int) $matches[1]) + 1;
    }
    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function erp_shipping_next_delivery_note_number(PDO $pdo): string
{
    $year = date('Y');
    $prefix = 'ALB-' . $year . '-';
    $stmt = $pdo->prepare('SELECT delivery_note_number FROM erp_sales_delivery_notes WHERE delivery_note_number LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) ($stmt->fetchColumn() ?: '');
    $seq = 1;
    if ($last !== '' && preg_match('/^ALB-\\d{4}-(\\d+)$/', $last, $matches)) {
        $seq = ((int) $matches[1]) + 1;
    }
    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function erp_shipping_fetch_ready_orders(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            o.id,
            o.client_id,
            o.order_number,
            o.status,
            o.total_amount,
            o.created_at,
            c.name AS client_name,
            COUNT(l.id) AS lines_count,
            SUM(CASE WHEN (l.quantity - l.shipped_quantity) > 0 THEN 1 ELSE 0 END) AS pending_lines_count
        FROM erp_sales_orders o
        LEFT JOIN clients c ON c.id = o.client_id
        INNER JOIN erp_sales_order_lines l ON l.order_id = o.id AND l.is_stock_managed = 1
        WHERE o.status IN ('confirmed', 'prepared')
        GROUP BY o.id
        HAVING SUM(CASE WHEN (l.quantity - l.shipped_quantity) > 0 THEN 1 ELSE 0 END) > 0
        ORDER BY o.created_at DESC, o.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_shipping_fetch_shipments(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            s.*,
            o.client_id,
            o.order_number,
            o.total_amount,
            c.name AS client_name,
            w.name AS warehouse_name,
            w.code AS warehouse_code,
            COUNT(sl.id) AS lines_count
        FROM erp_shipments s
        INNER JOIN erp_sales_orders o ON o.id = s.order_id
        LEFT JOIN clients c ON c.id = o.client_id
        INNER JOIN erp_warehouses w ON w.id = s.warehouse_id
        LEFT JOIN erp_shipment_lines sl ON sl.shipment_id = s.id
        GROUP BY s.id
        ORDER BY s.created_at DESC, s.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_shipping_fetch_shipment_detail(PDO $pdo, int $shipmentId): ?array
{
    if ($shipmentId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT
            s.*,
            o.client_id,
            o.order_number,
            o.status AS order_status,
            o.total_amount,
            c.name AS client_name,
            c.email AS client_email,
            w.name AS warehouse_name,
            w.code AS warehouse_code
        FROM erp_shipments s
        INNER JOIN erp_sales_orders o ON o.id = s.order_id
        LEFT JOIN clients c ON c.id = o.client_id
        INNER JOIN erp_warehouses w ON w.id = s.warehouse_id
        WHERE s.id = ?
        LIMIT 1
    ");
    $stmt->execute([$shipmentId]);
    $shipment = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$shipment) {
        return null;
    }

    $lineStmt = $pdo->prepare("
        SELECT
            sl.*,
            ol.quantity AS ordered_quantity,
            ol.shipped_quantity,
            ol.returned_quantity,
            l.code AS source_location_code,
            l.name AS source_location_name
        FROM erp_shipment_lines sl
        INNER JOIN erp_sales_order_lines ol ON ol.id = sl.order_line_id
        LEFT JOIN erp_warehouse_locations l ON l.id = sl.source_location_id
        WHERE sl.shipment_id = ?
        ORDER BY sl.id ASC
    ");
    $lineStmt->execute([$shipmentId]);
    $shipment['lines'] = $lineStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $deliveryStmt = $pdo->prepare('SELECT id, delivery_note_number, issued_at FROM erp_sales_delivery_notes WHERE shipment_id = ? LIMIT 1');
    $deliveryStmt->execute([$shipmentId]);
    $shipment['delivery_note'] = $deliveryStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    return $shipment;
}

function erp_shipping_fetch_delivery_notes(PDO $pdo): array
{
    $stmt = $pdo->query("\n        SELECT d.*, s.shipment_number, s.status AS shipment_status, o.order_number, c.name AS client_name, w.name AS warehouse_name,\n               COUNT(dl.id) AS lines_count\n        FROM erp_sales_delivery_notes d\n        INNER JOIN erp_shipments s ON s.id = d.shipment_id\n        INNER JOIN erp_sales_orders o ON o.id = d.order_id\n        LEFT JOIN clients c ON c.id = d.client_id\n        INNER JOIN erp_warehouses w ON w.id = d.warehouse_id\n        LEFT JOIN erp_sales_delivery_note_lines dl ON dl.delivery_note_id = d.id\n        GROUP BY d.id\n        ORDER BY d.issued_at DESC, d.id DESC\n    ");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_shipping_fetch_delivery_note_detail(PDO $pdo, int $deliveryNoteId): ?array
{
    if ($deliveryNoteId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("\n        SELECT d.*, s.shipment_number, s.carrier, s.tracking_code, s.shipped_at, s.delivered_at,\n               o.order_number, c.name AS client_name, c.email AS client_email, w.name AS warehouse_name, w.code AS warehouse_code\n        FROM erp_sales_delivery_notes d\n        INNER JOIN erp_shipments s ON s.id = d.shipment_id\n        INNER JOIN erp_sales_orders o ON o.id = d.order_id\n        LEFT JOIN clients c ON c.id = d.client_id\n        INNER JOIN erp_warehouses w ON w.id = d.warehouse_id\n        WHERE d.id = ?\n        LIMIT 1\n    ");
    $stmt->execute([$deliveryNoteId]);
    $deliveryNote = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$deliveryNote) {
        return null;
    }
    $lines = $pdo->prepare('SELECT * FROM erp_sales_delivery_note_lines WHERE delivery_note_id = ? ORDER BY id ASC');
    $lines->execute([$deliveryNoteId]);
    $deliveryNote['lines'] = $lines->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return $deliveryNote;
}

function erp_shipping_create_delivery_note(PDO $pdo, int $shipmentId, int $userId = 0): array
{
    $shipment = erp_shipping_fetch_shipment_detail($pdo, $shipmentId);
    if (!$shipment) {
        throw new RuntimeException('La expedición seleccionada no existe.');
    }
    if (!in_array((string) ($shipment['status'] ?? ''), ['dispatched', 'delivered'], true)) {
        throw new RuntimeException('Solo se puede generar un albarán desde una expedición enviada o entregada.');
    }
    if (($shipment['delivery_note'] ?? null) !== null) {
        return $shipment['delivery_note'];
    }
    if (($shipment['lines'] ?? []) === []) {
        throw new RuntimeException('La expedición no contiene líneas para documentar.');
    }

    $number = erp_shipping_next_delivery_note_number($pdo);
    $insert = $pdo->prepare('INSERT INTO erp_sales_delivery_notes (delivery_note_number, shipment_id, order_id, client_id, warehouse_id, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?)');
    $insert->execute([$number, $shipmentId, (int) $shipment['order_id'], (int) $shipment['client_id'], (int) $shipment['warehouse_id'], $userId > 0 ? $userId : null]);
    $deliveryNoteId = (int) $pdo->lastInsertId();
    $lineInsert = $pdo->prepare('INSERT INTO erp_sales_delivery_note_lines (delivery_note_id, shipment_line_id, product_id, product_name, sku, unit_code, unit_name, unit_symbol, quantity_precision, quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($shipment['lines'] as $line) {
        $lineInsert->execute([$deliveryNoteId, (int) $line['id'], (int) $line['product_id'], (string) $line['product_name'], (string) $line['sku'], (string) ($line['unit_code'] ?? 'unit'), (string) ($line['unit_name'] ?? 'Unidad'), (string) ($line['unit_symbol'] ?? 'ud'), (int) ($line['quantity_precision'] ?? 2), (float) $line['quantity']]);
    }

    return ['id' => $deliveryNoteId, 'delivery_note_number' => $number, 'shipment_id' => $shipmentId, 'issued_at' => date('Y-m-d H:i:s')];
}

function erp_shipping_fetch_warranty_cases_for_shipment(PDO $pdo, int $shipmentId): array
{
    if ($shipmentId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT
            g.*,
            o.order_number,
            c.name AS client_name
        FROM erp_warranty_cases g
        INNER JOIN erp_sales_orders o ON o.id = g.order_id
        LEFT JOIN clients c ON c.id = g.client_id
        WHERE g.shipment_id = ?
        ORDER BY g.created_at DESC, g.id DESC
    ");
    $stmt->execute([$shipmentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function erp_shipping_fetch_shipment_options(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            s.id,
            s.shipment_number,
            o.order_number,
            c.name AS client_name
        FROM erp_shipments s
        INNER JOIN erp_sales_orders o ON o.id = s.order_id
        LEFT JOIN clients c ON c.id = o.client_id
        ORDER BY s.created_at DESC, s.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_shipping_fetch_warranty_cases(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            g.*,
            o.order_number,
            c.name AS client_name,
            s.shipment_number
        FROM erp_warranty_cases g
        INNER JOIN erp_sales_orders o ON o.id = g.order_id
        LEFT JOIN clients c ON c.id = g.client_id
        LEFT JOIN erp_shipments s ON s.id = g.shipment_id
        ORDER BY g.created_at DESC, g.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_shipping_update_shipment(PDO $pdo, int $shipmentId, string $status, string $carrier, string $trackingCode, string $notes): array
{
    $shipment = erp_shipping_fetch_shipment_detail($pdo, $shipmentId);
    if (!$shipment) {
        throw new RuntimeException('La expedición seleccionada no existe.');
    }
    if (!array_key_exists($status, erp_shipping_status_options())) {
        throw new InvalidArgumentException('Estado de expedición no válido.');
    }
    if (in_array((string) ($shipment['status'] ?? ''), ['dispatched', 'delivered'], true) && $status === 'prepared') {
        throw new RuntimeException('Una expedición que ya consumió stock no puede volver a preparada. Registra una devolución si la mercancía regresa.');
    }

    $shippedAt = $shipment['shipped_at'] ?? null;
    $deliveredAt = $shipment['delivered_at'] ?? null;
    if (in_array($status, ['dispatched', 'delivered'], true) && empty($shippedAt)) {
        $shippedAt = date('Y-m-d H:i:s');
    }
    if ($status === 'delivered') {
        $deliveredAt = empty($deliveredAt) ? date('Y-m-d H:i:s') : $deliveredAt;
    } elseif ($status !== 'delivered') {
        $deliveredAt = null;
    }

    $stmt = $pdo->prepare("
        UPDATE erp_shipments
        SET status = ?,
            carrier = ?,
            tracking_code = ?,
            notes = ?,
            shipped_at = ?,
            delivered_at = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([
        $status,
        $carrier !== '' ? $carrier : null,
        $trackingCode !== '' ? $trackingCode : null,
        $notes !== '' ? $notes : null,
        $shippedAt,
        $deliveredAt,
        $shipmentId,
    ]);

    // Una expedición parcial puede estar entregada sin que el pedido entero lo
    // esté. El estado del pedido solo llega a entregado cuando sus líneas ya
    // están expedidas por completo.
    $fullyShipped = erp_sales_order_is_fully_shipped($pdo, (int) $shipment['order_id']);
    $orderStatus = match ($status) {
        'prepared' => 'prepared',
        'dispatched' => 'shipped',
        'delivered' => $fullyShipped ? 'delivered' : 'shipped',
        default => 'prepared',
    };
    erp_sales_update_order_status($pdo, (int) $shipment['order_id'], $orderStatus);

    return erp_shipping_fetch_shipment_detail($pdo, $shipmentId) ?: $shipment;
}

function erp_shipping_normalize_line_requests(array $orderLineIds, array $quantities, array $sourceLocationIds = []): array
{
    $lines = [];
    $count = max(count($orderLineIds), count($quantities), count($sourceLocationIds));
    for ($i = 0; $i < $count; $i++) {
        $orderLineId = (int) ($orderLineIds[$i] ?? 0);
        $quantity = $quantities[$i] ?? 0;
        if ($orderLineId <= 0 || !is_numeric($quantity) || (float) $quantity <= 0) {
            continue;
        }
        $lines[] = [
            'order_line_id' => $orderLineId,
            'quantity' => $quantity,
            'source_location_id' => (int) ($sourceLocationIds[$i] ?? 0),
        ];
    }

    return $lines;
}

function erp_shipping_create_shipment(PDO $pdo, int $orderId, int $warehouseId, array $lineRequests, string $carrier, string $trackingCode, string $status, string $notes, int $userId): array
{
    if ($orderId <= 0 || $warehouseId <= 0) {
        throw new InvalidArgumentException('Pedido y almacén son obligatorios.');
    }
    if ($lineRequests === []) {
        throw new InvalidArgumentException('Selecciona al menos una línea y una cantidad a expedir.');
    }
    if (!array_key_exists($status, erp_shipping_status_options())) {
        $status = 'dispatched';
    }
    if (!in_array($status, ['dispatched', 'delivered'], true)) {
        throw new RuntimeException('Una nueva expedición debe salir como enviada o entregada. La preparación se gestiona en el pedido y su reserva de stock.');
    }

    $order = erp_sales_fetch_order_detail($pdo, $orderId);
    if (!$order) {
        throw new RuntimeException('El pedido seleccionado no existe.');
    }
    if (empty($order['lines'])) {
        throw new RuntimeException('El pedido no tiene líneas expedibles.');
    }

    $reservedWarehouseId = (int) ($order['warehouse_id'] ?? 0);
    if ($reservedWarehouseId > 0 && $reservedWarehouseId !== $warehouseId) {
        throw new RuntimeException('El pedido tiene reserva activa en otro almacén.');
    }

    $orderLinesById = [];
    foreach ($order['lines'] as $line) {
        $orderLinesById[(int) ($line['id'] ?? 0)] = $line;
    }

    $shipmentLines = [];
    $requestedByOrderLine = [];
    $requestedByProduct = [];
    $requestedByLocationProduct = [];
    foreach ($lineRequests as $request) {
        $orderLineId = (int) ($request['order_line_id'] ?? 0);
        $sourceLocationId = (int) ($request['source_location_id'] ?? 0);
        if ($orderLineId <= 0) {
            continue;
        }
        if (!isset($orderLinesById[$orderLineId])) {
            throw new RuntimeException('Se han enviado líneas que no pertenecen al pedido.');
        }

        $line = $orderLinesById[$orderLineId];
        $requestedQty = erp_catalog_normalize_quantity(
            $request['quantity'] ?? 0,
            (int) ($line['quantity_precision'] ?? 2)
        );
        if ($requestedQty <= 0) {
            continue;
        }
        if ((int) ($line['is_stock_managed'] ?? 1) !== 1) {
            throw new RuntimeException('Las líneas no inventariables no se pueden expedir.');
        }
        $productId = (int) ($line['product_id'] ?? 0);
        $requestedByOrderLine[$orderLineId] = ($requestedByOrderLine[$orderLineId] ?? 0.0) + $requestedQty;
        $requestedByProduct[$productId] = ($requestedByProduct[$productId] ?? 0.0) + $requestedQty;
        if ($sourceLocationId > 0) {
            $locationProductKey = $sourceLocationId . ':' . $productId;
            $requestedByLocationProduct[$locationProductKey] = [
                'location_id' => $sourceLocationId,
                'product_id' => $productId,
                'quantity' => ($requestedByLocationProduct[$locationProductKey]['quantity'] ?? 0.0) + $requestedQty,
                'product_name' => (string) ($line['product_name'] ?? ''),
            ];
        }

        $shipmentLines[] = [
            'order_line_id' => $orderLineId,
            'product_id' => $productId,
            'product_name' => (string) $line['product_name'],
            'sku' => (string) $line['sku'],
            'unit_code' => (string) ($line['unit_code'] ?? 'unit'),
            'unit_name' => (string) ($line['unit_name'] ?? 'Unidad'),
            'unit_symbol' => (string) ($line['unit_symbol'] ?? 'ud'),
            'quantity_precision' => (int) ($line['quantity_precision'] ?? 2),
            'quantity' => $requestedQty,
            'source_location_id' => $sourceLocationId > 0 ? $sourceLocationId : null,
        ];
    }

    if ($shipmentLines === []) {
        throw new InvalidArgumentException('Selecciona al menos una línea válida para expedir.');
    }

    foreach ($requestedByOrderLine as $orderLineId => $requestedQty) {
        $line = $orderLinesById[(int) $orderLineId];
        $remainingQty = max(0.0, (float) ($line['quantity'] ?? 0) - (float) ($line['shipped_quantity'] ?? 0));
        if ($requestedQty > $remainingQty + 0.00001) {
            throw new RuntimeException('La cantidad a expedir supera el pendiente de ' . (string) ($line['product_name'] ?? '') . '.');
        }
    }

    foreach ($requestedByProduct as $productId => $requestedQty) {
        $available = erp_sales_get_available_stock($pdo, $warehouseId, (int) $productId, $orderId);
        if ($requestedQty > $available + 0.00001) {
            throw new RuntimeException('Stock insuficiente para expedir el producto seleccionado en el almacén.');
        }
    }

    $locationWarehouse = $pdo->prepare('SELECT warehouse_id FROM erp_warehouse_locations WHERE id = ? LIMIT 1');
    foreach ($requestedByLocationProduct as $locationRequest) {
        $locationWarehouse->execute([(int) $locationRequest['location_id']]);
        if ((int) ($locationWarehouse->fetchColumn() ?: 0) !== $warehouseId) {
            throw new RuntimeException('La ubicación elegida no pertenece al almacén seleccionado.');
        }
        $locationBalance = erp_warehouse_get_location_balance($pdo, (int) $locationRequest['location_id'], (int) $locationRequest['product_id']);
        if ((float) $locationRequest['quantity'] > $locationBalance + 0.00001) {
            throw new RuntimeException('La ubicación elegida no tiene stock suficiente para ' . (string) $locationRequest['product_name'] . '.');
        }
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }

    try {
        $shipmentNumber = erp_shipping_next_number($pdo);
        $shippedAt = in_array($status, ['dispatched', 'delivered'], true) ? date('Y-m-d H:i:s') : null;
        $deliveredAt = $status === 'delivered' ? date('Y-m-d H:i:s') : null;

        $insertShipment = $pdo->prepare("
            INSERT INTO erp_shipments (shipment_number, order_id, warehouse_id, status, carrier, tracking_code, notes, shipped_at, delivered_at, created_by_user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insertShipment->execute([
            $shipmentNumber,
            $orderId,
            $warehouseId,
            $status,
            $carrier !== '' ? $carrier : null,
            $trackingCode !== '' ? $trackingCode : null,
            $notes !== '' ? $notes : null,
            $shippedAt,
            $deliveredAt,
            $userId > 0 ? $userId : null,
        ]);

        $shipmentId = (int) $pdo->lastInsertId();
        $insertLine = $pdo->prepare("
            INSERT INTO erp_shipment_lines (shipment_id, order_line_id, source_location_id, product_id, product_name, sku, unit_code, unit_name, unit_symbol, quantity_precision, quantity)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($shipmentLines as $line) {
            $insertLine->execute([
                $shipmentId,
                (int) $line['order_line_id'],
                $line['source_location_id'] !== null ? (int) $line['source_location_id'] : null,
                (int) $line['product_id'],
                (string) $line['product_name'],
                (string) $line['sku'],
                (string) $line['unit_code'],
                (string) $line['unit_name'],
                (string) $line['unit_symbol'],
                (int) $line['quantity_precision'],
                (float) $line['quantity'],
            ]);

            erp_warehouse_allocate_exit_from_locations(
                $pdo,
                $warehouseId,
                (int) $line['product_id'],
                (float) $line['quantity'],
                $line['source_location_id'] !== null ? (int) $line['source_location_id'] : null,
                false
            );

            erp_warehouse_register_movement(
                $pdo,
                $warehouseId,
                (int) $line['product_id'],
                -1 * (float) $line['quantity'],
                'shipment_out',
                'Expedición ' . $shipmentNumber,
                $userId,
                false
            );

            erp_sales_increment_shipped_quantity_for_order_line(
                $pdo,
                (int) $line['order_line_id'],
                (float) $line['quantity']
            );
            erp_sales_consume_reservation_for_line($pdo, (int) $line['order_line_id'], (float) $line['quantity'], 'consumed');
        }

        $fullyShipped = erp_sales_order_is_fully_shipped($pdo, $orderId);
        $nextOrderStatus = match (true) {
            $status === 'delivered' && $fullyShipped => 'delivered',
            $status === 'dispatched' && $fullyShipped => 'shipped',
            $fullyShipped => 'shipped',
            default => 'prepared',
        };
        erp_sales_update_order_status($pdo, $orderId, $nextOrderStatus);

        if ($ownsTransaction) {
            $pdo->commit();
        }
        return [
            'shipment_id' => $shipmentId,
            'shipment_number' => $shipmentNumber,
        ];
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function erp_shipping_create_warranty_case(PDO $pdo, int $orderId, ?int $shipmentId, string $status, string $issueType, string $notes, string $resolutionNotes = ''): array
{
    if ($orderId <= 0) {
        throw new InvalidArgumentException('Pedido no válido.');
    }
    if (!array_key_exists($status, erp_shipping_warranty_status_options())) {
        $status = 'open';
    }
    if (!array_key_exists($issueType, erp_shipping_issue_type_options())) {
        $issueType = 'general';
    }

    $order = erp_sales_fetch_order_detail($pdo, $orderId);
    if (!$order) {
        throw new RuntimeException('El pedido seleccionado no existe.');
    }

    if ($shipmentId !== null && $shipmentId > 0) {
        $stmt = $pdo->prepare('SELECT id FROM erp_shipments WHERE id = ? AND order_id = ? LIMIT 1');
        $stmt->execute([$shipmentId, $orderId]);
        if ($stmt->fetchColumn() === false) {
            throw new RuntimeException('La expedición no corresponde al pedido seleccionado.');
        }
    } else {
        $shipmentId = null;
    }

    $caseNumber = erp_shipping_next_warranty_number($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO erp_warranty_cases (case_number, order_id, shipment_id, client_id, status, issue_type, notes, resolution_notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $caseNumber,
        $orderId,
        $shipmentId,
        (int) $order['client_id'],
        $status,
        $issueType,
        $notes !== '' ? $notes : null,
        $resolutionNotes !== '' ? $resolutionNotes : null,
    ]);

    return ['case_number' => $caseNumber];
}
