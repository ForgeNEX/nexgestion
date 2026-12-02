<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../erp_logistica_almacenes/lib.php';

function erp_purchases_quantity_snapshot(array $context): array
{
    return [
        'unit_code' => (string) ($context['unit_code'] ?? 'unit'),
        'unit_name' => (string) ($context['unit_name'] ?? 'Unidad'),
        'unit_symbol' => (string) ($context['unit_symbol'] ?? 'ud'),
        'quantity_precision' => (int) ($context['quantity_precision'] ?? 2),
    ];
}

function erp_purchases_table_exists(PDO $pdo, string $table): bool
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

function erp_purchases_column_exists(PDO $pdo, string $table, string $column): bool
{
    if (!erp_purchases_table_exists($pdo, $table)) {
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

function erp_purchases_ensure_schema(PDO $pdo): void
{
    erp_warehouse_ensure_schema($pdo);
    $sqlite = erp_catalog_is_sqlite($pdo);

    if ($sqlite) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_suppliers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                supplier_code TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                contact_name TEXT NULL,
                tax_id TEXT NULL,
                email TEXT NULL,
                phone TEXT NULL,
                city TEXT NULL,
                lead_time_days INTEGER NOT NULL DEFAULT 0,
                notes TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_number TEXT NOT NULL UNIQUE,
                supplier_id INTEGER NOT NULL,
                warehouse_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'draft',
                currency_code TEXT NOT NULL DEFAULT 'EUR',
                subtotal NUMERIC NOT NULL DEFAULT 0,
                total_tax NUMERIC NOT NULL DEFAULT 0,
                total_amount NUMERIC NOT NULL DEFAULT 0,
                expected_at TEXT NULL,
                ordered_at TEXT NULL,
                received_at TEXT NULL,
                notes TEXT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
                FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_order_lines (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                purchase_order_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                sku TEXT NOT NULL,
                unit_code TEXT NOT NULL DEFAULT 'unit',
                unit_name TEXT NOT NULL DEFAULT 'Unidad',
                unit_symbol TEXT NOT NULL DEFAULT 'ud',
                quantity_precision INTEGER NOT NULL DEFAULT 2,
                is_stock_managed INTEGER NOT NULL DEFAULT 1,
                quantity_ordered NUMERIC NOT NULL DEFAULT 1,
                quantity_received NUMERIC NOT NULL DEFAULT 0,
                unit_cost NUMERIC NOT NULL DEFAULT 0,
                line_total NUMERIC NOT NULL DEFAULT 0,
                line_status TEXT NOT NULL DEFAULT 'pending',
                expected_at TEXT NULL,
                notes TEXT NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_supplier_invoices (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                supplier_id INTEGER NOT NULL,
                purchase_order_id INTEGER NULL,
                invoice_number TEXT NOT NULL,
                invoice_date TEXT NOT NULL,
                amount NUMERIC NOT NULL,
                currency_code TEXT NOT NULL DEFAULT 'EUR',
                category TEXT NOT NULL DEFAULT 'Compras',
                media_id INTEGER NOT NULL,
                core_expense_id INTEGER NOT NULL UNIQUE,
                created_by_user_id INTEGER NULL,
                created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(supplier_id, invoice_number),
                FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
                FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE SET NULL,
                FOREIGN KEY (core_expense_id) REFERENCES core_expenses(id) ON DELETE RESTRICT
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_suppliers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                supplier_code VARCHAR(60) NOT NULL UNIQUE,
                name VARCHAR(190) NOT NULL,
                contact_name VARCHAR(160) NULL,
                tax_id VARCHAR(80) NULL,
                email VARCHAR(190) NULL,
                phone VARCHAR(80) NULL,
                city VARCHAR(160) NULL,
                lead_time_days INT NOT NULL DEFAULT 0,
                notes MEDIUMTEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_suppliers_name (name),
                INDEX idx_erp_suppliers_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_number VARCHAR(60) NOT NULL UNIQUE,
                supplier_id INT NOT NULL,
                warehouse_id INT NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT 'draft',
                currency_code VARCHAR(10) NOT NULL DEFAULT 'EUR',
                subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                total_tax DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                expected_at DATETIME NULL,
                ordered_at DATETIME NULL,
                received_at DATETIME NULL,
                notes MEDIUMTEXT NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_purchase_orders_supplier (supplier_id),
                INDEX idx_erp_purchase_orders_warehouse (warehouse_id),
                INDEX idx_erp_purchase_orders_status (status),
                CONSTRAINT fk_erp_purchase_orders_supplier FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_purchase_orders_warehouse FOREIGN KEY (warehouse_id) REFERENCES erp_warehouses(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_purchase_order_lines (
                id INT AUTO_INCREMENT PRIMARY KEY,
                purchase_order_id INT NOT NULL,
                product_id INT NOT NULL,
                product_name VARCHAR(190) NOT NULL,
                sku VARCHAR(120) NOT NULL,
                unit_code VARCHAR(40) NOT NULL DEFAULT 'unit',
                unit_name VARCHAR(120) NOT NULL DEFAULT 'Unidad',
                unit_symbol VARCHAR(40) NOT NULL DEFAULT 'ud',
                quantity_precision TINYINT UNSIGNED NOT NULL DEFAULT 2,
                is_stock_managed TINYINT(1) NOT NULL DEFAULT 1,
                quantity_ordered DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
                quantity_received DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
                unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                line_status VARCHAR(40) NOT NULL DEFAULT 'pending',
                expected_at DATETIME NULL,
                notes VARCHAR(255) NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_erp_purchase_order_lines_order (purchase_order_id),
                INDEX idx_erp_purchase_order_lines_product (product_id),
                INDEX idx_erp_purchase_order_lines_status (line_status),
                CONSTRAINT fk_erp_purchase_order_lines_order FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE CASCADE,
                CONSTRAINT fk_erp_purchase_order_lines_product FOREIGN KEY (product_id) REFERENCES erp_products(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS erp_supplier_invoices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                supplier_id INT NOT NULL,
                purchase_order_id INT NULL,
                invoice_number VARCHAR(120) NOT NULL,
                invoice_date DATE NOT NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                currency_code VARCHAR(10) NOT NULL DEFAULT 'EUR',
                category VARCHAR(80) NOT NULL DEFAULT 'Compras',
                media_id BIGINT UNSIGNED NOT NULL,
                core_expense_id BIGINT UNSIGNED NOT NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_erp_supplier_invoices_supplier_number (supplier_id, invoice_number),
                UNIQUE KEY uq_erp_supplier_invoices_expense (core_expense_id),
                INDEX idx_erp_supplier_invoices_date (invoice_date),
                CONSTRAINT fk_erp_supplier_invoices_supplier FOREIGN KEY (supplier_id) REFERENCES erp_suppliers(id) ON DELETE RESTRICT,
                CONSTRAINT fk_erp_supplier_invoices_order FOREIGN KEY (purchase_order_id) REFERENCES erp_purchase_orders(id) ON DELETE SET NULL,
                CONSTRAINT fk_erp_supplier_invoices_expense FOREIGN KEY (core_expense_id) REFERENCES core_expenses(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    if (!erp_purchases_column_exists($pdo, 'erp_purchase_order_lines', 'is_stock_managed')) {
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? 'ALTER TABLE erp_purchase_order_lines ADD COLUMN is_stock_managed INTEGER NOT NULL DEFAULT 1'
            : 'ALTER TABLE erp_purchase_order_lines ADD COLUMN is_stock_managed TINYINT(1) NOT NULL DEFAULT 1 AFTER sku'
        );
        $pdo->exec(erp_catalog_is_sqlite($pdo)
            ? 'UPDATE erp_purchase_order_lines SET is_stock_managed = COALESCE((SELECT p.is_stock_managed FROM erp_products p WHERE p.id = erp_purchase_order_lines.product_id), 1)'
            : 'UPDATE erp_purchase_order_lines l INNER JOIN erp_products p ON p.id = l.product_id SET l.is_stock_managed = p.is_stock_managed'
        );
    }

    $quantityColumns = $sqlite
        ? ['unit_code' => "TEXT NOT NULL DEFAULT 'unit'", 'unit_name' => "TEXT NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "TEXT NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'INTEGER NOT NULL DEFAULT 2']
        : ['unit_code' => "VARCHAR(40) NOT NULL DEFAULT 'unit'", 'unit_name' => "VARCHAR(120) NOT NULL DEFAULT 'Unidad'", 'unit_symbol' => "VARCHAR(40) NOT NULL DEFAULT 'ud'", 'quantity_precision' => 'TINYINT UNSIGNED NOT NULL DEFAULT 2'];
    foreach ($quantityColumns as $column => $definition) {
        if (!erp_purchases_column_exists($pdo, 'erp_purchase_order_lines', $column)) {
            $pdo->exec("ALTER TABLE erp_purchase_order_lines ADD COLUMN {$column} {$definition}");
        }
    }
}

function erp_purchases_supplier_status_label(int $isActive): string
{
    return $isActive === 1 ? 'Activo' : 'Inactivo';
}

function erp_purchases_status_options(): array
{
    return [
        'draft' => 'Borrador',
        'sent' => 'Enviado',
        'partial' => 'Parcial',
        'received' => 'Recibido',
        'cancelled' => 'Cancelado',
    ];
}

function erp_purchases_status_label(string $status): string
{
    $options = erp_purchases_status_options();
    return $options[$status] ?? ucfirst($status);
}

function erp_purchases_line_status_label(string $status): string
{
    $labels = [
        'pending' => 'Pendiente',
        'partial' => 'Parcial',
        'received' => 'Recibido',
        'cancelled' => 'Cancelada',
    ];
    return $labels[$status] ?? ucfirst($status);
}

function erp_purchases_fetch_suppliers(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            s.*,
            COUNT(DISTINCT p.id) AS orders_count
        FROM erp_suppliers s
        LEFT JOIN erp_purchase_orders p ON p.supplier_id = s.id
        GROUP BY s.id
        ORDER BY s.name ASC
    ");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_purchases_fetch_supplier_options(PDO $pdo, bool $onlyActive = true): array
{
    $sql = 'SELECT id, supplier_code, name, city, lead_time_days FROM erp_suppliers';
    if ($onlyActive) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY name ASC';
    $stmt = $pdo->query($sql);
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_purchases_fetch_supplier_by_id(PDO $pdo, int $supplierId): ?array
{
    if ($supplierId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM erp_suppliers WHERE id = ? LIMIT 1');
    $stmt->execute([$supplierId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function erp_purchases_fetch_supplier_invoices(PDO $pdo): array
{
    erp_purchases_ensure_schema($pdo);
    $stmt = $pdo->query('SELECT i.*, s.name AS supplier_name, s.supplier_code, p.order_number
        FROM erp_supplier_invoices i
        INNER JOIN erp_suppliers s ON s.id = i.supplier_id
        LEFT JOIN erp_purchase_orders p ON p.id = i.purchase_order_id
        ORDER BY i.invoice_date DESC, i.id DESC');
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_purchases_create_supplier_invoice(PDO $pdo, array $payload, int $groupId, int $actorUserId): array
{
    erp_purchases_ensure_schema($pdo);
    $supplierId = max(0, (int) ($payload['supplier_id'] ?? 0));
    $purchaseOrderId = max(0, (int) ($payload['purchase_order_id'] ?? 0));
    $invoiceNumber = mb_substr(trim((string) ($payload['invoice_number'] ?? '')), 0, 120);
    $invoiceDate = trim((string) ($payload['invoice_date'] ?? ''));
    $amount = round((float) str_replace(',', '.', (string) ($payload['amount'] ?? 0)), 2);
    $currency = strtoupper(mb_substr(trim((string) ($payload['currency_code'] ?? 'EUR')), 0, 10)) ?: 'EUR';
    $category = mb_substr(trim((string) ($payload['category'] ?? 'Compras')), 0, 80) ?: 'Compras';
    $mediaId = max(0, (int) ($payload['media_id'] ?? 0));
    $notes = trim((string) ($payload['notes'] ?? ''));

    if ($groupId <= 0 || $actorUserId <= 0) {
        throw new RuntimeException('No se pudo resolver el espacio de trabajo para registrar la factura de proveedor.');
    }
    if ($supplierId <= 0 || erp_purchases_fetch_supplier_by_id($pdo, $supplierId) === null) {
        throw new InvalidArgumentException('Selecciona un proveedor válido.');
    }
    if ($invoiceNumber === '') {
        throw new InvalidArgumentException('El número de factura del proveedor es obligatorio.');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate)) {
        throw new InvalidArgumentException('La fecha de la factura debe usar el formato YYYY-MM-DD.');
    }
    if ($amount <= 0) {
        throw new InvalidArgumentException('El importe de la factura debe ser mayor que cero.');
    }
    if ($mediaId <= 0 || !erp_purchases_table_exists($pdo, 'core_media')) {
        throw new InvalidArgumentException('Adjunta el comprobante de la factura antes de registrarla.');
    }
    $media = $pdo->prepare('SELECT id FROM core_media WHERE id = ? LIMIT 1');
    $media->execute([$mediaId]);
    if ($media->fetchColumn() === false) {
        throw new InvalidArgumentException('El comprobante seleccionado ya no está disponible.');
    }
    if ($purchaseOrderId > 0) {
        $order = erp_purchases_fetch_order_by_id($pdo, $purchaseOrderId);
        if ($order === null || (int) ($order['supplier_id'] ?? 0) !== $supplierId) {
            throw new InvalidArgumentException('El pedido seleccionado no pertenece al proveedor indicado.');
        }
    }
    $duplicate = $pdo->prepare('SELECT id FROM erp_supplier_invoices WHERE supplier_id = ? AND invoice_number = ? LIMIT 1');
    $duplicate->execute([$supplierId, $invoiceNumber]);
    if ($duplicate->fetchColumn() !== false) {
        throw new RuntimeException('Esta factura ya fue registrada para el proveedor seleccionado.');
    }

    require_once dirname(__DIR__, 2) . '/src/Application/Service/ExpenseService.php';
    $supplier = erp_purchases_fetch_supplier_by_id($pdo, $supplierId);
    $title = 'Factura proveedor ' . $invoiceNumber . ' · ' . (string) ($supplier['name'] ?? 'Proveedor');
    $description = 'Origen ERP Compras. Factura de proveedor ' . $invoiceNumber
        . ($purchaseOrderId > 0 ? ' vinculada al pedido #' . $purchaseOrderId . '.' : '.')
        . ($notes !== '' ? "\n" . $notes : '');
    $expenseService = new \App\Application\Service\ExpenseService($pdo);
    $expense = $expenseService->create($groupId, [
        'title' => $title,
        'description' => $description,
        'category' => $category,
        'tags' => ['erp', 'compras', 'factura-proveedor'],
        'amount' => $amount,
        'currency' => $currency,
        'expense_date' => $invoiceDate,
    ], $actorUserId);
    if (!($expense['ok'] ?? false) || (int) ($expense['data']['id'] ?? 0) <= 0) {
        throw new RuntimeException((string) ($expense['error'] ?? 'No se pudo crear el gasto del core.'));
    }
    $expenseId = (int) $expense['data']['id'];
    $insert = $pdo->prepare('INSERT INTO erp_supplier_invoices (supplier_id, purchase_order_id, invoice_number, invoice_date, amount, currency_code, category, media_id, core_expense_id, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insert->execute([$supplierId, $purchaseOrderId > 0 ? $purchaseOrderId : null, $invoiceNumber, $invoiceDate, $amount, $currency, $category, $mediaId, $expenseId, $actorUserId]);
    $invoiceId = (int) $pdo->lastInsertId();
    $pdo->prepare("UPDATE core_media SET entity_type = 'expense', entity_id = ? WHERE id = ?")->execute([$expenseId, $mediaId]);

    return ['invoice_id' => $invoiceId, 'core_expense_id' => $expenseId];
}

function erp_purchases_generate_supplier_code(PDO $pdo): string
{
    do {
        $code = 'SUP-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $stmt = $pdo->prepare('SELECT id FROM erp_suppliers WHERE supplier_code = ? LIMIT 1');
        $stmt->execute([$code]);
        $exists = $stmt->fetchColumn() !== false;
    } while ($exists);
    return $code;
}

function erp_purchases_generate_order_number(PDO $pdo): string
{
    do {
        $number = 'PO-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $stmt = $pdo->prepare('SELECT id FROM erp_purchase_orders WHERE order_number = ? LIMIT 1');
        $stmt->execute([$number]);
        $exists = $stmt->fetchColumn() !== false;
    } while ($exists);
    return $number;
}

function erp_purchases_normalize_order_lines(array $productIds, array $quantities, array $unitCosts, array $expectedAt = [], array $notes = []): array
{
    $lines = [];
    $count = max(count($productIds), count($quantities), count($unitCosts));
    for ($i = 0; $i < $count; $i++) {
        $productId = (int) ($productIds[$i] ?? 0);
        $quantity = $quantities[$i] ?? 0;
        $unitCost = (float) ($unitCosts[$i] ?? 0);
        $lineExpectedAt = trim((string) ($expectedAt[$i] ?? ''));
        $lineNotes = trim((string) ($notes[$i] ?? ''));
        if ($productId <= 0 || !is_numeric($quantity) || (float) $quantity <= 0) {
            continue;
        }
        $lines[] = [
            'product_id' => $productId,
            'quantity_ordered' => $quantity,
            'unit_cost' => $unitCost,
            'expected_at' => $lineExpectedAt !== '' ? $lineExpectedAt : null,
            'notes' => $lineNotes !== '' ? $lineNotes : null,
        ];
    }

    if ($lines === []) {
        throw new InvalidArgumentException('Debes añadir al menos una línea de compra válida.');
    }

    return $lines;
}

function erp_purchases_create_supplier(PDO $pdo, array $payload): int
{
    $id = (int) ($payload['id'] ?? 0);
    $name = trim((string) ($payload['name'] ?? ''));
    if ($name === '') {
        throw new InvalidArgumentException('El nombre del proveedor es obligatorio.');
    }

    $contactName = trim((string) ($payload['contact_name'] ?? ''));
    $taxId = trim((string) ($payload['tax_id'] ?? ''));
    $email = trim((string) ($payload['email'] ?? ''));
    $phone = trim((string) ($payload['phone'] ?? ''));
    $city = trim((string) ($payload['city'] ?? ''));
    $leadTimeDays = max(0, (int) ($payload['lead_time_days'] ?? 0));
    $notes = trim((string) ($payload['notes'] ?? ''));
    $isActive = (int) ($payload['is_active'] ?? 1) === 1 ? 1 : 0;

    if ($id > 0) {
        $stmt = $pdo->prepare("
            UPDATE erp_suppliers
            SET name = ?, contact_name = ?, tax_id = ?, email = ?, phone = ?, city = ?, lead_time_days = ?, notes = ?, is_active = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $name,
            $contactName !== '' ? $contactName : null,
            $taxId !== '' ? $taxId : null,
            $email !== '' ? $email : null,
            $phone !== '' ? $phone : null,
            $city !== '' ? $city : null,
            $leadTimeDays,
            $notes !== '' ? $notes : null,
            $isActive,
            $id,
        ]);
        return $id;
    }

    $supplierCode = erp_purchases_generate_supplier_code($pdo);
    $stmt = $pdo->prepare("
        INSERT INTO erp_suppliers (supplier_code, name, contact_name, tax_id, email, phone, city, lead_time_days, notes, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $supplierCode,
        $name,
        $contactName !== '' ? $contactName : null,
        $taxId !== '' ? $taxId : null,
        $email !== '' ? $email : null,
        $phone !== '' ? $phone : null,
        $city !== '' ? $city : null,
        $leadTimeDays,
        $notes !== '' ? $notes : null,
        $isActive,
    ]);

    return (int) $pdo->lastInsertId();
}

function erp_purchases_create_order(PDO $pdo, int $supplierId, int $warehouseId, array $lines, string $status, ?string $expectedAt, ?string $notes, int $currentUserId): array
{
    if ($supplierId <= 0 || $warehouseId <= 0) {
        throw new InvalidArgumentException('Proveedor y almacén son obligatorios.');
    }
    if (!array_key_exists($status, erp_purchases_status_options())) {
        $status = 'draft';
    }

    $productIds = array_column($lines, 'product_id');
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmtProducts = $pdo->prepare("
        SELECT id, sku, name, is_stock_managed, tax_rate, price_cost
        FROM erp_products
        WHERE id IN ($placeholders)
    ");
    $stmtProducts->execute($productIds);
    $products = [];
    foreach ($stmtProducts->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $products[(int) $row['id']] = $row;
    }

    $subtotal = 0.0;
    $totalTax = 0.0;
    $linePayloads = [];
    foreach ($lines as $line) {
        $productId = (int) $line['product_id'];
        $product = $products[$productId] ?? null;
        if (!$product) {
            throw new RuntimeException('Producto no encontrado en catálogo.');
        }
        $quantityContext = erp_catalog_fetch_product_quantity_context($pdo, $productId);
        $quantity = erp_catalog_normalize_quantity(
            $line['quantity_ordered'] ?? 0,
            (int) ($quantityContext['quantity_precision'] ?? 2)
        );
        $unitCost = (float) ($line['unit_cost'] > 0 ? $line['unit_cost'] : (float) ($product['price_cost'] ?? 0));
        $lineTotal = $quantity * $unitCost;
        $taxRate = (float) ($product['tax_rate'] ?? 21.0);
        $lineTax = $lineTotal * ($taxRate / 100);
        $subtotal += $lineTotal;
        $totalTax += $lineTax;
        $linePayloads[] = [
            'product_id' => $productId,
            'product_name' => (string) $product['name'],
            'sku' => (string) $product['sku'],
            'is_stock_managed' => (int) ($product['is_stock_managed'] ?? 1),
            ...erp_purchases_quantity_snapshot($quantityContext),
            'quantity_ordered' => $quantity,
            'unit_cost' => $unitCost,
            'line_total' => $lineTotal,
            'expected_at' => $line['expected_at'],
            'notes' => $line['notes'],
        ];
    }

    $orderNumber = erp_purchases_generate_order_number($pdo);
    $orderedAt = $status === 'sent' ? date('Y-m-d H:i:s') : null;
    $stmt = $pdo->prepare("
        INSERT INTO erp_purchase_orders (
            order_number, supplier_id, warehouse_id, status, currency_code, subtotal, total_tax, total_amount, expected_at, ordered_at, notes, created_by_user_id
        )
        VALUES (?, ?, ?, ?, 'EUR', ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $orderNumber,
        $supplierId,
        $warehouseId,
        $status,
        round($subtotal, 2),
        round($totalTax, 2),
        round($subtotal + $totalTax, 2),
        $expectedAt,
        $orderedAt,
        $notes,
        $currentUserId > 0 ? $currentUserId : null,
    ]);

    $orderId = (int) $pdo->lastInsertId();
    $stmtLine = $pdo->prepare("
        INSERT INTO erp_purchase_order_lines (
            purchase_order_id, product_id, product_name, sku, is_stock_managed, unit_code, unit_name, unit_symbol, quantity_precision, quantity_ordered, quantity_received, unit_cost, line_total, line_status, expected_at, notes
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 'pending', ?, ?)
    ");
    foreach ($linePayloads as $line) {
        $stmtLine->execute([
            $orderId,
            $line['product_id'],
            $line['product_name'],
            $line['sku'],
            $line['is_stock_managed'],
            $line['unit_code'],
            $line['unit_name'],
            $line['unit_symbol'],
            $line['quantity_precision'],
            $line['quantity_ordered'],
            $line['unit_cost'],
            $line['line_total'],
            $line['expected_at'],
            $line['notes'],
        ]);
    }

    return [
        'order_id' => $orderId,
        'order_number' => $orderNumber,
    ];
}

function erp_purchases_fetch_orders(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            o.*,
            s.name AS supplier_name,
            s.supplier_code,
            w.name AS warehouse_name,
            COUNT(l.id) AS lines_count,
            COALESCE(SUM(CASE WHEN l.quantity_received > 0 THEN 1 ELSE 0 END), 0) AS received_lines_count,
            COALESCE(SUM(CASE WHEN l.quantity_received + 0.00001 >= l.quantity_ordered THEN 1 ELSE 0 END), 0) AS completed_lines_count
        FROM erp_purchase_orders o
        INNER JOIN erp_suppliers s ON s.id = o.supplier_id
        INNER JOIN erp_warehouses w ON w.id = o.warehouse_id
        LEFT JOIN erp_purchase_order_lines l ON l.purchase_order_id = o.id
        GROUP BY o.id
        ORDER BY o.created_at DESC, o.id DESC
    ");
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

function erp_purchases_fetch_order_by_id(PDO $pdo, int $orderId): ?array
{
    if ($orderId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT
            o.*,
            s.name AS supplier_name,
            s.supplier_code,
            s.contact_name,
            s.email AS supplier_email,
            s.phone AS supplier_phone,
            w.name AS warehouse_name,
            w.code AS warehouse_code
        FROM erp_purchase_orders o
        INNER JOIN erp_suppliers s ON s.id = o.supplier_id
        INNER JOIN erp_warehouses w ON w.id = o.warehouse_id
        WHERE o.id = ?
        LIMIT 1
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return null;
    }

    $stmtLines = $pdo->prepare("
        SELECT
            l.*
        FROM erp_purchase_order_lines l
        WHERE l.purchase_order_id = ?
        ORDER BY l.id ASC
    ");
    $stmtLines->execute([$orderId]);
    $order['lines'] = $stmtLines->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return $order;
}

function erp_purchases_recalculate_order_status(PDO $pdo, int $orderId): void
{
    $stmt = $pdo->prepare("
        SELECT quantity_ordered, quantity_received, line_status
        FROM erp_purchase_order_lines
        WHERE purchase_order_id = ?
    ");
    $stmt->execute([$orderId]);
    $lines = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($lines === []) {
        return;
    }

    $allReceived = true;
    $anyReceived = false;
    foreach ($lines as $line) {
        $ordered = (float) ($line['quantity_ordered'] ?? 0);
        $received = (float) ($line['quantity_received'] ?? 0);
        if ($received > 0) {
            $anyReceived = true;
        }
        if ($received + 0.00001 < $ordered) {
            $allReceived = false;
        }
    }

    $status = 'sent';
    $receivedAt = null;
    if ($allReceived) {
        $status = 'received';
        $receivedAt = date('Y-m-d H:i:s');
    } elseif ($anyReceived) {
        $status = 'partial';
    }

    $stmtUpdate = $pdo->prepare("
        UPDATE erp_purchase_orders
        SET status = ?, received_at = COALESCE(?, received_at)
        WHERE id = ?
    ");
    $stmtUpdate->execute([$status, $receivedAt, $orderId]);
}

function erp_purchases_receive_line(PDO $pdo, int $lineId, float $receiveQty, int $currentUserId): array
{
    if ($lineId <= 0 || $receiveQty <= 0) {
        throw new InvalidArgumentException('Línea y cantidad de recepción son obligatorias.');
    }

    $stmt = $pdo->prepare("
        SELECT
            l.*,
            o.order_number,
            o.id AS order_id,
            o.warehouse_id,
            o.status AS order_status
        FROM erp_purchase_order_lines l
        INNER JOIN erp_purchase_orders o ON o.id = l.purchase_order_id
        WHERE l.id = ?
        LIMIT 1
    ");
    $stmt->execute([$lineId]);
    $line = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$line) {
        throw new RuntimeException('La línea de compra no existe.');
    }

    $receiveQty = erp_catalog_normalize_quantity(
        $receiveQty,
        (int) ($line['quantity_precision'] ?? 2)
    );

    $ordered = (float) ($line['quantity_ordered'] ?? 0);
    $received = (float) ($line['quantity_received'] ?? 0);
    $remaining = $ordered - $received;
    if ($remaining <= 0) {
        throw new RuntimeException('La línea ya está completamente recibida.');
    }
    if ($receiveQty - $remaining > 0.00001) {
        throw new RuntimeException('La cantidad supera lo pendiente por recibir.');
    }

    $newReceived = $received + $receiveQty;
    $lineStatus = $newReceived + 0.00001 >= $ordered ? 'received' : 'partial';

    $stmtUpdate = $pdo->prepare("
        UPDATE erp_purchase_order_lines
        SET quantity_received = ?, line_status = ?, updated_at = ?
        WHERE id = ?
    ");
    $stmtUpdate->execute([$newReceived, $lineStatus, date('Y-m-d H:i:s'), $lineId]);

    if ((int) ($line['is_stock_managed'] ?? 1) === 1) {
        $notes = 'Recepción compra ' . (string) ($line['order_number'] ?? '') . ' · línea #' . $lineId;
        erp_warehouse_apply_entry(
            $pdo,
            (int) ($line['warehouse_id'] ?? 0),
            (int) ($line['product_id'] ?? 0),
            $receiveQty,
            $notes,
            $currentUserId,
            false
        );
    }

    erp_purchases_recalculate_order_status($pdo, (int) ($line['order_id'] ?? 0));

    return [
        'order_id' => (int) ($line['order_id'] ?? 0),
        'order_number' => (string) ($line['order_number'] ?? ''),
        'line_status' => $lineStatus,
    ];
}

function erp_purchases_update_order_status(PDO $pdo, int $orderId, string $status): void
{
    $options = erp_purchases_status_options();
    if ($orderId <= 0 || !array_key_exists($status, $options)) {
        throw new InvalidArgumentException('Pedido o estado no válido.');
    }

    $orderedAt = null;
    if ($status === 'sent') {
        $orderedAt = date('Y-m-d H:i:s');
    }
    $receivedAt = $status === 'received' ? date('Y-m-d H:i:s') : null;

    $stmt = $pdo->prepare("
        UPDATE erp_purchase_orders
        SET status = ?, ordered_at = COALESCE(?, ordered_at), received_at = CASE WHEN ? IS NOT NULL THEN ? ELSE received_at END
        WHERE id = ?
    ");
    $stmt->execute([$status, $orderedAt, $receivedAt, $receivedAt, $orderId]);
}

function erp_purchases_fetch_dashboard_snapshot(PDO $pdo): array
{
    $summary = [
        'suppliers' => 0,
        'orders_open' => 0,
        'orders_partial' => 0,
        'orders_received_30d' => 0,
        'amount_open' => 0.0,
    ];

    $summaryStmt = $pdo->query("
        SELECT
            (SELECT COUNT(*) FROM erp_suppliers WHERE is_active = 1) AS suppliers,
            (SELECT COUNT(*) FROM erp_purchase_orders WHERE status IN ('draft','sent','partial')) AS orders_open,
            (SELECT COUNT(*) FROM erp_purchase_orders WHERE status = 'partial') AS orders_partial,
            (SELECT COUNT(*) FROM erp_purchase_orders WHERE status = 'received' AND created_at >= " . (erp_catalog_is_sqlite($pdo) ? "datetime('now','-30 day')" : "DATE_SUB(NOW(), INTERVAL 30 DAY)") . ") AS orders_received_30d,
            (SELECT COALESCE(SUM(total_amount),0) FROM erp_purchase_orders WHERE status IN ('draft','sent','partial')) AS amount_open
    ");
    if ($summaryStmt) {
        $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: $summary;
    }

    return ['summary' => $summary];
}
