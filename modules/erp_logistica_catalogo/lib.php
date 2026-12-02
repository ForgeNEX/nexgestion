<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

function erp_catalog_is_sqlite(PDO $pdo): bool
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

function erp_catalog_column_exists(PDO $pdo, string $table, string $column): bool
{
    if (erp_catalog_is_sqlite($pdo)) {
        $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
        foreach ($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $info) {
            if ((string) ($info['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.columns '
        . 'WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1'
    );
    $stmt->execute([$table, $column]);
    return $stmt->fetchColumn() !== false;
}

function erp_catalog_index_exists(PDO $pdo, string $table, string $index): bool
{
    if (erp_catalog_is_sqlite($pdo)) {
        $stmt = $pdo->query('PRAGMA index_list(' . $table . ')');
        foreach ($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $info) {
            if ((string) ($info['name'] ?? '') === $index) {
                return true;
            }
        }
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.statistics '
        . 'WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1'
    );
    $stmt->execute([$table, $index]);
    return $stmt->fetchColumn() !== false;
}

function erp_catalog_ensure_schema(PDO $pdo): void
{
    $sqlite = erp_catalog_is_sqlite($pdo);

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_units_of_measure (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                symbol TEXT NOT NULL,
                quantity_precision INTEGER NOT NULL DEFAULT 2,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_erp_units_active ON erp_units_of_measure (is_active)');
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_brands (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_types (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_attributes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                input_type TEXT NOT NULL DEFAULT 'text',
                scope TEXT NOT NULL DEFAULT 'product',
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_tags (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sku TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                description TEXT NULL,
                product_type TEXT NOT NULL DEFAULT 'simple',
                is_stock_managed INTEGER NOT NULL DEFAULT 1,
                base_unit_id INTEGER NOT NULL DEFAULT 1,
                category_id INTEGER NULL,
                brand_id INTEGER NULL,
                price_cost NUMERIC NOT NULL DEFAULT 0,
                price_sale NUMERIC NOT NULL DEFAULT 0,
                tax_rate NUMERIC NOT NULL DEFAULT 21,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (category_id) REFERENCES erp_product_categories(id) ON DELETE SET NULL,
                FOREIGN KEY (brand_id) REFERENCES erp_product_brands(id) ON DELETE SET NULL
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_prices (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                price_name TEXT NOT NULL,
                amount NUMERIC NOT NULL DEFAULT 0,
                currency_code TEXT NOT NULL DEFAULT 'EUR',
                min_quantity INTEGER NOT NULL DEFAULT 1,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_packs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL UNIQUE,
                notes TEXT NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_pack_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                pack_id INTEGER NOT NULL,
                component_product_id INTEGER NOT NULL,
                quantity NUMERIC NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (pack_id) REFERENCES erp_product_packs(id) ON DELETE CASCADE,
                FOREIGN KEY (component_product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_units_of_measure (
                id INT AUTO_INCREMENT PRIMARY KEY,
                code VARCHAR(32) NOT NULL UNIQUE,
                name VARCHAR(120) NOT NULL,
                symbol VARCHAR(16) NOT NULL,
                quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_units_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                slug VARCHAR(180) NOT NULL UNIQUE,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_brands (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                slug VARCHAR(180) NOT NULL UNIQUE,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_types (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                slug VARCHAR(180) NOT NULL UNIQUE,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_attributes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                slug VARCHAR(180) NOT NULL UNIQUE,
                input_type VARCHAR(40) NOT NULL DEFAULT 'text',
                scope VARCHAR(40) NOT NULL DEFAULT 'product',
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_tags (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                slug VARCHAR(180) NOT NULL UNIQUE,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                sku VARCHAR(120) NOT NULL UNIQUE,
                name VARCHAR(190) NOT NULL,
                slug VARCHAR(200) NOT NULL UNIQUE,
                description MEDIUMTEXT NULL,
                product_type VARCHAR(50) NOT NULL DEFAULT 'simple',
                is_stock_managed TINYINT(1) NOT NULL DEFAULT 1,
                base_unit_id INT NOT NULL DEFAULT 1,
                category_id INT NULL,
                brand_id INT NULL,
                price_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                price_sale DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                tax_rate DECIMAL(5,2) NOT NULL DEFAULT 21.00,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_products_base_unit (base_unit_id),
                CONSTRAINT fk_erp_products_category FOREIGN KEY (category_id) REFERENCES erp_product_categories(id) ON DELETE SET NULL,
                CONSTRAINT fk_erp_products_brand FOREIGN KEY (brand_id) REFERENCES erp_product_brands(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_prices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL,
                price_name VARCHAR(160) NOT NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                currency_code VARCHAR(8) NOT NULL DEFAULT 'EUR',
                min_quantity INT NOT NULL DEFAULT 1,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_product_prices_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_packs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL UNIQUE,
                notes MEDIUMTEXT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_product_packs_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_product_pack_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                pack_id INT NOT NULL,
                component_product_id INT NOT NULL,
                quantity DECIMAL(12,2) NOT NULL DEFAULT 1,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_erp_product_pack_items_pack FOREIGN KEY (pack_id) REFERENCES erp_product_packs(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_product_pack_items_component FOREIGN KEY (component_product_id) REFERENCES erp_products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    if (!erp_catalog_column_exists($pdo, 'erp_products', 'is_stock_managed')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? 'ALTER TABLE erp_products ADD COLUMN is_stock_managed INTEGER NOT NULL DEFAULT 1'
            : 'ALTER TABLE erp_products ADD COLUMN is_stock_managed TINYINT(1) NOT NULL DEFAULT 1 AFTER product_type'
        );
    }

    if (!erp_catalog_column_exists($pdo, 'erp_products', 'base_unit_id')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? 'ALTER TABLE erp_products ADD COLUMN base_unit_id INTEGER NOT NULL DEFAULT 1'
            : 'ALTER TABLE erp_products ADD COLUMN base_unit_id INT NOT NULL DEFAULT 1 AFTER is_stock_managed'
        );
    }
    if (!erp_catalog_index_exists($pdo, 'erp_products', 'idx_erp_products_base_unit')) {
        $pdo->exec('CREATE INDEX idx_erp_products_base_unit ON erp_products (base_unit_id)');
    }

    erp_catalog_seed_default_units($pdo);
    erp_catalog_seed_default_types($pdo);
}

function erp_catalog_slugify(string $value): string
{
    $value = trim(mb_strtolower($value, 'UTF-8'));
    $value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value) ?? '';
    $value = trim($value, '-');
    return $value !== '' ? $value : 'item';
}

function erp_catalog_seed_default_units(PDO $pdo): void
{
    $defaults = [
        [1, 'unit', 'Unidad', 'ud', 2],
        [2, 'piece', 'Pieza', 'pz', 0],
        [3, 'kg', 'Kilogramo', 'kg', 3],
        [4, 'l', 'Litro', 'l', 3],
        [5, 'm', 'Metro', 'm', 3],
        [6, 'h', 'Hora', 'h', 2],
    ];

    $sql = erp_catalog_is_sqlite($pdo)
        ? 'INSERT OR IGNORE INTO erp_units_of_measure (id, code, name, symbol, quantity_precision, is_active) VALUES (?, ?, ?, ?, ?, 1)'
        : 'INSERT IGNORE INTO erp_units_of_measure (id, code, name, symbol, quantity_precision, is_active) VALUES (?, ?, ?, ?, ?, 1)';
    $stmt = $pdo->prepare($sql);
    foreach ($defaults as $unit) {
        $stmt->execute($unit);
    }
}

function erp_catalog_fetch_units(PDO $pdo, bool $activeOnly = false): array
{
    erp_catalog_ensure_schema($pdo);
    $sql = 'SELECT id, code, name, symbol, quantity_precision, is_active FROM erp_units_of_measure';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY id ASC';
    $stmt = $pdo->query($sql);
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_fetch_product_quantity_context(PDO $pdo, int $productId): array
{
    if ($productId <= 0) {
        return [];
    }
    // MySQL confirma implícitamente una transacción al ejecutar DDL, incluso
    // con CREATE TABLE IF NOT EXISTS. Los flujos operativos ya aseguran el
    // esquema antes de abrir su transacción; aquí solo conservamos el fallback
    // de compatibilidad para llamadas autónomas.
    if (!$pdo->inTransaction()) {
        erp_catalog_ensure_schema($pdo);
    }

    $stmt = $pdo->prepare('
        SELECT
            u.code AS unit_code,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_products p
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE p.id = ?
        LIMIT 1
    ');
    $stmt->execute([$productId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException('El producto no tiene una unidad base válida.');
    }

    $row['quantity_precision'] = (int) ($row['quantity_precision'] ?? 2);
    return $row;
}

function erp_catalog_max_operational_quantity(): float
{
    return 99999999.9999;
}

function erp_catalog_normalize_quantity(mixed $value, int $precision, bool $allowZero = false): float
{
    if ($precision < 0 || $precision > 4) {
        throw new InvalidArgumentException('La precisión de cantidad debe estar entre 0 y 4.');
    }
    if (is_bool($value) || $value === null || is_array($value) || is_object($value)) {
        throw new InvalidArgumentException('La cantidad no es válida.');
    }

    if (is_float($value)) {
        if (!is_finite($value)) {
            throw new InvalidArgumentException('La cantidad no es válida.');
        }
        $factor = 10 ** $precision;
        $scaled = $value * $factor;
        // Un float interno ya perdió su escala léxica. Admitimos únicamente el
        // error de representación IEEE-754 alrededor del entero escalado; las
        // fronteras HTTP conservan strings y se validan exactamente más abajo.
        $floatTolerance = max(0.0000001, abs($scaled) * PHP_FLOAT_EPSILON * 4);
        if (abs($scaled - round($scaled)) > $floatTolerance) {
            throw new InvalidArgumentException('La cantidad supera la precisión permitida para su unidad.');
        }
        $text = number_format($value, $precision, '.', '');
    } else {
        $text = trim((string) $value);
    }

    if (!preg_match('/^\+?(?:\d+)(?:\.\d+)?$/', $text)) {
        throw new InvalidArgumentException('La cantidad no es válida.');
    }

    $parts = explode('.', $text, 2);
    $fractionalDigits = isset($parts[1]) ? strlen($parts[1]) : 0;
    if ($fractionalDigits > $precision) {
        throw new InvalidArgumentException('La cantidad supera la precisión permitida para su unidad.');
    }

    $normalized = (float) $text;
    if (!is_finite($normalized) || ($allowZero ? $normalized < 0 : $normalized <= 0)) {
        throw new InvalidArgumentException($allowZero
            ? 'La cantidad no puede ser negativa.'
            : 'La cantidad debe ser mayor que cero.');
    }
    if ($normalized > erp_catalog_max_operational_quantity()) {
        throw new InvalidArgumentException('La cantidad supera el máximo operativo permitido.');
    }

    return $normalized;
}

function erp_catalog_format_quantity(mixed $value, int $precision, string $symbol = ''): string
{
    $precision = max(0, min(4, $precision));
    $formatted = number_format((float) $value, $precision, ',', '.');
    $symbol = trim($symbol);
    return $symbol === '' ? $formatted : $formatted . ' ' . $symbol;
}

function erp_catalog_fetch_categories(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            c.id,
            c.name,
            c.slug,
            COUNT(p.id) AS linked_count
        FROM erp_product_categories c
        LEFT JOIN erp_products p ON p.category_id = c.id
        GROUP BY c.id, c.name, c.slug
        ORDER BY c.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_fetch_brands(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            b.id,
            b.name,
            b.slug,
            COUNT(p.id) AS linked_count
        FROM erp_product_brands b
        LEFT JOIN erp_products p ON p.brand_id = b.id
        GROUP BY b.id, b.name, b.slug
        ORDER BY b.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_fetch_types(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            t.id,
            t.name,
            t.slug,
            COUNT(p.id) AS linked_count
        FROM erp_product_types t
        LEFT JOIN erp_products p ON p.product_type = t.slug
        GROUP BY t.id, t.name, t.slug
        ORDER BY t.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_fetch_attributes(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            a.id,
            a.name,
            a.slug,
            a.input_type,
            a.scope
        FROM erp_product_attributes a
        ORDER BY a.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_fetch_tags(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            t.id,
            t.name,
            t.slug
        FROM erp_product_tags t
        ORDER BY t.name ASC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_fetch_prices(PDO $pdo): array
{
    $rows = [];

    $baseStmt = $pdo->query("
        SELECT
            NULL AS id,
            p.id AS product_id,
            p.sku,
            p.name AS product_name,
            'Base producto' AS price_name,
            p.price_sale AS amount,
            'EUR' AS currency_code,
            1 AS min_quantity,
            p.is_active,
            'base' AS source_type,
            p.created_at
        FROM erp_products p
        ORDER BY p.name ASC
    ");
    if ($baseStmt) {
        $rows = $baseStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $customStmt = $pdo->query("
        SELECT
            pr.id,
            pr.product_id,
            p.sku,
            p.name AS product_name,
            pr.price_name,
            pr.amount,
            pr.currency_code,
            pr.min_quantity,
            pr.is_active,
            'custom' AS source_type,
            pr.created_at
        FROM erp_product_prices pr
        INNER JOIN erp_products p ON p.id = pr.product_id
        ORDER BY p.name ASC, pr.amount ASC, pr.id DESC
    ");
    if ($customStmt) {
        foreach ($customStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function erp_catalog_fetch_packs(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            pk.id,
            pk.product_id,
            pk.notes,
            p.sku,
            p.name AS product_name,
            p.description,
            p.price_cost,
            p.price_sale,
            p.is_active,
            COUNT(pi.id) AS component_count,
            COALESCE(SUM(pi.quantity), 0) AS total_units
        FROM erp_product_packs pk
        INNER JOIN erp_products p ON p.id = pk.product_id
        LEFT JOIN erp_product_pack_items pi ON pi.pack_id = pk.id
        GROUP BY pk.id, pk.product_id, pk.notes, p.sku, p.name, p.description, p.price_cost, p.price_sale, p.is_active
        ORDER BY p.name ASC
    ");
    $packs = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    if ($packs === []) {
        return [];
    }

    $itemsStmt = $pdo->query("
        SELECT
            pi.pack_id,
            pi.quantity,
            c.id AS component_product_id,
            c.sku AS component_sku,
            c.name AS component_name
        FROM erp_product_pack_items pi
        INNER JOIN erp_products c ON c.id = pi.component_product_id
        ORDER BY pi.pack_id ASC, c.name ASC
    ");
    $itemsByPack = [];
    if ($itemsStmt) {
        foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $packId = (int) ($item['pack_id'] ?? 0);
            if ($packId <= 0) {
                continue;
            }
            $itemsByPack[$packId][] = $item;
        }
    }

    foreach ($packs as &$pack) {
        $packId = (int) ($pack['id'] ?? 0);
        $pack['items'] = $itemsByPack[$packId] ?? [];
    }
    unset($pack);

    return $packs;
}

function erp_catalog_fetch_products(PDO $pdo): array
{
    erp_catalog_ensure_schema($pdo);
    $stmt = $pdo->query("
        SELECT
            p.*,
            c.name AS category_name,
            b.name AS brand_name,
            u.code AS unit_code,
            u.name AS unit_name,
            u.symbol AS unit_symbol,
            u.quantity_precision
        FROM erp_products p
        LEFT JOIN erp_product_categories c ON c.id = p.category_id
        LEFT JOIN erp_product_brands b ON b.id = p.brand_id
        LEFT JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        ORDER BY p.created_at DESC, p.id DESC
    ");
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_fetch_product_options(PDO $pdo, bool $stockManagedOnly = false): array
{
    erp_catalog_ensure_schema($pdo);
    $sql = 'SELECT p.id, p.sku, p.name, p.product_type, p.is_stock_managed, p.price_sale, '
        . 'u.code AS unit_code, u.name AS unit_name, u.symbol AS unit_symbol, '
        . 'u.quantity_precision '
        . 'FROM erp_products p LEFT JOIN erp_units_of_measure u ON u.id = p.base_unit_id '
        . 'WHERE p.is_active = 1';
    if ($stockManagedOnly) {
        $sql .= ' AND p.is_stock_managed = 1';
    }
    $sql .= ' ORDER BY p.name ASC';
    $stmt = $pdo->query($sql);
    return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
}

function erp_catalog_type_labels(PDO $pdo): array
{
    $labels = [];
    foreach (erp_catalog_fetch_types($pdo) as $row) {
        $slug = (string) ($row['slug'] ?? '');
        if ($slug !== '') {
            $labels[$slug] = (string) ($row['name'] ?? $slug);
        }
    }
    if ($labels === []) {
        $labels = [
            'simple' => 'Producto simple',
            'service' => 'Servicio',
            'pack' => 'Pack',
        ];
    }
    return $labels;
}

function erp_catalog_attribute_input_type_labels(): array
{
    return [
        'text' => 'Texto',
        'number' => 'Numero',
        'select' => 'Seleccion',
        'boolean' => 'Si/No',
    ];
}

function erp_catalog_attribute_scope_labels(): array
{
    return [
        'product' => 'Producto',
        'variant' => 'Variante',
    ];
}

function erp_catalog_count_products(PDO $pdo): int
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM erp_products');
    return $stmt ? (int) $stmt->fetchColumn() : 0;
}

function erp_catalog_count_active_products(PDO $pdo): int
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM erp_products WHERE is_active = 1');
    return $stmt ? (int) $stmt->fetchColumn() : 0;
}

function erp_catalog_count_custom_prices(PDO $pdo): int
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM erp_product_prices');
    return $stmt ? (int) $stmt->fetchColumn() : 0;
}

function erp_catalog_count_packs(PDO $pdo): int
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM erp_product_packs');
    return $stmt ? (int) $stmt->fetchColumn() : 0;
}

function erp_catalog_assert_term_table(string $table): string
{
    $allowedTables = [
        'erp_product_categories',
        'erp_product_brands',
        'erp_product_types',
        'erp_product_tags',
    ];
    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException('La taxonomía de catálogo no es válida.');
    }
    return $table;
}

function erp_catalog_find_or_create_term(PDO $pdo, string $table, string $name): ?int
{
    $table = erp_catalog_assert_term_table($table);
    $name = trim($name);
    if ($name === '') {
        return null;
    }

    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE name = ? LIMIT 1");
    $stmt->execute([$name]);
    $existingId = $stmt->fetchColumn();
    if ($existingId !== false) {
        return (int) $existingId;
    }

    $baseSlug = erp_catalog_slugify($name);
    $slug = $baseSlug;
    $suffix = 2;
    while (true) {
        $check = $pdo->prepare("SELECT id FROM {$table} WHERE slug = ? LIMIT 1");
        $check->execute([$slug]);
        if ($check->fetchColumn() === false) {
            break;
        }
        $slug = $baseSlug . '-' . $suffix;
        $suffix++;
    }

    $insert = $pdo->prepare("INSERT INTO {$table} (name, slug) VALUES (?, ?)");
    $insert->execute([$name, $slug]);

    return (int) $pdo->lastInsertId();
}

function erp_catalog_generate_unique_product_slug(PDO $pdo, string $name): string
{
    $baseSlug = erp_catalog_slugify($name);
    $slug = $baseSlug;
    $suffix = 2;

    while (true) {
        $stmt = $pdo->prepare('SELECT id FROM erp_products WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        if ($stmt->fetchColumn() === false) {
            return $slug;
        }
        $slug = $baseSlug . '-' . $suffix;
        $suffix++;
    }
}

function erp_catalog_seed_default_types(PDO $pdo): void
{
    $defaults = [
        'simple' => 'Producto simple',
        'service' => 'Servicio',
        'pack' => 'Pack',
    ];

    foreach ($defaults as $slug => $name) {
        $stmt = $pdo->prepare('SELECT id FROM erp_product_types WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        if ($stmt->fetchColumn() !== false) {
            continue;
        }

        $insert = $pdo->prepare('INSERT INTO erp_product_types (name, slug) VALUES (?, ?)');
        $insert->execute([$name, $slug]);
    }
}

function erp_catalog_insert_term(PDO $pdo, string $table, string $name): int
{
    $table = erp_catalog_assert_term_table($table);
    $name = trim($name);
    if ($name === '') {
        throw new InvalidArgumentException('El nombre es obligatorio.');
    }

    $check = $pdo->prepare("SELECT id FROM {$table} WHERE LOWER(name) = LOWER(?) LIMIT 1");
    $check->execute([$name]);
    if ($check->fetchColumn() !== false) {
        throw new RuntimeException('Ya existe un registro con ese nombre.');
    }

    $baseSlug = erp_catalog_slugify($name);
    $slug = $baseSlug;
    $suffix = 2;
    while (true) {
        $slugCheck = $pdo->prepare("SELECT id FROM {$table} WHERE slug = ? LIMIT 1");
        $slugCheck->execute([$slug]);
        if ($slugCheck->fetchColumn() === false) {
            break;
        }
        $slug = $baseSlug . '-' . $suffix;
        $suffix++;
    }

    $insert = $pdo->prepare("INSERT INTO {$table} (name, slug) VALUES (?, ?)");
    $insert->execute([$name, $slug]);
    return (int) $pdo->lastInsertId();
}

function erp_catalog_insert_attribute(PDO $pdo, string $name, string $inputType, string $scope): int
{
    $allowedTypes = array_keys(erp_catalog_attribute_input_type_labels());
    $allowedScopes = array_keys(erp_catalog_attribute_scope_labels());

    if (!in_array($inputType, $allowedTypes, true)) {
        $inputType = 'text';
    }
    if (!in_array($scope, $allowedScopes, true)) {
        $scope = 'product';
    }

    $name = trim($name);
    if ($name === '') {
        throw new InvalidArgumentException('El nombre es obligatorio.');
    }

    $check = $pdo->prepare("SELECT id FROM erp_product_attributes WHERE LOWER(name) = LOWER(?) LIMIT 1");
    $check->execute([$name]);
    if ($check->fetchColumn() !== false) {
        throw new RuntimeException('Ya existe un atributo con ese nombre.');
    }

    $baseSlug = erp_catalog_slugify($name);
    $slug = $baseSlug;
    $suffix = 2;
    while (true) {
        $slugCheck = $pdo->prepare("SELECT id FROM erp_product_attributes WHERE slug = ? LIMIT 1");
        $slugCheck->execute([$slug]);
        if ($slugCheck->fetchColumn() === false) {
            break;
        }
        $slug = $baseSlug . '-' . $suffix;
        $suffix++;
    }

    $insert = $pdo->prepare("INSERT INTO erp_product_attributes (name, slug, input_type, scope) VALUES (?, ?, ?, ?)");
    $insert->execute([$name, $slug, $inputType, $scope]);
    return (int) $pdo->lastInsertId();
}

function erp_catalog_insert_price(PDO $pdo, int $productId, string $priceName, float $amount, string $currencyCode, int $minQuantity, bool $isActive): int
{
    if ($productId <= 0) {
        throw new InvalidArgumentException('El producto es obligatorio.');
    }

    $productCheck = $pdo->prepare('SELECT id FROM erp_products WHERE id = ? LIMIT 1');
    $productCheck->execute([$productId]);
    if ($productCheck->fetchColumn() === false) {
        throw new RuntimeException('El producto seleccionado no existe.');
    }

    $priceName = trim($priceName);
    if ($priceName === '') {
        throw new InvalidArgumentException('El nombre de tarifa es obligatorio.');
    }

    if ($minQuantity < 1) {
        $minQuantity = 1;
    }
    if ($amount < 0) {
        $amount = 0;
    }

    $currencyCode = strtoupper(trim($currencyCode));
    if ($currencyCode === '') {
        $currencyCode = 'EUR';
    }

    $insert = $pdo->prepare("
        INSERT INTO erp_product_prices (product_id, price_name, amount, currency_code, min_quantity, is_active)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $insert->execute([
        $productId,
        $priceName,
        $amount,
        $currencyCode,
        $minQuantity,
        $isActive ? 1 : 0,
    ]);

    return (int) $pdo->lastInsertId();
}

function erp_catalog_insert_pack(
    PDO $pdo,
    string $sku,
    string $name,
    string $description,
    ?int $categoryId,
    ?int $brandId,
    float $priceCost,
    float $priceSale,
    string $notes,
    array $componentRows
): int {
    $sku = trim($sku);
    $name = trim($name);
    if ($sku === '' || $name === '') {
        throw new InvalidArgumentException('SKU y nombre del pack son obligatorios.');
    }

    $normalizedItems = [];
    foreach ($componentRows as $row) {
        $componentId = (int) ($row['component_product_id'] ?? 0);
        $quantity = (float) ($row['quantity'] ?? 0);
        if ($componentId <= 0 || $quantity <= 0) {
            continue;
        }
        $normalizedItems[] = [
            'component_product_id' => $componentId,
            'quantity' => $quantity,
        ];
    }
    if ($normalizedItems === []) {
        throw new InvalidArgumentException('Debes añadir al menos un componente al pack.');
    }

    $skuCheck = $pdo->prepare('SELECT id FROM erp_products WHERE sku = ? LIMIT 1');
    $skuCheck->execute([$sku]);
    if ($skuCheck->fetchColumn() !== false) {
        throw new RuntimeException('El SKU ya existe en catálogo.');
    }

    $slug = erp_catalog_generate_unique_product_slug($pdo, $name);

    $pdo->beginTransaction();
    try {
        $insertProduct = $pdo->prepare("
            INSERT INTO erp_products (sku, name, slug, description, product_type, category_id, brand_id, price_cost, price_sale)
            VALUES (?, ?, ?, ?, 'pack', ?, ?, ?, ?)
        ");
        $insertProduct->execute([
            $sku,
            $name,
            $slug,
            $description !== '' ? $description : null,
            $categoryId,
            $brandId,
            max(0, $priceCost),
            max(0, $priceSale),
        ]);
        $productId = (int) $pdo->lastInsertId();

        $insertPack = $pdo->prepare("INSERT INTO erp_product_packs (product_id, notes) VALUES (?, ?)");
        $insertPack->execute([
            $productId,
            trim($notes) !== '' ? trim($notes) : null,
        ]);
        $packId = (int) $pdo->lastInsertId();

        $componentCheck = $pdo->prepare('SELECT id FROM erp_products WHERE id = ? LIMIT 1');
        $insertItem = $pdo->prepare("
            INSERT INTO erp_product_pack_items (pack_id, component_product_id, quantity)
            VALUES (?, ?, ?)
        ");
        foreach ($normalizedItems as $item) {
            $componentId = (int) $item['component_product_id'];
            $componentCheck->execute([$componentId]);
            if ($componentCheck->fetchColumn() === false) {
                throw new RuntimeException('Uno de los componentes seleccionados no existe.');
            }
            if ($componentId === $productId) {
                throw new RuntimeException('El pack no puede incluirse a sí mismo como componente.');
            }
            $insertItem->execute([
                $packId,
                $componentId,
                $item['quantity'],
            ]);
        }

        $pdo->commit();
        return $packId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
