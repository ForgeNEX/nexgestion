<?php
declare(strict_types=1);

/**
 * Certificación opcional del ciclo ERP contra MySQL/MariaDB real.
 *
 * Seguridad: sin ERP_MYSQL_CERTIFY=1 no carga configuración ni abre una
 * conexión. Cuando se habilita, usa las credenciales configuradas solo para
 * crear una base efímera generada por este proceso y la elimina en finally.
 * Nunca abre, consulta ni modifica DB_NAME.
 */

if ((string) getenv('ERP_MYSQL_CERTIFY') !== '1') {
    echo "[SKIP] Define ERP_MYSQL_CERTIFY=1 para ejecutar la certificación MySQL aislada.\n";
    exit(0);
}

if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] PDO MySQL no está disponible en este host.\n";
    exit(0);
}

require_once __DIR__ . '/../config.php';

if (strtolower((string) DB_DRIVER) !== 'mysql') {
    echo "[SKIP] La configuración activa no usa MySQL.\n";
    exit(0);
}

$databaseName = 'nexgestion_erp100c_' . bin2hex(random_bytes(12));
$legacyDatabaseName = 'nexgestion_erp200b_legacy_' . bin2hex(random_bytes(12));
if (preg_match('/^nexgestion_erp100c_[a-f0-9]{24}$/', $databaseName) !== 1) {
    throw new RuntimeException('No se pudo generar un nombre seguro para la base de certificación.');
}
if (preg_match('/^nexgestion_erp200b_legacy_[a-f0-9]{24}$/', $legacyDatabaseName) !== 1) {
    throw new RuntimeException('No se pudo generar un nombre seguro para la base legacy de certificación.');
}

$quoteIdentifier = static function (string $identifier): string {
    if (preg_match('/^nexgestion_erp(?:100c|200b_legacy)_[a-f0-9]{24}$/', $identifier) !== 1) {
        throw new InvalidArgumentException('Nombre de base de certificación rechazado.');
    }

    return '`' . $identifier . '`';
};

