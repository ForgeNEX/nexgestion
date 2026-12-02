<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../erp_logistica_catalogo/lib.php';

function erp_warehouse_table_exists(PDO $pdo, string $table): bool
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

function erp_warehouse_column_exists(PDO $pdo, string $table, string $column): bool
{
    if (!erp_warehouse_table_exists($pdo, $table)) {
        return false;
    }

    if (erp_catalog_is_sqlite($pdo)) {
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($rows as $row) {
            if ((string) ($row['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    $stmt->execute([$table, $column]);
    return $stmt->fetchColumn() !== false;
}

function erp_warehouse_ensure_schema(PDO $pdo): void
{
    erp_catalog_ensure_schema($pdo);
    $sqlite = erp_catalog_is_sqlite($pdo);

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_warehouses (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                city TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_balances (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                warehouse_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity NUMERIC NOT NULL DEFAULT 0,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(warehouse_id, product_id),
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_movements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                warehouse_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                movement_type TEXT NOT NULL DEFAULT 'adjustment',
                quantity_delta NUMERIC NOT NULL,
                notes TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_transfers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                transfer_code TEXT NOT NULL UNIQUE,
                source_warehouse_id INTEGER NOT NULL,
                target_warehouse_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity NUMERIC NOT NULL DEFAULT 0,
                notes TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (source_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                FOREIGN KEY (target_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_warehouse_locations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                warehouse_id INTEGER NOT NULL,
                code TEXT NOT NULL,
                name TEXT NOT NULL,
                zone_label TEXT NULL,
                notes TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(warehouse_id, code),
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_relocations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                warehouse_id INTEGER NOT NULL,
                source_location_id INTEGER NOT NULL,
                target_location_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity NUMERIC NOT NULL DEFAULT 0,
                notes TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
                FOREIGN KEY (target_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_location_stock_balances (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                warehouse_id INTEGER NOT NULL,
                location_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity NUMERIC NOT NULL DEFAULT 0,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(location_id, product_id),
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                FOREIGN KEY (location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_warehouses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(80) NOT NULL UNIQUE,
                name VARCHAR(190) NOT NULL,
                city VARCHAR(160) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_balances (
                id INT AUTO_INCREMENT PRIMARY KEY,
                warehouse_id INT NOT NULL,
                product_id INT NOT NULL,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_erp_stock_balance (warehouse_id, product_id),
                CONSTRAINT fk_erp_stock_balance_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_stock_balance_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_movements (
                id INT AUTO_INCREMENT PRIMARY KEY,
                warehouse_id INT NOT NULL,
                product_id INT NOT NULL,
                movement_type VARCHAR(40) NOT NULL DEFAULT 'adjustment',
                quantity_delta DECIMAL(18,4) NOT NULL,
                notes VARCHAR(255) NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_stock_move_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_stock_move_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_transfers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                transfer_code VARCHAR(120) NOT NULL UNIQUE,
                source_warehouse_id INT NOT NULL,
                target_warehouse_id INT NOT NULL,
                product_id INT NOT NULL,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                notes VARCHAR(255) NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_stock_transfer_source FOREIGN KEY (source_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_stock_transfer_target FOREIGN KEY (target_warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_stock_transfer_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_warehouse_locations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                warehouse_id INT NOT NULL,
                code VARCHAR(80) NOT NULL,
                name VARCHAR(160) NOT NULL,
                zone_label VARCHAR(120) NULL,
                notes VARCHAR(255) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_erp_warehouse_location_code (warehouse_id, code),
                CONSTRAINT fk_erp_warehouse_location_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_stock_relocations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                warehouse_id INT NOT NULL,
                source_location_id INT NOT NULL,
                target_location_id INT NOT NULL,
                product_id INT NOT NULL,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                notes VARCHAR(255) NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_stock_relocation_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_stock_relocation_source FOREIGN KEY (source_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_stock_relocation_target FOREIGN KEY (target_location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_stock_relocation_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_location_stock_balances (
                id INT AUTO_INCREMENT PRIMARY KEY,
                warehouse_id INT NOT NULL,
                location_id INT NOT NULL,
                product_id INT NOT NULL,
                quantity DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_erp_location_stock_balance (location_id, product_id),
                INDEX idx_erp_location_stock_lookup (warehouse_id, product_id),
                CONSTRAINT fk_erp_location_stock_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_location_stock_location FOREIGN KEY (location_id) REFERENCES erp_warehouse_locations(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_location_stock_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

function erp_warehouse_fetch_options(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT id, code, name, city FROM erp_warehouses WHERE is_active = 1 ORDER BY name ASC');
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_fetch_stock(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            s.*,
            w.name AS warehouse_name,
            w.code AS warehouse_code,
            p.name AS product_name,
            p.sku AS product_sku,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_stock_balances s
        INNER JOIN erp_warehouses w ON w.id = s.warehouse_id
        INNER JOIN erp_products p ON p.id = s.product_id
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE p.is_stock_managed = 1
        ORDER BY w.name ASC, p.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_fetch_movements(PDO $pdo, ?string $movementType = null): array
{
    if ($movementType !== null && $movementType !== '') {
        $stmt = $pdo->prepare("
            SELECT
                m.*,
                w.name AS warehouse_name,
                w.code AS warehouse_code,
                p.name AS product_name,
                p.sku AS product_sku,
                u.symbol AS unit_symbol,
                u.quantity_precision
            FROM erp_stock_movements m
            INNER JOIN erp_warehouses w ON w.id = m.warehouse_id
            INNER JOIN erp_products p ON p.id = m.product_id
            INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
            WHERE m.movement_type = ?
              AND p.is_stock_managed = 1
            ORDER BY m.created_at DESC, m.id DESC
        ");
        $stmt->execute([$movementType]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $stmt = $pdo->query("
        SELECT
            m.*,
            w.name AS warehouse_name,
            w.code AS warehouse_code,
            p.name AS product_name,
            p.sku AS product_sku,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_stock_movements m
        INNER JOIN erp_warehouses w ON w.id = m.warehouse_id
        INNER JOIN erp_products p ON p.id = m.product_id
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE p.is_stock_managed = 1
        ORDER BY m.created_at DESC, m.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_fetch_transfers(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            t.*,
            sw.name AS source_warehouse_name,
            sw.code AS source_warehouse_code,
            tw.name AS target_warehouse_name,
            tw.code AS target_warehouse_code,
            p.name AS product_name,
            p.sku AS product_sku,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_stock_transfers t
        INNER JOIN erp_warehouses sw ON sw.id = t.source_warehouse_id
        INNER JOIN erp_warehouses tw ON tw.id = t.target_warehouse_id
        INNER JOIN erp_products p ON p.id = t.product_id
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE p.is_stock_managed = 1
        ORDER BY t.created_at DESC, t.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_fetch_locations(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            l.*,
            w.name AS warehouse_name,
            w.code AS warehouse_code,
            COUNT(DISTINCT CASE WHEN ls.quantity > 0 THEN ls.product_id END) AS assigned_products
        FROM erp_warehouse_locations l
        INNER JOIN erp_warehouses w ON w.id = l.warehouse_id
        LEFT JOIN erp_location_stock_balances ls
          ON ls.location_id = l.id
         AND EXISTS (
            SELECT 1
            FROM erp_products p
            WHERE p.id = ls.product_id
              AND p.is_stock_managed = 1
         )
        GROUP BY l.id, w.name, w.code
        ORDER BY w.name ASC, l.code ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_fetch_location_options(PDO $pdo, ?int $warehouseId = null): array
{
    if ($warehouseId !== null && $warehouseId > 0) {
        $stmt = $pdo->prepare("
            SELECT id, warehouse_id, code, name, zone_label
            FROM erp_warehouse_locations
            WHERE warehouse_id = ? AND is_active = 1
            ORDER BY code ASC
        ");
        $stmt->execute([$warehouseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $stmt = $pdo->query("
        SELECT id, warehouse_id, code, name, zone_label
        FROM erp_warehouse_locations
        WHERE is_active = 1
        ORDER BY code ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_fetch_relocations(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            r.*,
            w.name AS warehouse_name,
            w.code AS warehouse_code,
            sl.code AS source_location_code,
            sl.name AS source_location_name,
            tl.code AS target_location_code,
            tl.name AS target_location_name,
            p.name AS product_name,
            p.sku AS product_sku,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_stock_relocations r
        INNER JOIN erp_warehouses w ON w.id = r.warehouse_id
        INNER JOIN erp_warehouse_locations sl ON sl.id = r.source_location_id
        INNER JOIN erp_warehouse_locations tl ON tl.id = r.target_location_id
        INNER JOIN erp_products p ON p.id = r.product_id
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE p.is_stock_managed = 1
        ORDER BY r.created_at DESC, r.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_fetch_location_stock(PDO $pdo, ?int $warehouseId = null): array
{
    if ($warehouseId !== null && $warehouseId > 0) {
        $stmt = $pdo->prepare("
            SELECT
                ls.*,
                w.name AS warehouse_name,
                w.code AS warehouse_code,
                l.code AS location_code,
                l.name AS location_name,
                l.zone_label,
                p.name AS product_name,
                p.sku AS product_sku,
                u.symbol AS unit_symbol,
                u.quantity_precision
            FROM erp_location_stock_balances ls
            INNER JOIN erp_warehouses w ON w.id = ls.warehouse_id
            INNER JOIN erp_warehouse_locations l ON l.id = ls.location_id
            INNER JOIN erp_products p ON p.id = ls.product_id
            INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
            WHERE ls.warehouse_id = ?
              AND ls.quantity > 0
              AND p.is_stock_managed = 1
            ORDER BY l.code ASC, p.name ASC
        ");
        $stmt->execute([$warehouseId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    $stmt = $pdo->query("
        SELECT
            ls.*,
            w.name AS warehouse_name,
            w.code AS warehouse_code,
            l.code AS location_code,
            l.name AS location_name,
            l.zone_label,
            p.name AS product_name,
            p.sku AS product_sku,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_location_stock_balances ls
        INNER JOIN erp_warehouses w ON w.id = ls.warehouse_id
        INNER JOIN erp_warehouse_locations l ON l.id = ls.location_id
        INNER JOIN erp_products p ON p.id = ls.product_id
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE ls.quantity > 0
          AND p.is_stock_managed = 1
        ORDER BY w.name ASC, l.code ASC, p.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_warehouse_get_location_balance(PDO $pdo, int $locationId, int $productId): float
{
    if ($locationId <= 0 || $productId <= 0) {
        return 0.0;
    }

    $stmt = $pdo->prepare('SELECT quantity FROM erp_location_stock_balances WHERE location_id = ? AND product_id = ? LIMIT 1');
    $stmt->execute([$locationId, $productId]);
    $value = $stmt->fetchColumn();
    return $value === false ? 0.0 : (float) $value;
}

function erp_warehouse_get_assigned_stock(PDO $pdo, int $warehouseId, int $productId): float
{
    if ($warehouseId <= 0 || $productId <= 0) {
        return 0.0;
    }

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM erp_location_stock_balances WHERE warehouse_id = ? AND product_id = ?');
    $stmt->execute([$warehouseId, $productId]);
    return (float) ($stmt->fetchColumn() ?: 0);
}

function erp_warehouse_get_unassigned_stock(PDO $pdo, int $warehouseId, int $productId): float
{
    $global = erp_warehouse_get_balance($pdo, $warehouseId, $productId);
    $assigned = erp_warehouse_get_assigned_stock($pdo, $warehouseId, $productId);
    return $global - $assigned;
}

function erp_warehouse_set_location_balance(PDO $pdo, int $warehouseId, int $locationId, int $productId, float $quantity): void
{
    if (abs($quantity) > erp_catalog_max_operational_quantity()) {
        throw new RuntimeException('El saldo de ubicación supera el máximo operativo permitido.');
    }
    $select = $pdo->prepare('SELECT id FROM erp_location_stock_balances WHERE location_id = ? AND product_id = ? LIMIT 1');
    $select->execute([$locationId, $productId]);
    $rowId = (int) ($select->fetchColumn() ?: 0);

    if ($rowId > 0) {
        if ($quantity <= 0.00001) {
            $delete = $pdo->prepare('DELETE FROM erp_location_stock_balances WHERE id = ?');
            $delete->execute([$rowId]);
            return;
        }
        $update = $pdo->prepare('UPDATE erp_location_stock_balances SET quantity = ?, warehouse_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $update->execute([$quantity, $warehouseId, $rowId]);
        return;
    }

    if ($quantity <= 0.00001) {
        return;
    }

    $insert = $pdo->prepare('INSERT INTO erp_location_stock_balances (warehouse_id, location_id, product_id, quantity) VALUES (?, ?, ?, ?)');
    $insert->execute([$warehouseId, $locationId, $productId, $quantity]);
}

function erp_warehouse_fetch_location_stock_options(PDO $pdo, int $warehouseId, int $productId): array
{
    if ($warehouseId <= 0 || $productId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT
            ls.location_id,
            l.code AS location_code,
            l.name AS location_name,
            l.zone_label,
            ls.quantity,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_location_stock_balances ls
        INNER JOIN erp_warehouse_locations l ON l.id = ls.location_id
        INNER JOIN erp_products p ON p.id = ls.product_id
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE ls.warehouse_id = ?
          AND ls.product_id = ?
          AND ls.quantity > 0
          AND l.is_active = 1
        ORDER BY ls.quantity DESC, l.code ASC
    ");
    $stmt->execute([$warehouseId, $productId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function erp_warehouse_get_balance(PDO $pdo, int $warehouseId, int $productId): float
{
    $stmt = $pdo->prepare('SELECT quantity FROM erp_stock_balances WHERE warehouse_id = ? AND product_id = ? LIMIT 1');
    $stmt->execute([$warehouseId, $productId]);
    $value = $stmt->fetchColumn();
    return $value === false ? 0.0 : (float) $value;
}

function erp_warehouse_assert_stock_managed_product(PDO $pdo, int $productId): void
{
    if ($productId <= 0) {
        throw new InvalidArgumentException('El producto es obligatorio.');
    }

    $stmt = $pdo->prepare('SELECT is_stock_managed FROM erp_products WHERE id = ? LIMIT 1');
    $stmt->execute([$productId]);
    $policy = $stmt->fetchColumn();
    if ($policy === false) {
        throw new RuntimeException('El producto seleccionado no existe.');
    }
    if ((int) $policy !== 1) {
        throw new RuntimeException('El producto seleccionado no gestiona existencias.');
    }
}

function erp_warehouse_normalize_current_quantity(PDO $pdo, int $productId, mixed $quantity, bool $allowZero = false): float
{
    $context = erp_catalog_fetch_product_quantity_context($pdo, $productId);
    return erp_catalog_normalize_quantity($quantity, (int) ($context['quantity_precision'] ?? 2), $allowZero);
}

function erp_warehouse_register_movement(PDO $pdo, int $warehouseId, int $productId, float $delta, string $movementType, string $notes, int $userId, bool $enforceCurrentCatalogPolicy = true): void
{
    if ($enforceCurrentCatalogPolicy) {
        erp_warehouse_assert_stock_managed_product($pdo, $productId);
        $normalized = erp_warehouse_normalize_current_quantity($pdo, $productId, abs($delta), true);
        $delta = $delta < 0 ? -$normalized : $normalized;
    }
    $select = $pdo->prepare('SELECT id, quantity FROM erp_stock_balances WHERE warehouse_id = ? AND product_id = ? LIMIT 1');
    $select->execute([$warehouseId, $productId]);
    $row = $select->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($row) {
        $newQty = (float) $row['quantity'] + $delta;
        if (abs($newQty) > erp_catalog_max_operational_quantity()) {
            throw new RuntimeException('El saldo de almacén supera el máximo operativo permitido.');
        }
        $update = $pdo->prepare('UPDATE erp_stock_balances SET quantity = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
        $update->execute([$newQty, (int) $row['id']]);
    } else {
        $insert = $pdo->prepare('INSERT INTO erp_stock_balances (warehouse_id, product_id, quantity) VALUES (?, ?, ?)');
        $insert->execute([$warehouseId, $productId, $delta]);
    }

    $movement = $pdo->prepare('INSERT INTO erp_stock_movements (warehouse_id, product_id, movement_type, quantity_delta, notes, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?)');
    $movement->execute([$warehouseId, $productId, $movementType !== '' ? $movementType : 'adjustment', $delta, $notes !== '' ? $notes : null, $userId > 0 ? $userId : null]);
}

function erp_warehouse_apply_adjustment(PDO $pdo, int $warehouseId, int $productId, mixed $delta, string $notes, int $userId): void
{
    if (!is_numeric($delta)) {
        throw new InvalidArgumentException('La cantidad del ajuste no es válida.');
    }
    $negative = (float) $delta < 0;
    $magnitude = is_string($delta) ? ltrim(trim($delta), '+-') : abs((float) $delta);
    $normalized = erp_warehouse_normalize_current_quantity($pdo, $productId, $magnitude);
    $delta = $negative ? -$normalized : $normalized;
    erp_warehouse_register_movement($pdo, $warehouseId, $productId, $delta, 'adjustment', $notes, $userId);
}

function erp_warehouse_apply_entry(PDO $pdo, int $warehouseId, int $productId, mixed $quantity, string $notes, int $userId, bool $enforceCurrentCatalogPolicy = true): void
{
    if ($enforceCurrentCatalogPolicy) {
        $quantity = erp_warehouse_normalize_current_quantity($pdo, $productId, $quantity);
    } elseif (!is_numeric($quantity) || (float) $quantity <= 0) {
        throw new InvalidArgumentException('La cantidad de entrada debe ser positiva.');
    }
    $quantity = (float) $quantity;
    erp_warehouse_register_movement($pdo, $warehouseId, $productId, $quantity, 'entry', $notes, $userId, $enforceCurrentCatalogPolicy);
}

function erp_warehouse_putaway_to_location(PDO $pdo, int $warehouseId, int $locationId, int $productId, mixed $quantity, string $notes, int $userId): void
{
    if ($warehouseId <= 0 || $locationId <= 0 || $productId <= 0) {
        throw new InvalidArgumentException('Almacén, ubicación y producto son obligatorios.');
    }
    erp_warehouse_assert_stock_managed_product($pdo, $productId);
    $quantity = erp_warehouse_normalize_current_quantity($pdo, $productId, $quantity);

    $stmt = $pdo->prepare('SELECT warehouse_id FROM erp_warehouse_locations WHERE id = ? LIMIT 1');
    $stmt->execute([$locationId]);
    $locationWarehouseId = (int) ($stmt->fetchColumn() ?: 0);
    if ($locationWarehouseId !== $warehouseId) {
        throw new RuntimeException('La ubicación no pertenece al almacén seleccionado.');
    }

    $unassigned = erp_warehouse_get_unassigned_stock($pdo, $warehouseId, $productId);
    if ($unassigned + 0.00001 < $quantity) {
        throw new RuntimeException('No hay stock sin ubicar suficiente para esa asignación.');
    }

    $current = erp_warehouse_get_location_balance($pdo, $locationId, $productId);
    erp_warehouse_set_location_balance($pdo, $warehouseId, $locationId, $productId, $current + $quantity);
}

/**
 * Mantiene la suma de ubicaciones por debajo del saldo global. Si la salida no
 * especifica un hueco, consume primero el stock sin ubicar y después ubicaciones
 * activas por saldo descendente (picking operativo FIFO de saldo).
 */
function erp_warehouse_allocate_exit_from_locations(PDO $pdo, int $warehouseId, int $productId, float $quantity, ?int $sourceLocationId = null, bool $enforceCurrentCatalogPolicy = true): void
{
    if ($enforceCurrentCatalogPolicy) {
        erp_warehouse_assert_stock_managed_product($pdo, $productId);
    }
    if ($sourceLocationId !== null && $sourceLocationId > 0) {
        erp_warehouse_consume_location_stock($pdo, $warehouseId, $sourceLocationId, $productId, $quantity);
        return;
    }

    $unassigned = max(0.0, erp_warehouse_get_unassigned_stock($pdo, $warehouseId, $productId));
    $pending = max(0.0, $quantity - $unassigned);
    if ($pending <= 0.00001) {
        return;
    }

    foreach (erp_warehouse_fetch_location_stock_options($pdo, $warehouseId, $productId) as $location) {
        if ($pending <= 0.00001) {
            break;
        }
        $available = (float) ($location['quantity'] ?? 0);
        $taken = min($available, $pending);
        if ($taken > 0.00001) {
            erp_warehouse_consume_location_stock($pdo, $warehouseId, (int) $location['location_id'], $productId, $taken);
            $pending -= $taken;
        }
    }

    if ($pending > 0.00001) {
        throw new RuntimeException('Las ubicaciones no cubren el stock que se intenta retirar.');
    }
}

function erp_warehouse_apply_exit(PDO $pdo, int $warehouseId, int $productId, mixed $quantity, string $notes, int $userId, ?int $sourceLocationId = null, bool $enforceCurrentCatalogPolicy = true): void
{
    if ($enforceCurrentCatalogPolicy) {
        $quantity = erp_warehouse_normalize_current_quantity($pdo, $productId, $quantity);
    } elseif (!is_numeric($quantity) || (float) $quantity <= 0) {
        throw new InvalidArgumentException('La cantidad de salida debe ser positiva.');
    }
    $quantity = (float) $quantity;
    $balance = erp_warehouse_get_balance($pdo, $warehouseId, $productId);
    if ($balance < $quantity) {
        throw new RuntimeException('No hay stock suficiente para registrar la salida.');
    }
    erp_warehouse_allocate_exit_from_locations($pdo, $warehouseId, $productId, $quantity, $sourceLocationId, $enforceCurrentCatalogPolicy);
    erp_warehouse_register_movement($pdo, $warehouseId, $productId, -$quantity, 'exit', $notes, $userId, $enforceCurrentCatalogPolicy);
}

function erp_warehouse_generate_transfer_code(PDO $pdo): string
{
    do {
        $code = 'TR-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $stmt = $pdo->prepare('SELECT id FROM erp_stock_transfers WHERE transfer_code = ? LIMIT 1');
        $stmt->execute([$code]);
        $exists = $stmt->fetchColumn() !== false;
    } while ($exists);

    return $code;
}

function erp_warehouse_apply_transfer(PDO $pdo, int $sourceWarehouseId, int $targetWarehouseId, int $productId, mixed $quantity, string $notes, int $userId): int
{
    if ($sourceWarehouseId <= 0 || $targetWarehouseId <= 0 || $productId <= 0) {
        throw new InvalidArgumentException('Origen, destino y producto son obligatorios.');
    }
    if ($sourceWarehouseId === $targetWarehouseId) {
        throw new RuntimeException('El almacén origen y destino deben ser distintos.');
    }
    erp_warehouse_assert_stock_managed_product($pdo, $productId);
    $quantity = erp_warehouse_normalize_current_quantity($pdo, $productId, $quantity);

    $balance = erp_warehouse_get_balance($pdo, $sourceWarehouseId, $productId);
    if ($balance < $quantity) {
        throw new RuntimeException('No hay stock suficiente en el almacén origen.');
    }

    $transferCode = erp_warehouse_generate_transfer_code($pdo);
    $pdo->beginTransaction();
    try {
        erp_warehouse_allocate_exit_from_locations($pdo, $sourceWarehouseId, $productId, $quantity);
        $insert = $pdo->prepare("
            INSERT INTO erp_stock_transfers (transfer_code, source_warehouse_id, target_warehouse_id, product_id, quantity, notes, created_by_user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->execute([
            $transferCode,
            $sourceWarehouseId,
            $targetWarehouseId,
            $productId,
            $quantity,
            $notes !== '' ? $notes : null,
            $userId > 0 ? $userId : null,
        ]);
        $transferId = (int) $pdo->lastInsertId();

        erp_warehouse_register_movement($pdo, $sourceWarehouseId, $productId, -$quantity, 'transfer_out', $transferCode . ($notes !== '' ? ' · ' . $notes : ''), $userId);
        erp_warehouse_register_movement($pdo, $targetWarehouseId, $productId, $quantity, 'transfer_in', $transferCode . ($notes !== '' ? ' · ' . $notes : ''), $userId);

        $pdo->commit();
        return $transferId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function erp_warehouse_create_location(PDO $pdo, int $warehouseId, string $code, string $name, string $zoneLabel, string $notes): int
{
    if ($warehouseId <= 0) {
        throw new InvalidArgumentException('El almacén es obligatorio.');
    }

    $code = trim($code);
    $name = trim($name);
    if ($code === '' || $name === '') {
        throw new InvalidArgumentException('Código y nombre de la ubicación son obligatorios.');
    }

    $insert = $pdo->prepare("
        INSERT INTO erp_warehouse_locations (warehouse_id, code, name, zone_label, notes)
        VALUES (?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $warehouseId,
        $code,
        $name,
        $zoneLabel !== '' ? $zoneLabel : null,
        $notes !== '' ? $notes : null,
    ]);
    return (int) $pdo->lastInsertId();
}

function erp_warehouse_apply_inventory_count(PDO $pdo, int $warehouseId, int $productId, mixed $countedQuantity, string $notes, int $userId): float
{
    if ($warehouseId <= 0 || $productId <= 0) {
        throw new InvalidArgumentException('Almacén y producto son obligatorios.');
    }
    erp_warehouse_assert_stock_managed_product($pdo, $productId);
    $countedQuantity = erp_warehouse_normalize_current_quantity($pdo, $productId, $countedQuantity, true);

    $current = erp_warehouse_get_balance($pdo, $warehouseId, $productId);
    $delta = $countedQuantity - $current;
    if (abs($delta) < 0.00001) {
        throw new RuntimeException('No hay diferencia entre saldo actual y conteo físico.');
    }

    $prefix = '[INVENTARIO] ';
    if ($delta < -0.00001) {
        erp_warehouse_allocate_exit_from_locations($pdo, $warehouseId, $productId, abs($delta));
    }
    erp_warehouse_register_movement($pdo, $warehouseId, $productId, $delta, 'inventory_count', $prefix . $notes, $userId);
    return $delta;
}

function erp_warehouse_apply_relocation(PDO $pdo, int $warehouseId, int $sourceLocationId, int $targetLocationId, int $productId, mixed $quantity, string $notes, int $userId): int
{
    if ($warehouseId <= 0 || $sourceLocationId <= 0 || $targetLocationId <= 0 || $productId <= 0) {
        throw new InvalidArgumentException('Almacén, ubicaciones y producto son obligatorios.');
    }
    if ($sourceLocationId === $targetLocationId) {
        throw new RuntimeException('Origen y destino deben ser distintos.');
    }
    erp_warehouse_assert_stock_managed_product($pdo, $productId);
    $quantity = erp_warehouse_normalize_current_quantity($pdo, $productId, $quantity);

    $locationStmt = $pdo->prepare('SELECT warehouse_id FROM erp_warehouse_locations WHERE id = ? LIMIT 1');
    $locationStmt->execute([$sourceLocationId]);
    $sourceWarehouse = (int) ($locationStmt->fetchColumn() ?: 0);
    $locationStmt->execute([$targetLocationId]);
    $targetWarehouse = (int) ($locationStmt->fetchColumn() ?: 0);

    if ($sourceWarehouse !== $warehouseId || $targetWarehouse !== $warehouseId) {
        throw new RuntimeException('Las ubicaciones deben pertenecer al mismo almacén seleccionado.');
    }

    $sourceBalance = erp_warehouse_get_location_balance($pdo, $sourceLocationId, $productId);
    if ($sourceBalance + 0.00001 < $quantity) {
        throw new RuntimeException('No hay stock suficiente en la ubicación origen.');
    }

    $targetBalance = erp_warehouse_get_location_balance($pdo, $targetLocationId, $productId);
    erp_warehouse_set_location_balance($pdo, $warehouseId, $sourceLocationId, $productId, $sourceBalance - $quantity);
    erp_warehouse_set_location_balance($pdo, $warehouseId, $targetLocationId, $productId, $targetBalance + $quantity);

    $insert = $pdo->prepare("
        INSERT INTO erp_stock_relocations (warehouse_id, source_location_id, target_location_id, product_id, quantity, notes, created_by_user_id)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $warehouseId,
        $sourceLocationId,
        $targetLocationId,
        $productId,
        $quantity,
        $notes !== '' ? $notes : null,
        $userId > 0 ? $userId : null,
    ]);
    return (int) $pdo->lastInsertId();
}

function erp_warehouse_consume_location_stock(PDO $pdo, int $warehouseId, int $locationId, int $productId, float $quantity): void
{
    if ($warehouseId <= 0 || $locationId <= 0 || $productId <= 0 || $quantity <= 0) {
        throw new InvalidArgumentException('Consumo de ubicación no válido.');
    }

    $stmt = $pdo->prepare('SELECT warehouse_id FROM erp_warehouse_locations WHERE id = ? LIMIT 1');
    $stmt->execute([$locationId]);
    $locationWarehouseId = (int) ($stmt->fetchColumn() ?: 0);
    if ($locationWarehouseId !== $warehouseId) {
        throw new RuntimeException('La ubicación seleccionada no pertenece al almacén de la expedición.');
    }

    $current = erp_warehouse_get_location_balance($pdo, $locationId, $productId);
    if ($current + 0.00001 < $quantity) {
        throw new RuntimeException('La ubicación seleccionada no tiene stock suficiente.');
    }

    erp_warehouse_set_location_balance($pdo, $warehouseId, $locationId, $productId, $current - $quantity);
}
