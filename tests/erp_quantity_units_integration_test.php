<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] PDO SQLite no está disponible en este host.\n";
    exit(0);
}

require_once __DIR__ . '/../modules/erp_logistica_envios/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_pos/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_recepcion/lib.php';

$assertions = 0;
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$assertions, &$failures): void {
    $assertions++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};
$attempt = static function (callable $callback): array {
    try {
        return ['ok' => true, 'value' => $callback(), 'error' => null];
    } catch (Throwable $error) {
        return ['ok' => false, 'value' => null, 'error' => $error];
    }
};
$hasTable = static function (PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
    $stmt->execute([$table]);
    return $stmt->fetchColumn() !== false;
};
$hasColumns = static function (PDO $pdo, string $table, array $expected): bool {
    $actual = array_map(
        static fn (array $row): string => (string) ($row['name'] ?? ''),
        $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC)
    );
    return array_diff($expected, $actual) === [];
};
$closeEnough = static fn (float $left, float $right): bool => abs($left - $right) < 0.000001;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL)');
$pdo->exec('CREATE TABLE core_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT)');
$pdo->exec("INSERT INTO clients (name) VALUES ('Cliente ERP-300C')");

erp_sales_ensure_schema($pdo);
erp_shipping_ensure_schema($pdo);
erp_pos_ensure_schema($pdo);
erp_purchases_ensure_schema($pdo);
erp_receipts_ensure_schema($pdo);

$unitFields = ['unit_code', 'unit_name', 'unit_symbol', 'quantity_precision'];
$schemaReady = $hasTable($pdo, 'erp_units_of_measure')
    && $hasColumns($pdo, 'erp_products', ['base_unit_id'])
    && $hasColumns($pdo, 'erp_sales_order_lines', $unitFields)
    && $hasColumns($pdo, 'erp_sales_return_lines', $unitFields)
    && $hasColumns($pdo, 'erp_purchase_order_lines', $unitFields)
    && $hasColumns($pdo, 'erp_purchase_receipt_lines', $unitFields)
    && $hasColumns($pdo, 'erp_shipment_lines', $unitFields)
    && $hasColumns($pdo, 'erp_sales_delivery_note_lines', $unitFields);
$assert($hasTable($pdo, 'erp_units_of_measure'), 'Catálogo publica el registro canónico de unidades base');
$assert($hasColumns($pdo, 'erp_products', ['base_unit_id']), 'Producto referencia su unidad base');
$assert($schemaReady, 'Las seis líneas documentales publican snapshots de unidad y precisión');
$assert(function_exists('erp_catalog_normalize_quantity'), 'Catálogo publica un normalizador único de cantidades');
$assert(function_exists('erp_catalog_format_quantity'), 'Catálogo publica un formateador único de cantidades documentales');

if (!$schemaReady || !function_exists('erp_catalog_normalize_quantity')) {
    echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
    echo 'Failures: ' . $failures . PHP_EOL;
    exit(1);
}

$units = $pdo->query('SELECT id, code, name, symbol, quantity_precision FROM erp_units_of_measure ORDER BY id')->fetchAll();
$unitsByCode = [];
foreach ($units as $unit) {
    $unitsByCode[(string) $unit['code']] = $unit;
}
$assert(
    (int) ($unitsByCode['unit']['id'] ?? 0) === 1
        && (int) ($unitsByCode['unit']['quantity_precision'] ?? -1) === 2,
    'La unidad legacy estable conserva dos decimales'
);
$assert(
    (int) ($unitsByCode['piece']['quantity_precision'] ?? -1) === 0
        && (int) ($unitsByCode['kg']['quantity_precision'] ?? -1) === 3,
    'Catálogo diferencia piezas enteras y magnitudes fraccionarias'
);

