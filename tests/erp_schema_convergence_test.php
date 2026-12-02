<?php
declare(strict_types=1);

$root = dirname(__DIR__);
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "erp_schema_convergence_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

require_once $root . '/config.php';
require_once $root . '/src/Modulos/GestorModulos.php';

$assertions = 0;
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$assertions, &$failures): void {
    $assertions++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$modules = [
    'erp_logistica_catalogo',
    'erp_logistica_almacenes',
    'erp_logistica_ventas',
    'erp_logistica_envios',
    'erp_logistica_compras',
    'erp_logistica_recepcion',
    'erp_logistica_pos',
];

$newDatabase = static function (): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL)');
    $pdo->exec('CREATE TABLE core_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT)');
    return $pdo;
};

$legacySql = static function (string $slug, string $sql): string {
    $sql = preg_replace('/^CREATE(?: UNIQUE)? INDEX[^;]+;\s*$/mi', '', $sql) ?? $sql;

    if ($slug === 'erp_logistica_catalogo') {
        $sql = preg_replace('/^\s*is_stock_managed\s+[^,]+,?\s*$/mi', '', $sql) ?? $sql;
        $sql = preg_replace('/CREATE TABLE IF NOT EXISTS erp_units_of_measure\s*\(.*?\);\s*/si', '', $sql) ?? $sql;
        $sql = preg_replace('/INSERT OR IGNORE INTO erp_units_of_measure\s*\(.*?\)\s*VALUES\s*.*?;\s*/si', '', $sql) ?? $sql;
        $sql = preg_replace_callback(
            '/CREATE TABLE IF NOT EXISTS erp_products\s*\(.*?\);/si',
            static fn (array $match): string => preg_replace('/^\s*base_unit_id\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
            $sql
        ) ?? $sql;
    }

    if ($slug === 'erp_logistica_ventas') {
        $legacyTableColumns = [
            'erp_sales_orders' => ['warehouse_id'],
            'erp_sales_order_lines' => ['is_stock_managed', 'tax_percent', 'reserved_quantity', 'shipped_quantity', 'returned_quantity', 'unit_code', 'unit_name', 'unit_symbol', 'quantity_precision'],
            'erp_sales_return_lines' => ['unit_code', 'unit_name', 'unit_symbol', 'quantity_precision'],
        ];
        foreach ($legacyTableColumns as $table => $columns) {
            $sql = preg_replace_callback(
                '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?\);/si',
                static function (array $match) use ($columns): string {
                    $block = $match[0];
                    foreach ($columns as $column) {
                        $block = preg_replace('/^\s*' . preg_quote($column, '/') . '\s+[^,]+,?\s*$/mi', '', $block) ?? $block;
                    }
                    return $block;
                },
                $sql
            ) ?? $sql;
        }
        foreach (['erp_sales_commercial_links', 'erp_sales_order_reservations'] as $table) {
            $sql = preg_replace(
                '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?\);\s*/si',
                '',
                $sql
            ) ?? $sql;
        }
    }

    if ($slug === 'erp_logistica_compras') {
        $sql = preg_replace_callback(
            '/CREATE TABLE IF NOT EXISTS erp_purchase_order_lines\s*\(.*?\);/si',
            static fn (array $match): string => preg_replace('/^\s*(?:is_stock_managed|unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
            $sql
        ) ?? $sql;
    }

    if ($slug === 'erp_logistica_recepcion') {
        $sql = preg_replace_callback(
            '/CREATE TABLE IF NOT EXISTS erp_purchase_receipt_lines\s*\(.*?\);/si',
            static fn (array $match): string => preg_replace('/^\s*(?:unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
            $sql
        ) ?? $sql;
    }

    if ($slug === 'erp_logistica_envios') {
        $sql = preg_replace('/^\s*source_location_id\s+[^,]+,?\s*$/mi', '', $sql) ?? $sql;
        $sql = preg_replace('/^\s*FOREIGN KEY\s*\(source_location_id\)[^\n]+\R?/mi', '', $sql) ?? $sql;
        foreach (['erp_sales_delivery_notes', 'erp_sales_delivery_note_lines'] as $table) {
            $sql = preg_replace_callback(
                '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?\);/si',
                static function (array $match): string {
                    $block = preg_replace('/^\s*FOREIGN KEY\s*\([^\n]+\R?/mi', '', $match[0]) ?? $match[0];
                    $block = preg_replace('/^\s*(?:unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $block) ?? $block;
                    return preg_replace('/,\s*\);$/s', "\n);", $block) ?? $block;
                },
                $sql
            ) ?? $sql;
        }
        $sql = preg_replace_callback(
            '/CREATE TABLE IF NOT EXISTS erp_shipment_lines\s*\(.*?\);/si',
            static fn (array $match): string => preg_replace('/^\s*(?:unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
            $sql
        ) ?? $sql;
    }

    return $sql;
};

$install = static function (PDO $pdo, bool $legacy) use ($root, $modules, $legacySql): void {
    foreach ($modules as $slug) {
        $sql = (string) file_get_contents($root . '/modules/' . $slug . '/db/install.sqlite.sql');
        $pdo->exec($legacy ? $legacySql($slug, $sql) : $sql);
    }
};

$migrate = static function (PDO $pdo) use ($root, $modules): void {
    $manager = new App\Modulos\GestorModulos($pdo, $root);
    $method = new ReflectionMethod($manager, 'ejecutarMigracionesModulo');
    $method->setAccessible(true);
    foreach ($modules as $slug) {
        $method->invoke($manager, $slug, ['path' => $root . '/modules/' . $slug]);
    }
};

$normalizeDefault = static function (mixed $value): ?string {
    if ($value === null) {
        return null;
    }
    return strtolower(trim((string) $value, " \t\n\r\0\x0B'\"()"));
};

$schemaSnapshot = static function (PDO $pdo, array $tables) use ($normalizeDefault): array {
    $snapshot = [];
    foreach ($tables as $table) {
        if (preg_match('/^[a-z0-9_]+$/', $table) !== 1) {
            throw new RuntimeException('Nombre de tabla no seguro en el contrato ERP.');
        }

        $columns = [];
        foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll() as $column) {
            $columns[(string) $column['name']] = [
                'type' => strtoupper((string) $column['type']),
                'notnull' => (int) $column['notnull'],
                'default' => $normalizeDefault($column['dflt_value']),
                'pk' => (int) $column['pk'],
            ];
        }
        ksort($columns);

        $foreignKeys = [];
        foreach ($pdo->query('PRAGMA foreign_key_list(' . $table . ')')->fetchAll() as $foreignKey) {
            $foreignKeys[] = implode('|', [
                (string) $foreignKey['from'],
                (string) $foreignKey['table'],
                (string) $foreignKey['to'],
                strtoupper((string) $foreignKey['on_update']),
                strtoupper((string) $foreignKey['on_delete']),
            ]);
        }
        sort($foreignKeys, SORT_STRING);

        $indexes = [];
        $uniques = [];
        foreach ($pdo->query('PRAGMA index_list(' . $table . ')')->fetchAll() as $index) {
            $indexName = (string) $index['name'];
            $indexColumns = array_column(
                $pdo->query("PRAGMA index_info('" . str_replace("'", "''", $indexName) . "')")->fetchAll(),
                'name'
            );
            $signature = implode(',', array_map('strval', $indexColumns));
            if ((string) ($index['origin'] ?? '') === 'c') {
                $indexes[$indexName] = [(int) $index['unique'], $signature];
            } elseif ((int) $index['unique'] === 1) {
                $uniques[] = $signature;
            }
        }
        ksort($indexes);
        sort($uniques, SORT_STRING);
        $snapshot[$table] = compact('columns', 'foreignKeys', 'indexes', 'uniques');
    }
    ksort($snapshot);
    return $snapshot;
};

$contract = json_decode((string) file_get_contents($root . '/modules/ERP_DATA_CONTRACT.json'), true);
$tables = array_keys(is_array($contract) ? ($contract['table_ownership'] ?? []) : []);
sort($tables, SORT_STRING);

$fresh = $newDatabase();
$install($fresh, false);
$migrate($fresh);

$legacy = $newDatabase();
$install($legacy, true);
$legacy->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente legacy')");
$legacy->exec("INSERT INTO erp_products (id, sku, name, slug, product_type) VALUES (1, 'LEGACY-1', 'Producto legacy', 'producto-legacy', 'simple'), (2, 'LEGACY-SVC', 'Servicio legacy', 'servicio-legacy', 'service')");
$legacy->exec("INSERT INTO erp_warehouses (id, code, name) VALUES (1, 'LEG', 'Almacén legacy')");
$legacy->exec("INSERT INTO erp_warehouse_locations (id, warehouse_id, code, name) VALUES (1, 1, 'A-01', 'Ubicación legacy')");
$legacy->exec("INSERT INTO erp_sales_orders (id, order_number, client_id, status) VALUES (1, 'SO-LEGACY', 1, 'confirmed')");
    $legacy->exec("INSERT INTO erp_sales_order_lines (id, order_id, product_id, product_name, sku, quantity, unit_price, line_total) VALUES (1, 1, 1, 'Producto legacy', 'LEGACY-1', 1.125, 10, 11.25)");
    $legacy->exec("INSERT INTO erp_sales_returns (id, return_number, order_id, client_id, status) VALUES (1, 'SR-LEGACY', 1, 1, 'requested')");
    $legacy->exec("INSERT INTO erp_sales_return_lines (id, return_id, order_line_id, product_id, product_name, sku, quantity, unit_price, line_total) VALUES (1, 1, 1, 1, 'Producto legacy', 'LEGACY-1', 0.125, 10, 1.25)");
$legacy->exec("INSERT INTO erp_suppliers (id, supplier_code, name) VALUES (1, 'SUP-LEGACY', 'Proveedor legacy')");
$legacy->exec("INSERT INTO erp_purchase_orders (id, order_number, supplier_id, warehouse_id) VALUES (1, 'PO-LEGACY', 1, 1)");
    $legacy->exec("INSERT INTO erp_purchase_order_lines (id, purchase_order_id, product_id, product_name, sku, quantity_ordered, unit_cost, line_total) VALUES (1, 1, 2, 'Servicio legacy', 'LEGACY-SVC', 1.125, 15, 16.875)");
    $legacy->exec("INSERT INTO erp_purchase_receipts (id, receipt_number, purchase_order_id, supplier_id, warehouse_id, status, lines_count, total_units) VALUES (1, 'PR-LEGACY', 1, 1, 1, 'posted', 1, 0.125)");
    $legacy->exec("INSERT INTO erp_purchase_receipt_lines (id, receipt_id, purchase_order_line_id, product_id, product_name, sku, quantity_received, unit_cost, line_total) VALUES (1, 1, 1, 2, 'Servicio legacy', 'LEGACY-SVC', 0.125, 15, 1.875)");
$legacy->exec("INSERT INTO erp_shipments (id, shipment_number, order_id, warehouse_id, status) VALUES (1, 'SH-LEGACY', 1, 1, 'prepared')");
    $legacy->exec("INSERT INTO erp_shipment_lines (id, shipment_id, order_line_id, product_id, product_name, sku, quantity) VALUES (1, 1, 1, 1, 'Producto legacy', 'LEGACY-1', 1.125)");
$legacy->exec("INSERT INTO erp_sales_delivery_notes (id, delivery_note_number, shipment_id, order_id, client_id, warehouse_id) VALUES (1, 'DN-LEGACY', 1, 1, 1, 1)");
    $legacy->exec("INSERT INTO erp_sales_delivery_note_lines (id, delivery_note_id, shipment_line_id, product_id, product_name, sku, quantity) VALUES (1, 1, 1, 1, 'Producto legacy', 'LEGACY-1', 1.125)");
$migrate($legacy);

$globalLegacy = $newDatabase();
$install($globalLegacy, true);
$globalLegacy->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente global legacy')");
$globalLegacy->exec("INSERT INTO erp_products (id, sku, name, slug, product_type) VALUES (1, 'GLOBAL-LEGACY', 'Producto global legacy', 'producto-global-legacy', 'simple')");
$globalLegacy->exec("INSERT INTO erp_warehouses (id, code, name) VALUES (1, 'GLOB', 'Almacén global legacy')");
$globalLegacy->exec("INSERT INTO erp_sales_orders (id, order_number, client_id, status) VALUES (1, 'SO-GLOBAL', 1, 'confirmed')");
$globalLegacy->exec("INSERT INTO erp_sales_order_lines (id, order_id, product_id, product_name, sku, quantity, unit_price, line_total) VALUES (1, 1, 1, 'Producto global legacy', 'GLOBAL-LEGACY', 1.125, 10, 11.25)");
$globalLegacy->exec("INSERT INTO erp_shipments (id, shipment_number, order_id, warehouse_id, status) VALUES (1, 'SH-GLOBAL', 1, 1, 'prepared')");
$globalLegacy->exec("INSERT INTO erp_shipment_lines (id, shipment_id, order_line_id, product_id, product_name, sku, quantity) VALUES (1, 1, 1, 1, 'Producto global legacy', 'GLOBAL-LEGACY', 1.125)");
$globalManager = new App\Modulos\GestorModulos($globalLegacy, $root);
$manifestMethod = new ReflectionMethod($globalManager, 'obtenerManifiestos');
$manifestMethod->setAccessible(true);
$globalManifests = $manifestMethod->invoke($globalManager);
$globalStatus = [];
foreach ($globalManifests as $slug => $manifest) {
    $installed = (bool) ($manifest['is_core'] ?? false) || in_array($slug, $modules, true);
    $globalStatus[$slug] = ['installed' => $installed, 'enabled' => $installed];
}
foreach (['stateCache' => $globalStatus, 'synchronizationCompleted' => true] as $propertyName => $value) {
    $property = new ReflectionProperty($globalManager, $propertyName);
    $property->setAccessible(true);
    $property->setValue($globalManager, $value);
}
$globalUpdate = $globalManager->actualizarModulosInstalados();
$assert(
    (bool) ($globalUpdate['ok'] ?? false),
    'La actualización global respeta depends_on al migrar una base ERP legacy'
);
$globalMigrationOrder = [];
foreach ($globalLegacy->query('SELECT module_slug, MIN(id) AS first_id FROM module_schema_migrations GROUP BY module_slug')->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $globalMigrationOrder[(string) ($row['module_slug'] ?? '')] = (int) ($row['first_id'] ?? 0);
}
$assert(
    ($globalMigrationOrder['erp_logistica_ventas'] ?? PHP_INT_MAX)
        < ($globalMigrationOrder['erp_logistica_envios'] ?? 0),
    'La actualización global migra Ventas antes que su consumidor Envíos'
);

$assert(count($tables) === 43, 'El arnés compara las 43 tablas del contrato ERP');
$freshSchema = $schemaSnapshot($fresh, $tables);
$legacySchema = $schemaSnapshot($legacy, $tables);
foreach ($tables as $table) {
    $assert(
        ($freshSchema[$table] ?? null) === ($legacySchema[$table] ?? null),
        $table . ': fresh-install y legacy-update convergen en columnas, FKs, uniques e índices SQLite'
    );
}
$requiredIndexes = [
    'erp_location_stock_balances' => ['idx_erp_location_stock_lookup'],
    'erp_sales_orders' => ['idx_erp_sales_orders_client', 'idx_erp_sales_orders_status'],
    'erp_sales_order_reservations' => ['idx_erp_sales_reservations_order', 'idx_erp_sales_reservations_line', 'idx_erp_sales_reservations_lookup'],
    'erp_sales_returns' => ['idx_erp_sales_returns_order', 'idx_erp_sales_returns_client', 'idx_erp_sales_returns_status'],
    'erp_customer_loyalty_accounts' => ['idx_erp_loyalty_accounts_client'],
    'erp_customer_loyalty_movements' => ['idx_erp_loyalty_movements_client'],
    'erp_shipments' => ['idx_erp_shipments_status', 'idx_erp_shipments_order'],
    'erp_shipment_lines' => ['idx_erp_shipment_lines_source_location'],
    'erp_warranty_cases' => ['idx_erp_warranty_status'],
    'erp_sales_delivery_notes' => ['idx_erp_delivery_note_client'],
    'erp_suppliers' => ['idx_erp_suppliers_name', 'idx_erp_suppliers_active'],
    'erp_purchase_orders' => ['idx_erp_purchase_orders_supplier', 'idx_erp_purchase_orders_warehouse', 'idx_erp_purchase_orders_status'],
    'erp_purchase_order_lines' => ['idx_erp_purchase_order_lines_order', 'idx_erp_purchase_order_lines_product', 'idx_erp_purchase_order_lines_status'],
    'erp_supplier_invoices' => ['idx_erp_supplier_invoices_date'],
    'erp_purchase_receipts' => ['idx_erp_purchase_receipts_order', 'idx_erp_purchase_receipts_supplier', 'idx_erp_purchase_receipts_warehouse'],
    'erp_purchase_receipt_lines' => ['idx_erp_purchase_receipt_lines_receipt', 'idx_erp_purchase_receipt_lines_order_line'],
    'erp_pos_cash_sessions' => ['idx_erp_pos_cash_open'],
    'erp_pos_payments' => ['idx_erp_pos_payment_session'],
];
foreach ($requiredIndexes as $table => $indexNames) {
    foreach ($indexNames as $indexName) {
        $assert(isset($freshSchema[$table]['indexes'][$indexName]), $table . ': existe el índice operativo ' . $indexName);
    }
}
$assert(isset($freshSchema['erp_shipment_lines']['columns']['source_location_id']), 'Las líneas de expedición incluyen ubicación origen en el esquema final');
$assert(count($freshSchema['erp_sales_delivery_notes']['foreignKeys'] ?? []) === 3, 'Los albaranes declaran sus tres FKs de cabecera');
$assert(count($freshSchema['erp_sales_delivery_note_lines']['foreignKeys'] ?? []) === 2, 'Las líneas de albarán declaran sus dos FKs');
$assert((string) $legacy->query('SELECT order_number FROM erp_sales_orders WHERE id = 1')->fetchColumn() === 'SO-LEGACY', 'La migración conserva el pedido legacy');
$assert((string) $legacy->query('SELECT shipment_number FROM erp_shipments WHERE id = 1')->fetchColumn() === 'SH-LEGACY', 'La migración conserva la expedición legacy');
$assert((string) $legacy->query('SELECT delivery_note_number FROM erp_sales_delivery_notes WHERE id = 1')->fetchColumn() === 'DN-LEGACY', 'La migración conserva el albarán legacy');
$assert((int) $legacy->query('SELECT is_stock_managed FROM erp_products WHERE id = 1')->fetchColumn() === 1, 'La migración conserva inventariables los productos legacy por defecto');
$assert((int) $legacy->query('SELECT is_stock_managed FROM erp_products WHERE id = 2')->fetchColumn() === 1, 'La migración no reclasifica silenciosamente servicios legacy');
$assert((int) $legacy->query('SELECT is_stock_managed FROM erp_sales_order_lines WHERE id = 1')->fetchColumn() === 1, 'La migración materializa el snapshot inventariable de venta legacy');
$assert((int) $legacy->query('SELECT is_stock_managed FROM erp_purchase_order_lines WHERE id = 1')->fetchColumn() === 1, 'La migración materializa el snapshot inventariable de compra legacy');
$snapshotTables = [
    'erp_sales_order_lines',
    'erp_sales_return_lines',
    'erp_purchase_order_lines',
    'erp_purchase_receipt_lines',
    'erp_shipment_lines',
    'erp_sales_delivery_note_lines',
];
foreach ($snapshotTables as $table) {
    $columns = $freshSchema[$table]['columns'] ?? [];
    $assert(
        isset($columns['unit_code'], $columns['unit_name'], $columns['unit_symbol'], $columns['quantity_precision'])
            && ($columns['unit_code']['default'] ?? null) === 'unit'
            && ($columns['unit_name']['default'] ?? null) === 'unidad'
            && ($columns['unit_symbol']['default'] ?? null) === 'ud'
            && ($columns['quantity_precision']['default'] ?? null) === '2',
        $table . ': publica snapshots completos de unidad y precisión con defaults seguros'
    );
}
foreach ($snapshotTables as $table) {
    $snapshot = $legacy->query('SELECT unit_code, unit_name, unit_symbol, quantity_precision FROM ' . $table . ' WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $assert(
        $snapshot === ['unit_code' => 'unit', 'unit_name' => 'Unidad', 'unit_symbol' => 'ud', 'quantity_precision' => 2],
        $table . ': el backfill legacy conserva el snapshot de unidad segura'
    );
}
$assert($legacy->query('PRAGMA foreign_key_check')->fetchAll() === [], 'La actualización legacy no deja violaciones de claves foráneas');

$expectedMigrationFiles = 0;
foreach ($modules as $slug) {
    $mysqlFiles = array_map('basename', glob($root . '/modules/' . $slug . '/db/migrations/mysql/*.sql') ?: []);
    $sqliteFiles = array_map('basename', glob($root . '/modules/' . $slug . '/db/migrations/sqlite/*.sql') ?: []);
    sort($mysqlFiles, SORT_STRING);
    sort($sqliteFiles, SORT_STRING);
    $assert($mysqlFiles === $sqliteFiles, $slug . ': MySQL y SQLite publican el mismo historial de migraciones');
    $expectedMigrationFiles += count($sqliteFiles);
}
$applied = (int) $legacy->query("SELECT COUNT(*) FROM module_schema_migrations WHERE status = 'applied'")->fetchColumn();
$assert($applied === $expectedMigrationFiles, 'GestorModulos registra todas las migraciones ERP como aplicadas');
$assert((int) $legacy->query("SELECT COUNT(*) FROM module_schema_migrations WHERE status <> 'applied'")->fetchColumn() === 0, 'No quedan migraciones ERP fallidas o pendientes');

echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