$assertions = 0;
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$assertions, &$failures): void {
    $assertions++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = null;
$databaseCreated = false;
$legacyDatabaseCreated = false;
$exitCode = 1;
$stage = 'connect';

try {
    $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', DB_HOST, DB_PORT);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $stage = 'create_database';
    $quotedDatabase = $quoteIdentifier($databaseName);
    $pdo->exec('CREATE DATABASE ' . $quotedDatabase . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databaseCreated = true;
    $pdo->exec('USE ' . $quotedDatabase);

    $stage = 'create_core_fixtures';
    $pdo->exec('CREATE TABLE clients (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL, email VARCHAR(190) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE core_expenses (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec("INSERT INTO clients (name) VALUES ('Cliente certificación ERP')");

    $installOrder = [
        'erp_logistica_catalogo',
        'erp_logistica_almacenes',
        'erp_logistica_ventas',
        'erp_logistica_envios',
        'erp_logistica_pos',
        'erp_logistica_compras',
        'erp_logistica_recepcion',
    ];
    foreach ($installOrder as $moduleSlug) {
        $stage = 'install_' . $moduleSlug;
        $installPath = __DIR__ . '/../modules/' . $moduleSlug . '/db/install.mysql.sql';
        $sql = file_get_contents($installPath);
        if (!is_string($sql) || trim($sql) === '') {
            throw new RuntimeException('Falta el instalador MySQL de un módulo ERP.');
        }
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
    }

    require_once __DIR__ . '/../src/Modulos/GestorModulos.php';
    $migrationManager = new App\Modulos\GestorModulos($pdo, dirname(__DIR__));
    $runModuleMigrations = new ReflectionMethod($migrationManager, 'ejecutarMigracionesModulo');
    $runModuleMigrations->setAccessible(true);
    foreach ($installOrder as $moduleSlug) {
        $stage = 'migrate_' . $moduleSlug;
        $runModuleMigrations->invoke($migrationManager, $moduleSlug, [
            'path' => __DIR__ . '/../modules/' . $moduleSlug,
        ]);
    }

    require_once __DIR__ . '/../modules/erp_logistica_catalogo/lib.php';
    require_once __DIR__ . '/../modules/erp_logistica_almacenes/lib.php';
    require_once __DIR__ . '/../modules/erp_logistica_ventas/lib.php';
    require_once __DIR__ . '/../modules/erp_logistica_envios/lib.php';
    require_once __DIR__ . '/../modules/erp_logistica_pos/lib.php';
    require_once __DIR__ . '/../modules/erp_logistica_compras/lib.php';
    require_once __DIR__ . '/../modules/erp_logistica_recepcion/lib.php';

    $stage = 'verify_engines';
    $requiredTables = [
        'erp_products', 'erp_warehouses', 'erp_stock_balances', 'erp_stock_movements',
        'erp_sales_orders', 'erp_sales_order_lines', 'erp_sales_order_reservations',
        'erp_shipments', 'erp_shipment_lines', 'erp_sales_returns', 'erp_sales_return_lines',
        'erp_pos_cash_sessions', 'erp_pos_payments', 'erp_suppliers', 'erp_purchase_orders',
        'erp_purchase_order_lines', 'erp_purchase_receipts', 'erp_purchase_receipt_lines',
    ];
    $placeholders = implode(',', array_fill(0, count($requiredTables), '?'));
    $engineStatement = $pdo->prepare(
        'SELECT table_name, engine FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (' . $placeholders . ')'
    );
    $engineStatement->execute($requiredTables);
    $engines = [];
    foreach ($engineStatement->fetchAll() as $row) {
        $engines[(string) $row['table_name']] = strtoupper((string) $row['engine']);
    }
    foreach ($requiredTables as $table) {
        $assert(($engines[$table] ?? '') === 'INNODB', $table . ' existe y usa InnoDB');
    }
    $assert(
        (int) $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'erp_shipment_lines' AND column_name = 'source_location_id'")->fetchColumn() === 1,
        'El instalador final incluye la ubicación origen de la línea expedida'
    );
    $assert(
        (int) $pdo->query("SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name IN ('erp_sales_delivery_notes', 'erp_sales_delivery_note_lines')")->fetchColumn() === 5,
        'El esquema MySQL final conserva las cinco FKs contractuales de albaranes'
    );
    $inventoryColumn = $pdo->query("SELECT column_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'erp_products' AND column_name = 'is_stock_managed'")->fetch() ?: [];
    $assert(
        strtolower((string) ($inventoryColumn['column_type'] ?? '')) === 'tinyint(1)'
            && (string) ($inventoryColumn['is_nullable'] ?? '') === 'NO'
            && (string) ($inventoryColumn['column_default'] ?? '') === '1',
        'La política inventariable MySQL es booleana, obligatoria y compatible por defecto'
    );
    $quantityColumns = [
        'erp_sales_order_lines' => ['quantity', 'reserved_quantity', 'shipped_quantity', 'returned_quantity'],
        'erp_sales_order_reservations' => ['quantity'],
        'erp_sales_return_lines' => ['quantity'],
        'erp_purchase_order_lines' => ['quantity_ordered', 'quantity_received'],
        'erp_purchase_receipts' => ['total_units'],
        'erp_purchase_receipt_lines' => ['quantity_received'],
        'erp_stock_balances' => ['quantity'],
        'erp_stock_movements' => ['quantity_delta'],
        'erp_stock_transfers' => ['quantity'],
        'erp_stock_relocations' => ['quantity'],
        'erp_location_stock_balances' => ['quantity'],
        'erp_shipment_lines' => ['quantity'],
        'erp_sales_delivery_note_lines' => ['quantity'],
    ];
    $quantityColumn = $pdo->prepare(
        'SELECT column_type FROM information_schema.columns '
        . 'WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    foreach ($quantityColumns as $table => $columns) {
        foreach ($columns as $column) {
            $quantityColumn->execute([$table, $column]);
            $assert(
                strtolower((string) $quantityColumn->fetchColumn()) === 'decimal(18,4)',
                $table . '.' . $column . ': MySQL conserva DECIMAL(18,4) para cantidades operativas'
            );
        }
    }
    $migrationFiles = 0;
    foreach ($installOrder as $moduleSlug) {
        $migrationFiles += count(glob(__DIR__ . '/../modules/' . $moduleSlug . '/db/migrations/mysql/*.sql') ?: []);
    }
    $assert(
        (int) $pdo->query("SELECT COUNT(*) FROM module_schema_migrations WHERE status = 'applied'")->fetchColumn() === $migrationFiles,
        'GestorModulos aplica y registra todo el historial ERP MySQL sobre instalación nueva'
    );

    $stage = 'seed_erp';
    $pdo->exec("INSERT INTO erp_warehouses (code, name) VALUES ('CERT', 'Almacén certificación')");
    $pdo->exec("INSERT INTO erp_products (sku, name, slug, base_unit_id, price_cost, price_sale, tax_rate) VALUES ('ERP-100C-01', 'Producto certificación', 'producto-certificacion-erp-100c', 3, 8.00, 12.00, 21.00)");
    $warehouseId = (int) $pdo->query("SELECT id FROM erp_warehouses WHERE code = 'CERT'")->fetchColumn();
    $productId = (int) $pdo->query("SELECT id FROM erp_products WHERE sku = 'ERP-100C-01'")->fetchColumn();
    $clientId = (int) $pdo->query("SELECT id FROM clients WHERE name = 'Cliente certificación ERP'")->fetchColumn();
    $actorUserId = 1;

    $stage = 'purchase_receipt_cycle';
    $supplierId = erp_purchases_create_supplier($pdo, ['name' => 'Proveedor certificación ERP']);
    $purchase = erp_purchases_create_order($pdo, $supplierId, $warehouseId, [[
        'product_id' => $productId,
        'quantity_ordered' => 12.125,
        'unit_cost' => 8.0,
        'expected_at' => null,
        'notes' => null,
    ]], 'sent', null, 'Compra de certificación', $actorUserId);
    $purchaseDetail = erp_purchases_fetch_order_by_id($pdo, (int) $purchase['order_id']);
    $purchaseLineId = (int) ($purchaseDetail['lines'][0]['id'] ?? 0);
    $receipt = erp_receipts_create_from_purchase_order($pdo, (int) $purchase['order_id'], [$purchaseLineId => 12.125], null, 'Recepción de certificación', $actorUserId);
    $assert((int) ($receipt['receipt_id'] ?? 0) > 0, 'Compra y recepción crean un albarán de recepción');
    $assert(erp_warehouse_get_balance($pdo, $warehouseId, $productId) === 12.125, 'La recepción incrementa el stock físico con precisión fraccionaria');
    $assert((string) ($pdo->query('SELECT status FROM erp_purchase_orders WHERE id = ' . (int) $purchase['order_id'])->fetchColumn() ?: '') === 'received', 'La recepción completa cierra el pedido de compra');

    $stage = 'sales_reservation_cycle';
    $sale = erp_sales_create_order($pdo, $clientId, [['product_id' => $productId, 'quantity' => 5.125]], 'confirmed', 'Venta certificación', $warehouseId, $actorUserId);
    $saleId = (int) $sale['order_id'];
    $saleDetail = erp_sales_fetch_order_detail($pdo, $saleId);
    $saleLineId = (int) ($saleDetail['lines'][0]['id'] ?? 0);
    $assert((float) ($saleDetail['lines'][0]['reserved_quantity'] ?? 0) === 5.125, 'La venta confirmada reserva stock con precisión fraccionaria');
    $assert(erp_sales_get_available_stock($pdo, $warehouseId, $productId) === 7.0, 'La reserva reduce el stock disponible sin alterar el físico');

    $stage = 'shipment_cycle';
    $shipment = erp_shipping_create_shipment($pdo, $saleId, $warehouseId, [[
        'order_line_id' => $saleLineId,
        'quantity' => 5.125,
    ]], 'CertCarrier', 'ERP100C-TRACK', 'dispatched', 'Expedición de certificación', $actorUserId);
    $assert((int) ($shipment['shipment_id'] ?? 0) > 0, 'La expedición crea su cabecera');
    $assert(erp_warehouse_get_balance($pdo, $warehouseId, $productId) === 7.0, 'La expedición descuenta el stock físico');
    $assert((string) ($pdo->query('SELECT status FROM erp_sales_orders WHERE id = ' . $saleId)->fetchColumn() ?: '') === 'shipped', 'La expedición completa actualiza el pedido');

    $stage = 'return_cycle';
    $return = erp_sales_create_return($pdo, $saleLineId, $warehouseId, 2.125, 'requested', 'general', 'Devolución certificación', $actorUserId);
    erp_sales_update_return_management($pdo, (int) $return['return_id'], 'received', 'general', 'Devolución recibida', $warehouseId, $actorUserId);
    $returnedSale = erp_sales_fetch_order_detail($pdo, $saleId);
    $assert((float) ($returnedSale['lines'][0]['returned_quantity'] ?? 0) === 2.125, 'La devolución recibida actualiza la cantidad derivada con precisión fraccionaria');
    $assert(erp_warehouse_get_balance($pdo, $warehouseId, $productId) === 9.125, 'La devolución reingresa stock');

    $stage = 'pos_open_cash';
    $cash = erp_pos_open_cash_session($pdo, $warehouseId, $actorUserId, 50.0, 'Caja certificación');
    $stage = 'pos_create_sale';
    $pos = erp_pos_create_sale($pdo, $clientId, [['product_id' => $productId, 'quantity' => 2.0]], $warehouseId, 'TPV', 'Venta TPV certificación', $actorUserId, 'cash');
    $stage = 'pos_fetch_order';
    $posOrder = erp_sales_fetch_order_detail($pdo, (int) $pos['order_id']);
    $assert((string) ($posOrder['status'] ?? '') === 'delivered', 'TPV entrega la venta de contado');
    $assert(erp_warehouse_get_balance($pdo, $warehouseId, $productId) === 7.125, 'TPV descuenta stock físico');
    $stage = 'pos_close_cash';
    $close = erp_pos_close_cash_session($pdo, (int) $cash['id'], $actorUserId, 79.04, 'Cierre certificación');
    $assert(abs((float) ($close['expected_cash'] ?? 0) - 79.04) < 0.00001, 'El cierre de caja calcula efectivo esperado');

    $stage = 'non_stock_service_cycle';
    $pdo->exec("INSERT INTO erp_products (sku, name, slug, product_type, is_stock_managed, price_sale, tax_rate) VALUES ('ERP-SVC-CERT', 'Servicio certificación', 'servicio-certificacion-erp', 'service', 0, 30.00, 21.00)");
    $serviceProductId = (int) $pdo->query("SELECT id FROM erp_products WHERE sku = 'ERP-SVC-CERT'")->fetchColumn();
    $serviceMovementCount = (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceProductId)->fetchColumn();
    $serviceSale = erp_sales_create_order($pdo, $clientId, [['product_id' => $serviceProductId, 'quantity' => 2.0]], 'confirmed', 'Servicio certificación', null, $actorUserId);
    $serviceSaleId = (int) $serviceSale['order_id'];
    $serviceSaleDetail = erp_sales_fetch_order_detail($pdo, $serviceSaleId);
    $serviceSaleLineId = (int) ($serviceSaleDetail['lines'][0]['id'] ?? 0);
    $assert((int) ($serviceSaleDetail['lines'][0]['is_stock_managed'] ?? 1) === 0, 'MySQL fotografía la política no inventariable en la venta');
    $assert((int) $pdo->query('SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ' . $serviceSaleId)->fetchColumn() === 0, 'MySQL no reserva stock para un servicio');
    $completedServiceSale = erp_sales_complete_counter_sale($pdo, $serviceSaleId, $actorUserId);
    $assert(
        (string) ($completedServiceSale['status'] ?? '') === 'delivered'
            && (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceProductId)->fetchColumn() === $serviceMovementCount,
        'MySQL entrega el servicio sin salida física'
    );
    $serviceReturn = erp_sales_create_return($pdo, $serviceSaleLineId, 0, 1.0, 'received', 'general', 'Retorno servicio certificación', $actorUserId);
    $serviceReturnRow = $pdo->query('SELECT warehouse_id FROM erp_sales_returns WHERE id = ' . (int) $serviceReturn['return_id'])->fetch() ?: [];
    $assert(
        (int) ($serviceReturn['return_id'] ?? 0) > 0
            && array_key_exists('warehouse_id', $serviceReturnRow)
            && $serviceReturnRow['warehouse_id'] === null
            && (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceProductId)->fetchColumn() === $serviceMovementCount,
        'MySQL registra la devolución comercial del servicio sin almacén ni reingreso'
    );
    $servicePurchase = erp_purchases_create_order($pdo, $supplierId, $warehouseId, [[
        'product_id' => $serviceProductId,
        'quantity_ordered' => 1.0,
        'unit_cost' => 12.0,
        'expected_at' => null,
        'notes' => null,
    ]], 'sent', null, 'Compra de servicio certificación', $actorUserId);
    $servicePurchaseDetail = erp_purchases_fetch_order_by_id($pdo, (int) $servicePurchase['order_id']);
    $servicePurchaseLineId = (int) ($servicePurchaseDetail['lines'][0]['id'] ?? 0);
    $assert((int) ($servicePurchaseDetail['lines'][0]['is_stock_managed'] ?? 1) === 0, 'MySQL fotografía la política no inventariable en la compra');
    $serviceReceipt = erp_receipts_create_from_purchase_order($pdo, (int) $servicePurchase['order_id'], [$servicePurchaseLineId => 1.0], null, 'Recepción servicio certificación', $actorUserId);
    $assert(
        (int) ($serviceReceipt['receipt_id'] ?? 0) > 0
            && erp_warehouse_get_balance($pdo, $warehouseId, $serviceProductId) === 0.0
            && (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceProductId)->fetchColumn() === $serviceMovementCount,
        'MySQL recibe administrativamente el servicio sin entrada física'
    );

    $stage = 'snapshot_fresh_schema';
    $contract = json_decode((string) file_get_contents(__DIR__ . '/../modules/ERP_DATA_CONTRACT.json'), true);
    $contractTables = array_keys(is_array($contract) ? ($contract['table_ownership'] ?? []) : []);
    sort($contractTables, SORT_STRING);
    $mysqlSchemaSnapshot = static function (PDO $connection, array $tables): array {
        $placeholders = implode(',', array_fill(0, count($tables), '?'));
        $columns = $connection->prepare(
            'SELECT table_name, column_name, column_type, is_nullable, column_default, extra '
            . 'FROM information_schema.columns WHERE table_schema = DATABASE() '
            . 'AND table_name IN (' . $placeholders . ') ORDER BY table_name, column_name'
        );
        $columns->execute($tables);
        $foreignKeys = $connection->prepare(
            'SELECT k.table_name, k.constraint_name, k.column_name, k.referenced_table_name, '
            . 'k.referenced_column_name, r.update_rule, r.delete_rule '
            . 'FROM information_schema.key_column_usage k '
            . 'INNER JOIN information_schema.referential_constraints r '
            . 'ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name '
            . 'WHERE k.table_schema = DATABASE() AND k.table_name IN (' . $placeholders . ') '
            . 'AND k.referenced_table_name IS NOT NULL ORDER BY k.table_name, k.constraint_name, k.ordinal_position'
        );
        $foreignKeys->execute($tables);
        $indexes = $connection->prepare(
            'SELECT table_name, index_name, non_unique, seq_in_index, column_name '
            . 'FROM information_schema.statistics WHERE table_schema = DATABASE() '
            . 'AND table_name IN (' . $placeholders . ') ORDER BY table_name, index_name, seq_in_index'
        );
        $indexes->execute($tables);
        return [
            'columns' => $columns->fetchAll(),
            'foreign_keys' => $foreignKeys->fetchAll(),
            'indexes' => $indexes->fetchAll(),
        ];
    };
    $freshSchema = $mysqlSchemaSnapshot($pdo, $contractTables);

    $stage = 'create_legacy_database';
    $quotedLegacyDatabase = $quoteIdentifier($legacyDatabaseName);
    $pdo->exec('CREATE DATABASE ' . $quotedLegacyDatabase . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $legacyDatabaseCreated = true;
    $pdo->exec('USE ' . $quotedLegacyDatabase);
    $pdo->exec('CREATE TABLE clients (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(180) NOT NULL, email VARCHAR(190) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE core_expenses (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $legacyMysqlSql = static function (string $slug, string $sql): string {
        if ($slug === 'erp_logistica_catalogo') {
            $sql = preg_replace('/^\s*is_stock_managed\s+[^,]+,?\s*$/mi', '', $sql) ?? $sql;
            $sql = preg_replace('/CREATE TABLE IF NOT EXISTS erp_units_of_measure\s*\(.*?\) ENGINE=.*?;\s*/si', '', $sql) ?? $sql;
            $sql = preg_replace('/INSERT IGNORE INTO erp_units_of_measure\s*\(.*?\)\s*VALUES\s*.*?;\s*/si', '', $sql) ?? $sql;
            $sql = preg_replace_callback(
                '/CREATE TABLE IF NOT EXISTS erp_products\s*\(.*?\) ENGINE=/si',
                static fn (array $match): string => preg_replace('/^\s*(?:base_unit_id|INDEX\s+idx_erp_products_base_unit)\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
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
                    '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?\) ENGINE=/si',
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
                    '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?\) ENGINE=.*?;\s*/si',
                    '',
                    $sql
                ) ?? $sql;
            }
            $sql = str_replace(
                ['DECIMAL(18,4) NOT NULL DEFAULT 1.0000', 'DECIMAL(18,4) NOT NULL DEFAULT 0.0000'],
                ['DECIMAL(12,2) NOT NULL DEFAULT 1.00', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00'],
                $sql
            );
        }
        if ($slug === 'erp_logistica_compras') {
            $sql = preg_replace_callback(
                '/CREATE TABLE IF NOT EXISTS erp_purchase_order_lines\s*\(.*?\) ENGINE=/si',
                static fn (array $match): string => preg_replace('/^\s*(?:is_stock_managed|unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
                $sql
            ) ?? $sql;
            $sql = str_replace(
                ['DECIMAL(18,4) NOT NULL DEFAULT 1.0000', 'DECIMAL(18,4) NOT NULL DEFAULT 0.0000'],
                ['DECIMAL(12,2) NOT NULL DEFAULT 1.00', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00'],
                $sql
            );
        }
        if ($slug === 'erp_logistica_recepcion') {
            $sql = preg_replace_callback(
                '/CREATE TABLE IF NOT EXISTS erp_purchase_receipt_lines\s*\(.*?\) ENGINE=/si',
                static fn (array $match): string => preg_replace('/^\s*(?:unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
                $sql
            ) ?? $sql;
            $sql = str_replace('DECIMAL(18,4) NOT NULL DEFAULT 0.0000', 'DECIMAL(12,2) NOT NULL DEFAULT 0.00', $sql);
        }
        if ($slug === 'erp_logistica_almacenes') {
            $sql = str_replace(
                ['DECIMAL(18,4) NOT NULL DEFAULT 0.0000', 'DECIMAL(18,4) NOT NULL'],
                ['DECIMAL(12,2) NOT NULL DEFAULT 0.00', 'DECIMAL(12,2) NOT NULL'],
                $sql
            );
        }
        if ($slug === 'erp_logistica_envios') {
            $sql = preg_replace('/^\s*source_location_id\s+[^,]+,?\s*$/mi', '', $sql) ?? $sql;
            $sql = preg_replace('/^\s*(?:CONSTRAINT\s+\S+\s+)?FOREIGN KEY\s*\(source_location_id\)[^\n]+\R?/mi', '', $sql) ?? $sql;
            $sql = preg_replace('/^\s*INDEX\s+idx_erp_shipment_lines_source_location[^\n]+\R?/mi', '', $sql) ?? $sql;
            foreach (['erp_sales_delivery_notes', 'erp_sales_delivery_note_lines'] as $table) {
                $sql = preg_replace_callback(
                    '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\(.*?\) ENGINE=/si',
                    static function (array $match): string {
                        $block = preg_replace('/^\s*CONSTRAINT\s+\S+\s+FOREIGN KEY[^\n]+\R?/mi', '', $match[0]) ?? $match[0];
                        $block = preg_replace('/^\s*(?:unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $block) ?? $block;
                        return preg_replace('/,\s*\) ENGINE=$/s', "\n) ENGINE=", $block) ?? $block;
                    },
                    $sql
                ) ?? $sql;
            }
            $sql = preg_replace_callback(
                '/CREATE TABLE IF NOT EXISTS erp_shipment_lines\s*\(.*?\) ENGINE=/si',
                static fn (array $match): string => preg_replace('/^\s*(?:unit_code|unit_name|unit_symbol|quantity_precision)\s+[^,]+,?\s*$/mi', '', $match[0]) ?? $match[0],
                $sql
            ) ?? $sql;
            $sql = str_replace('DECIMAL(18,4) NOT NULL DEFAULT 1.0000', 'DECIMAL(12,2) NOT NULL DEFAULT 1.00', $sql);
            $sql = preg_replace('/,\s*\) ENGINE=/s', "\n) ENGINE=", $sql) ?? $sql;
        }
        return $sql;
    };

    foreach ($installOrder as $moduleSlug) {
        $stage = 'legacy_install_' . $moduleSlug;
        $installPath = __DIR__ . '/../modules/' . $moduleSlug . '/db/install.mysql.sql';
        $sql = $legacyMysqlSql($moduleSlug, (string) file_get_contents($installPath));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
    }
    $pdo->exec('ALTER TABLE erp_shipments ADD UNIQUE INDEX order_id (order_id)');
    $pdo->exec("INSERT INTO clients (id, name) VALUES (1, 'Cliente legacy ERP')");
    $pdo->exec("INSERT INTO erp_products (id, sku, name, slug, product_type) VALUES (1, 'LEGACY-ERP', 'Producto legacy ERP', 'producto-legacy-erp', 'simple'), (2, 'LEGACY-SVC', 'Servicio legacy ERP', 'servicio-legacy-erp', 'service')");
    $pdo->exec("INSERT INTO erp_warehouses (id, code, name) VALUES (1, 'LEG', 'Almacén legacy ERP')");
    $pdo->exec("INSERT INTO erp_sales_orders (id, order_number, client_id, status) VALUES (1, 'SO-LEGACY', 1, 'confirmed')");
    $pdo->exec("INSERT INTO erp_sales_order_lines (id, order_id, product_id, product_name, sku, quantity, unit_price, line_total) VALUES (1, 1, 1, 'Producto legacy ERP', 'LEGACY-ERP', 1.125, 10, 11.25)");
    $pdo->exec("INSERT INTO erp_sales_returns (id, return_number, order_id, client_id, status) VALUES (1, 'SR-LEGACY', 1, 1, 'requested')");
    $pdo->exec("INSERT INTO erp_sales_return_lines (id, return_id, order_line_id, product_id, product_name, sku, quantity, unit_price, line_total) VALUES (1, 1, 1, 1, 'Producto legacy ERP', 'LEGACY-ERP', 0.125, 10, 1.25)");
    $pdo->exec("INSERT INTO erp_suppliers (id, supplier_code, name) VALUES (1, 'SUP-LEGACY', 'Proveedor legacy ERP')");
    $pdo->exec("INSERT INTO erp_purchase_orders (id, order_number, supplier_id, warehouse_id) VALUES (1, 'PO-LEGACY', 1, 1)");
    $pdo->exec("INSERT INTO erp_purchase_order_lines (id, purchase_order_id, product_id, product_name, sku, quantity_ordered, unit_cost, line_total) VALUES (1, 1, 2, 'Servicio legacy ERP', 'LEGACY-SVC', 1.125, 15, 16.875)");
    $pdo->exec("INSERT INTO erp_purchase_receipts (id, receipt_number, purchase_order_id, supplier_id, warehouse_id, status, lines_count, total_units) VALUES (1, 'PR-LEGACY', 1, 1, 1, 'posted', 1, 0.125)");
    $pdo->exec("INSERT INTO erp_purchase_receipt_lines (id, receipt_id, purchase_order_line_id, product_id, product_name, sku, quantity_received, unit_cost, line_total) VALUES (1, 1, 1, 2, 'Servicio legacy ERP', 'LEGACY-SVC', 0.125, 15, 1.875)");
    $pdo->exec("INSERT INTO erp_shipments (id, shipment_number, order_id, warehouse_id, status) VALUES (1, 'SH-LEGACY', 1, 1, 'prepared')");
    $pdo->exec("INSERT INTO erp_shipment_lines (id, shipment_id, order_line_id, product_id, product_name, sku, quantity) VALUES (1, 1, 1, 1, 'Producto legacy ERP', 'LEGACY-ERP', 1.125)");
    $pdo->exec("INSERT INTO erp_sales_delivery_notes (id, delivery_note_number, shipment_id, order_id, client_id, warehouse_id) VALUES (1, 'DN-LEGACY', 1, 1, 1, 1)");
    $pdo->exec("INSERT INTO erp_sales_delivery_note_lines (id, delivery_note_id, shipment_line_id, product_id, product_name, sku, quantity) VALUES (1, 1, 1, 1, 'Producto legacy ERP', 'LEGACY-ERP', 1.125)");

    $legacyMigrationManager = new App\Modulos\GestorModulos($pdo, dirname(__DIR__));
    $runLegacyMigrations = new ReflectionMethod($legacyMigrationManager, 'ejecutarMigracionesModulo');
    $runLegacyMigrations->setAccessible(true);
    foreach ($installOrder as $moduleSlug) {
        $stage = 'legacy_migrate_' . $moduleSlug;
        $runLegacyMigrations->invoke($legacyMigrationManager, $moduleSlug, [
            'path' => __DIR__ . '/../modules/' . $moduleSlug,
        ]);
    }

    $stage = 'verify_legacy_convergence';
    $assert($mysqlSchemaSnapshot($pdo, $contractTables) === $freshSchema, 'MySQL fresh-install y legacy-update convergen en columnas, FKs, uniques e índices');
    $assert((string) $pdo->query('SELECT order_number FROM erp_sales_orders WHERE id = 1')->fetchColumn() === 'SO-LEGACY', 'La migración MySQL conserva el pedido legacy');
    $assert((string) $pdo->query('SELECT shipment_number FROM erp_shipments WHERE id = 1')->fetchColumn() === 'SH-LEGACY', 'La migración MySQL conserva la expedición legacy');
    $assert((string) $pdo->query('SELECT delivery_note_number FROM erp_sales_delivery_notes WHERE id = 1')->fetchColumn() === 'DN-LEGACY', 'La migración MySQL conserva el albarán legacy');
    $assert((int) $pdo->query('SELECT is_stock_managed FROM erp_products WHERE id = 2')->fetchColumn() === 1, 'La migración MySQL no reclasifica silenciosamente servicios legacy');
    $assert((int) $pdo->query('SELECT is_stock_managed FROM erp_sales_order_lines WHERE id = 1')->fetchColumn() === 1, 'La migración MySQL materializa el snapshot de venta legacy');
    $assert((int) $pdo->query('SELECT is_stock_managed FROM erp_purchase_order_lines WHERE id = 1')->fetchColumn() === 1, 'La migración MySQL materializa el snapshot de compra legacy');
    $snapshotTables = [
        'erp_sales_order_lines',
        'erp_sales_return_lines',
        'erp_purchase_order_lines',
        'erp_purchase_receipt_lines',
        'erp_shipment_lines',
        'erp_sales_delivery_note_lines',
    ];
    foreach ($snapshotTables as $table) {
        $snapshot = $pdo->query('SELECT unit_code, unit_name, unit_symbol, quantity_precision FROM ' . $table . ' WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        $assert(
            $snapshot === ['unit_code' => 'unit', 'unit_name' => 'Unidad', 'unit_symbol' => 'ud', 'quantity_precision' => 2],
            $table . ': MySQL materializa el snapshot de unidad legacy'
        );
    }

    echo 'erp_mysql_lifecycle_integration_test: ' . ($failures === 0 ? 'OK' : 'FAIL') . ' (' . $assertions . " assertions).\n";
    $exitCode = $failures === 0 ? 0 : 1;
} catch (Throwable $exception) {
    // No se imprime el mensaje: puede contener detalles del DSN o usuario.
    $sqlState = $exception instanceof PDOException && is_array($exception->errorInfo ?? null)
        ? preg_replace('/[^A-Z0-9]/i', '', (string) ($exception->errorInfo[0] ?? ''))
        : '';
    if ($sqlState === '' && $exception instanceof PDOException) {
        $sqlState = preg_replace('/[^A-Z0-9]/i', '', (string) $exception->getCode());
    }
    $safeDetail = '';
    if ($exception instanceof PDOException && preg_match("/Unknown column '([a-zA-Z0-9_.]+)'/", $exception->getMessage(), $columnMatch) === 1) {
        $safeDetail = ', column ' . $columnMatch[1];
    }
    fwrite(
        STDERR,
        '[FAIL] Certificación MySQL ERP interrumpida en ' . $stage
        . ' (' . get_class($exception) . ($sqlState !== '' ? ', SQLSTATE ' . $sqlState : '') . $safeDetail . ").\n"
    );
} finally {
    if ($legacyDatabaseCreated && $pdo instanceof PDO) {
        try {
            $pdo->exec('DROP DATABASE IF EXISTS ' . $quoteIdentifier($legacyDatabaseName));
        } catch (Throwable) {
            fwrite(STDERR, "[FAIL] No se pudo eliminar la base temporal legacy ERP-200B.\n");
            $exitCode = 1;
        }
    }
    if ($databaseCreated && $pdo instanceof PDO) {
        try {
            $pdo->exec('DROP DATABASE IF EXISTS ' . $quoteIdentifier($databaseName));
        } catch (Throwable) {
            fwrite(STDERR, "[FAIL] No se pudo eliminar la base temporal ERP-100C.\n");
            $exitCode = 1;
        }
    }
}

exit($exitCode);