$validFraction = $attempt(static fn () => erp_catalog_normalize_quantity('1.125', 3));
$invalidFraction = $attempt(static fn () => erp_catalog_normalize_quantity('1.1251', 3));
$invalidPiece = $attempt(static fn () => erp_catalog_normalize_quantity('1.5', 0));
$assert($validFraction['ok'] && $closeEnough((float) $validFraction['value'], 1.125), 'La precisión 3 conserva una cantidad válida sin redondearla');
$assert(!$invalidFraction['ok'] && !$invalidPiece['ok'], 'El dominio rechaza decimales que exceden la precisión declarada');
$safeMaximum = $attempt(static fn () => erp_catalog_normalize_quantity('99999999.9999', 4));
$unsafeMagnitude = $attempt(static fn () => erp_catalog_normalize_quantity('1234567890123.4567', 4));
$assert(
    $safeMaximum['ok']
        && number_format((float) $safeMaximum['value'], 4, '.', '') === '99999999.9999'
        && !$unsafeMagnitude['ok'],
    'El dominio limita cantidades al rango exacto seguro antes de convertir a float'
);
$validFloatRoundTrip = $attempt(static function (): float {
    $first = erp_catalog_normalize_quantity(17628829.0254, 4);
    return erp_catalog_normalize_quantity($first, 4);
});
$invalidLexicalScale = $attempt(static fn () => erp_catalog_normalize_quantity('99999999.00001', 4));
$assert(
    $validFloatRoundTrip['ok']
        && number_format((float) $validFloatRoundTrip['value'], 4, '.', '') === '17628829.0254'
        && !$invalidLexicalScale['ok'],
    'El roundtrip float admite solo error IEEE-754 y el texto conserva validación exacta de escala'
);
$assert(
    erp_catalog_format_quantity('1.125', 3, 'kg') === '1,125 kg'
        && erp_catalog_format_quantity('2', 0, 'pz') === '2 pz',
    'El formateador respeta precisión y símbolo de unidad'
);

$pdo->exec("INSERT INTO erp_warehouses (code, name) VALUES ('MAIN', 'Almacén ERP-300C')");
$insertProduct = $pdo->prepare(
    'INSERT INTO erp_products (sku, name, slug, product_type, is_stock_managed, base_unit_id, price_cost, price_sale, tax_rate) '
    . 'VALUES (?, ?, ?, ?, 1, ?, ?, ?, 21)'
);
$insertProduct->execute(['ERP-300C-KG', 'Producto a peso', 'producto-a-peso', 'simple', (int) $unitsByCode['kg']['id'], 4, 10]);
$weightedProductId = (int) $pdo->lastInsertId();
$insertProduct->execute(['ERP-300C-PC', 'Producto por piezas', 'producto-por-piezas', 'simple', (int) $unitsByCode['piece']['id'], 2, 5]);
$pieceProductId = (int) $pdo->lastInsertId();
$insertProduct->execute(['ERP-300C-BAD', 'Producto con unidad inválida', 'producto-unidad-invalida', 'simple', 999, 1, 1]);
$invalidUnitProductId = (int) $pdo->lastInsertId();

$invalidUnitSale = $attempt(static fn () => erp_sales_create_order(
    $pdo,
    1,
    [['product_id' => $invalidUnitProductId, 'quantity' => 1]],
    'draft',
    'Unidad lógica inválida',
    null,
    1
));
$invalidUnitStock = $attempt(static fn () => erp_warehouse_apply_entry($pdo, 1, $invalidUnitProductId, 1, 'Unidad lógica inválida', 1));
$assert(
    !$invalidUnitSale['ok'] && !$invalidUnitStock['ok'],
    'La relación lógica rechaza productos sin una unidad base válida'
);

erp_warehouse_apply_entry($pdo, 1, $weightedProductId, 5.678, 'Entrada fraccionaria', 1);
$pieceEntry = $attempt(static fn () => erp_warehouse_apply_entry($pdo, 1, $pieceProductId, 1.5, 'Entrada inválida', 1));
$assert($closeEnough(erp_warehouse_get_balance($pdo, 1, $weightedProductId), 5.678), 'Almacenes conserva cuatro posiciones de almacenamiento y respeta precisión 3');
$assert(!$pieceEntry['ok'] && $closeEnough(erp_warehouse_get_balance($pdo, 1, $pieceProductId), 0.0), 'Almacenes rechaza fracciones para una unidad de precisión 0 sin mutar stock');

$sale = erp_sales_create_order(
    $pdo,
    1,
    [['product_id' => $weightedProductId, 'quantity' => 1.125]],
    'confirmed',
    'Venta fraccionaria ERP-300C',
    1,
    1
);
$saleDetail = erp_sales_fetch_order_detail($pdo, (int) $sale['order_id']);
$saleLine = $saleDetail['lines'][0] ?? [];
$assert(
    (string) ($saleLine['unit_code'] ?? '') === 'kg'
        && (string) ($saleLine['unit_symbol'] ?? '') === 'kg'
        && (int) ($saleLine['quantity_precision'] ?? -1) === 3
        && $closeEnough((float) ($saleLine['reserved_quantity'] ?? 0), 1.125),
    'Venta fotografía la unidad y reserva la cantidad fraccionaria exacta'
);
$pieceSale = $attempt(static fn () => erp_sales_create_order(
    $pdo,
    1,
    [['product_id' => $pieceProductId, 'quantity' => 1.5]],
    'draft',
    'Venta inválida por piezas',
    null,
    1
));
$assert(!$pieceSale['ok'], 'Ventas rechaza una cantidad incompatible con la unidad base');
$pdo->exec("INSERT INTO erp_pos_cash_sessions (session_code, warehouse_id, opened_by_user_id, status, opening_cash) VALUES ('CASH-ERP-300C', 1, 1, 'open', 0)");
$piecePosSale = $attempt(static fn () => erp_pos_create_sale(
    $pdo,
    1,
    [['product_id' => $pieceProductId, 'quantity' => 1.5]],
    1,
    'TPV',
    'Venta inválida por piezas',
    1,
    'cash'
));
$assert(!$piecePosSale['ok'], 'POS hereda la validación de precisión de Ventas');

$originalUnitName = (string) ($saleLine['unit_name'] ?? '');
$pdo->exec("UPDATE erp_units_of_measure SET name = 'Kilogramo renombrado', symbol = 'KGX' WHERE code = 'kg'");
$invalidShipment = $attempt(static fn () => erp_shipping_create_shipment($pdo, (int) $sale['order_id'], 1, [[
    'order_line_id' => (int) $saleLine['id'],
    'quantity' => 0.0001,
]], 'Carrier ERP-300C', 'INVALID', 'dispatched', '', 1));
$assert(
    !$invalidShipment['ok']
        && (int) $pdo->query('SELECT COUNT(*) FROM erp_shipments WHERE order_id = ' . (int) $sale['order_id'])->fetchColumn() === 0,
    'Envíos rechaza una escala superior al snapshot sin dejar expedición parcial'
);
$shipment = erp_shipping_create_shipment($pdo, (int) $sale['order_id'], 1, [[
    'order_line_id' => (int) $saleLine['id'],
    'quantity' => 1.125,
]], 'Carrier ERP-300C', 'ERP300C', 'dispatched', '', 1);
$shipmentDetail = erp_shipping_fetch_shipment_detail($pdo, (int) $shipment['shipment_id']);
$shipmentLine = $shipmentDetail['lines'][0] ?? [];
$delivery = erp_shipping_create_delivery_note($pdo, (int) $shipment['shipment_id'], 1);
$deliveryDetail = erp_shipping_fetch_delivery_note_detail($pdo, (int) $delivery['id']);
$deliveryLine = $deliveryDetail['lines'][0] ?? [];
$invalidReturn = $attempt(static fn () => erp_sales_create_return($pdo, (int) $saleLine['id'], 1, 0.0001, 'received', 'general', 'Retorno inválido', 1));
$assert(!$invalidReturn['ok'], 'Devoluciones rechaza una escala superior al snapshot de venta');
$return = erp_sales_create_return($pdo, (int) $saleLine['id'], 1, 0.125, 'received', 'general', 'Retorno fraccionario', 1);
$returnDetail = erp_sales_fetch_return_detail($pdo, (int) $return['return_id']);
$returnLine = $returnDetail['lines'][0] ?? [];
$assert(
    (string) ($shipmentLine['unit_name'] ?? '') === $originalUnitName
        && (string) ($deliveryLine['unit_name'] ?? '') === $originalUnitName
        && (string) ($returnLine['unit_name'] ?? '') === $originalUnitName,
    'Expedición, albarán y devolución copian el snapshot de venta, no el maestro renombrado'
);

$supplierId = erp_purchases_create_supplier($pdo, ['name' => 'Proveedor ERP-300C']);
$piecePurchase = $attempt(static fn () => erp_purchases_create_order($pdo, $supplierId, 1, [[
    'product_id' => $pieceProductId,
    'quantity_ordered' => 1.5,
    'unit_cost' => 2,
    'expected_at' => null,
    'notes' => null,
]], 'draft', null, 'Compra inválida por piezas', 1));
$assert(!$piecePurchase['ok'], 'Compras rechaza una cantidad incompatible con la unidad base');
$purchase = erp_purchases_create_order($pdo, $supplierId, 1, [[
    'product_id' => $weightedProductId,
    'quantity_ordered' => 2.345,
    'unit_cost' => 4,
    'expected_at' => null,
    'notes' => null,
]], 'sent', null, 'Compra fraccionaria', 1);
$purchaseDetail = erp_purchases_fetch_order_by_id($pdo, (int) $purchase['order_id']);
$purchaseLine = $purchaseDetail['lines'][0] ?? [];
$invalidReceipt = $attempt(static fn () => erp_receipts_create_from_purchase_order(
    $pdo,
    (int) $purchase['order_id'],
    [(int) $purchaseLine['id'] => 0.0001],
    null,
    'Recepción inválida',
    1
));
$assert(
    !$invalidReceipt['ok']
        && (int) $pdo->query('SELECT COUNT(*) FROM erp_purchase_receipts WHERE purchase_order_id = ' . (int) $purchase['order_id'])->fetchColumn() === 0,
    'Recepción rechaza una escala superior al snapshot sin dejar cabecera parcial'
);
$receipt = erp_receipts_create_from_purchase_order(
    $pdo,
    (int) $purchase['order_id'],
    [(int) $purchaseLine['id'] => 2.345],
    null,
    'Recepción fraccionaria',
    1
);
$receiptDetail = erp_receipts_fetch_receipt_by_id($pdo, (int) $receipt['receipt_id']);
$receiptLine = $receiptDetail['lines'][0] ?? [];
$assert(
    (string) ($purchaseLine['unit_code'] ?? '') === 'kg'
        && (int) ($purchaseLine['quantity_precision'] ?? -1) === 3
        && (string) ($receiptLine['unit_name'] ?? '') === (string) ($purchaseLine['unit_name'] ?? '')
        && $closeEnough((float) ($receiptLine['quantity_received'] ?? 0), 2.345),
    'Compra y recepción conservan cantidad, unidad y precisión documentales'
);
$assert(
    $closeEnough(erp_warehouse_get_balance($pdo, 1, $weightedProductId), 7.023),
    'El ciclo entrada, expedición, devolución y recepción conserva el saldo fraccionario exacto'
);

$dashboard = erp_sales_fetch_erp_dashboard_data($pdo);
$summary = is_array($dashboard['summary'] ?? null) ? $dashboard['summary'] : [];
$warehousePressure = is_array($dashboard['warehouse_pressure'] ?? null) ? $dashboard['warehouse_pressure'] : [];
$assert(
    !array_key_exists('stock_units', $summary)
        && !array_key_exists('reserved_units', $summary)
        && array_reduce(
            $warehousePressure,
            static fn (bool $valid, array $row): bool => $valid
                && (string) ($row['unit_code'] ?? '') !== ''
                && array_key_exists('quantity_precision', $row),
            true
        ),
    'Dashboard no publica sumas heterogéneas y desglosa la presión por unidad'
);

$apiSource = (string) file_get_contents(__DIR__ . '/../api/resources/ErpLogisticsResource.php');
$reportsSource = (string) file_get_contents(__DIR__ . '/../modules/erp_logistica_ventas/views/informes.php');
$assert(
    str_contains($apiSource, "'stock_by_unit'") && !str_contains($apiSource, "'stock_units' =>"),
    'API dashboard publica stock agrupado por unidad'
);
$assert(
    !str_contains($reportsSource, '$rotationEstimate')
        && !str_contains($reportsSource, '$salesUnits30')
        && !str_contains($reportsSource, '$stockUnits'),
    'Informes no calcula rotación dividiendo magnitudes heterogéneas'
);

$precisionViews = [
    'ventas' => __DIR__ . '/../modules/erp_logistica_ventas/views/pedidos.php',
    'compras' => __DIR__ . '/../modules/erp_logistica_compras/views/pedidos.php',
    'envios' => __DIR__ . '/../modules/erp_logistica_envios/views/procesar.php',
    'stock' => __DIR__ . '/../modules/erp_logistica_almacenes/views/stock.php',
    'albaran' => __DIR__ . '/../modules/erp_logistica_envios/actions/download_delivery_note.php',
];
$viewsUseSnapshotFormatter = true;
foreach ($precisionViews as $viewPath) {
    $viewsUseSnapshotFormatter = $viewsUseSnapshotFormatter
        && str_contains((string) file_get_contents($viewPath), 'erp_catalog_format_quantity');
}
$assert($viewsUseSnapshotFormatter, 'Las superficies operativas muestran precisión y símbolo de unidad');

$warehouseActionPaths = glob(__DIR__ . '/../modules/erp_logistica_almacenes/actions/save_*.php') ?: [];
$warehouseActionsPreserveQuantityText = true;
foreach ($warehouseActionPaths as $actionPath) {
    $source = (string) file_get_contents($actionPath);
    if (preg_match('/\(float\)\s*\(\$_POST\[(?:\'quantity\'|\'quantity_delta\'|\'counted_quantity\')\]/', $source) === 1) {
        $warehouseActionsPreserveQuantityText = false;
        break;
    }
}
$assert($warehouseActionsPreserveQuantityText, 'Actions de Almacenes preservan la escala léxica hasta el normalizador de dominio');

echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
