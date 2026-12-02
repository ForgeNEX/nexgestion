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
$hasColumn = static function (PDO $pdo, string $table, string $column): bool {
    foreach ($pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC) as $info) {
        if ((string) ($info['name'] ?? '') === $column) {
            return true;
        }
    }
    return false;
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NULL)');
$pdo->exec('CREATE TABLE core_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT)');
$pdo->exec("INSERT INTO clients (name) VALUES ('Cliente ERP-300B')");

erp_sales_ensure_schema($pdo);
erp_shipping_ensure_schema($pdo);
erp_pos_ensure_schema($pdo);
erp_purchases_ensure_schema($pdo);
erp_receipts_ensure_schema($pdo);

$masterPolicy = $hasColumn($pdo, 'erp_products', 'is_stock_managed');
$salesSnapshot = $hasColumn($pdo, 'erp_sales_order_lines', 'is_stock_managed');
$purchaseSnapshot = $hasColumn($pdo, 'erp_purchase_order_lines', 'is_stock_managed');
$assert($masterPolicy, 'El maestro publica la política inventariable explícita');
$assert($salesSnapshot, 'La línea de venta fotografía la política inventariable');
$assert($purchaseSnapshot, 'La línea de compra fotografía la política inventariable');

if (!$masterPolicy || !$salesSnapshot || !$purchaseSnapshot) {
    echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
    echo 'Failures: ' . $failures . PHP_EOL;
    exit(1);
}

$pdo->exec("INSERT INTO erp_warehouses (code, name) VALUES ('MAIN', 'Almacén ERP-300B')");
$pdo->exec("
    INSERT INTO erp_products (sku, name, slug, product_type, is_stock_managed, price_cost, price_sale, tax_rate)
    VALUES
        ('ERP-300B-PHY', 'Producto físico', 'erp-300b-fisico', 'simple', 1, 5, 10, 21),
        ('ERP-300B-SVC', 'Servicio profesional', 'erp-300b-servicio', 'service', 0, 0, 25, 21),
        ('ERP-300B-SVC-2', 'Servicio auxiliar', 'erp-300b-servicio-auxiliar', 'service', 0, 0, 15, 21)
");
$warehouseId = 1;
$physicalId = 1;
$serviceId = 2;
$serviceTwoId = 3;
$clientId = 1;
$actorId = 1;

erp_warehouse_apply_entry($pdo, $warehouseId, $physicalId, 10, 'Stock físico inicial', $actorId);
$serviceEntry = $attempt(static fn () => erp_warehouse_apply_entry(
    $pdo,
    $warehouseId,
    $serviceId,
    1,
    'Entrada inválida de servicio',
    $actorId
));
$assert(!$serviceEntry['ok'], 'Almacenes rechaza una entrada directa de producto no inventariable');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_balances WHERE product_id = ' . $serviceId)->fetchColumn() === 0
        && (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceId)->fetchColumn() === 0,
    'El rechazo no deja saldo ni movimiento del servicio'
);

$stockOptions = erp_catalog_fetch_product_options($pdo, true);
$stockOptionIds = array_map('intval', array_column($stockOptions, 'id'));
$assert(
    in_array($physicalId, $stockOptionIds, true) && !in_array($serviceId, $stockOptionIds, true),
    'El selector de Almacenes contiene sólo productos inventariables'
);

$serviceSaleAttempt = $attempt(static fn () => erp_sales_create_order(
    $pdo,
    $clientId,
    [['product_id' => $serviceId, 'quantity' => 2]],
    'confirmed',
    'Pedido sólo de servicio',
    null,
    $actorId
));
$assert($serviceSaleAttempt['ok'], 'Un pedido confirmado sólo de servicio no exige almacén');
$serviceSale = is_array($serviceSaleAttempt['value']) ? $serviceSaleAttempt['value'] : [];
$serviceSaleId = (int) ($serviceSale['order_id'] ?? 0);
$serviceSaleDetail = $serviceSaleId > 0 ? erp_sales_fetch_order_detail($pdo, $serviceSaleId) : null;
$serviceSaleLine = is_array($serviceSaleDetail) ? ($serviceSaleDetail['lines'][0] ?? []) : [];
$serviceSaleLineId = (int) ($serviceSaleLine['id'] ?? 0);
$assert((int) ($serviceSaleLine['is_stock_managed'] ?? 1) === 0, 'La venta conserva la política no inventariable como snapshot');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ' . $serviceSaleId)->fetchColumn() === 0,
    'La venta de servicio no crea reservas'
);
$readyOrderIds = array_map('intval', array_column(erp_shipping_fetch_ready_orders($pdo), 'id'));
$assert(!in_array($serviceSaleId, $readyOrderIds, true), 'Un pedido sólo de servicio no aparece como pendiente de expedición');
$serviceAudit = erp_sales_run_integrity_audit($pdo, $actorId);
$assert(
    (string) $pdo->query('SELECT status FROM erp_sales_orders WHERE id = ' . $serviceSaleId)->fetchColumn() === 'confirmed'
        && (int) ($serviceAudit['orders_progressed'] ?? -1) === 0,
    'La auditoría no inventa una expedición para un pedido sólo de servicio'
);

$pdo->exec('UPDATE erp_products SET is_stock_managed = 1 WHERE id = ' . $serviceId);
$serviceSaleDetail = erp_sales_fetch_order_detail($pdo, $serviceSaleId);
$assert(
    (int) ($serviceSaleDetail['lines'][0]['is_stock_managed'] ?? 1) === 0,
    'Cambiar el maestro no reescribe la política de una línea emitida'
);
$completedServiceSale = $attempt(static fn () => erp_sales_complete_counter_sale($pdo, $serviceSaleId, $actorId));
$assert(
    $completedServiceSale['ok']
        && (string) ($completedServiceSale['value']['status'] ?? '') === 'delivered',
    'Una venta sólo de servicio se completa sin salida física'
);
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceId)->fetchColumn() === 0,
    'Completar el servicio no crea movimientos de stock'
);

$mixedSale = erp_sales_create_order($pdo, $clientId, [
    ['product_id' => $physicalId, 'quantity' => 3],
    ['product_id' => $serviceTwoId, 'quantity' => 1],
], 'confirmed', 'Pedido mixto', $warehouseId, $actorId);
$mixedSaleId = (int) $mixedSale['order_id'];
$mixedDetail = erp_sales_fetch_order_detail($pdo, $mixedSaleId);
$mixedLines = [];
foreach (($mixedDetail['lines'] ?? []) as $line) {
    $mixedLines[(int) ($line['product_id'] ?? 0)] = $line;
}
$physicalLineId = (int) ($mixedLines[$physicalId]['id'] ?? 0);
$serviceLineId = (int) ($mixedLines[$serviceTwoId]['id'] ?? 0);
$assert(
    (float) ($mixedLines[$physicalId]['reserved_quantity'] ?? 0) === 3.0
        && (float) ($mixedLines[$serviceTwoId]['reserved_quantity'] ?? -1) === 0.0,
    'El pedido mixto reserva exclusivamente su línea física'
);

$pdo->exec('UPDATE erp_products SET is_stock_managed = 1 WHERE id = ' . $serviceTwoId);
$serviceShipment = $attempt(static fn () => erp_shipping_create_shipment($pdo, $mixedSaleId, $warehouseId, [[
    'order_line_id' => $serviceLineId,
    'quantity' => 1,
]], '', '', 'dispatched', 'Intento inválido', $actorId));
$assert(!$serviceShipment['ok'], 'Envíos rechaza una línea no inventariable');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM erp_shipments WHERE order_id = ' . $mixedSaleId)->fetchColumn() === 0,
    'El rechazo de expedición no deja cabecera parcial'
);

$pdo->exec('UPDATE erp_products SET is_stock_managed = 0 WHERE id = ' . $physicalId);
$physicalShipment = erp_shipping_create_shipment($pdo, $mixedSaleId, $warehouseId, [[
    'order_line_id' => $physicalLineId,
    'quantity' => 3,
]], '', '', 'dispatched', 'Expedición física', $actorId);
$assert((int) ($physicalShipment['shipment_id'] ?? 0) > 0, 'El pedido mixto expide su línea física');
$assert(
    (string) $pdo->query('SELECT status FROM erp_sales_orders WHERE id = ' . $mixedSaleId)->fetchColumn() === 'shipped',
    'La línea de servicio no bloquea la finalización logística del pedido mixto'
);
$physicalReturn = erp_sales_create_return($pdo, $physicalLineId, $warehouseId, 1, 'received', 'general', 'Retorno físico por snapshot', $actorId);
$assert(
    (int) ($physicalReturn['return_id'] ?? 0) > 0
        && erp_warehouse_get_balance($pdo, $warehouseId, $physicalId) === 8.0,
    'La devolución física obedece el snapshot aunque el maestro cambie a no inventariable'
);
$pdo->exec('UPDATE erp_products SET is_stock_managed = 1 WHERE id = ' . $physicalId);
$pdo->exec('UPDATE erp_products SET is_stock_managed = 0 WHERE id = ' . $serviceTwoId);

$supplierId = erp_purchases_create_supplier($pdo, ['name' => 'Proveedor ERP-300B']);
$servicePurchase = erp_purchases_create_order($pdo, $supplierId, $warehouseId, [[
    'product_id' => $serviceTwoId,
    'quantity_ordered' => 2,
    'unit_cost' => 8,
    'expected_at' => null,
    'notes' => null,
]], 'sent', null, 'Compra de servicio', $actorId);
$purchaseDetail = erp_purchases_fetch_order_by_id($pdo, (int) $servicePurchase['order_id']);
$purchaseLine = $purchaseDetail['lines'][0] ?? [];
$assert((int) ($purchaseLine['is_stock_managed'] ?? 1) === 0, 'La compra conserva la política no inventariable como snapshot');
$movementCountBeforeReceipt = (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceTwoId)->fetchColumn();
$receipt = erp_receipts_create_from_purchase_order(
    $pdo,
    (int) $servicePurchase['order_id'],
    [(int) ($purchaseLine['id'] ?? 0) => 2],
    null,
    'Recepción administrativa de servicio',
    $actorId
);
$assert((int) ($receipt['receipt_id'] ?? 0) > 0, 'La recepción administrativa documenta el servicio comprado');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceTwoId)->fetchColumn() === $movementCountBeforeReceipt
        && erp_warehouse_get_balance($pdo, $warehouseId, $serviceTwoId) === 0.0,
    'Recibir un servicio no crea entrada ni saldo físico'
);

$physicalPurchase = erp_purchases_create_order($pdo, $supplierId, $warehouseId, [[
    'product_id' => $physicalId,
    'quantity_ordered' => 1,
    'unit_cost' => 5,
    'expected_at' => null,
    'notes' => null,
]], 'sent', null, 'Compra física por snapshot', $actorId);
$physicalPurchaseDetail = erp_purchases_fetch_order_by_id($pdo, (int) $physicalPurchase['order_id']);
$physicalPurchaseLine = $physicalPurchaseDetail['lines'][0] ?? [];
$pdo->exec('UPDATE erp_products SET is_stock_managed = 0 WHERE id = ' . $physicalId);
$physicalReceipt = erp_receipts_create_from_purchase_order(
    $pdo,
    (int) $physicalPurchase['order_id'],
    [(int) ($physicalPurchaseLine['id'] ?? 0) => 1],
    null,
    'Recepción física por snapshot',
    $actorId
);
$assert(
    (int) ($physicalReceipt['receipt_id'] ?? 0) > 0
        && erp_warehouse_get_balance($pdo, $warehouseId, $physicalId) === 9.0,
    'La recepción física obedece el snapshot aunque el maestro cambie a no inventariable'
);
$pdo->exec('UPDATE erp_products SET is_stock_managed = 1 WHERE id = ' . $physicalId);

$movementCountBeforeReturn = (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceId)->fetchColumn();
$serviceReturn = erp_sales_create_return(
    $pdo,
    $serviceSaleLineId,
    0,
    1,
    'received',
    'general',
    'Devolución comercial de servicio',
    $actorId
);
$assert((int) ($serviceReturn['return_id'] ?? 0) > 0, 'La devolución comercial de un servicio no exige almacén');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM erp_stock_movements WHERE product_id = ' . $serviceId)->fetchColumn() === $movementCountBeforeReturn,
    'La devolución recibida de servicio no crea reingreso de stock'
);

erp_pos_open_cash_session($pdo, $warehouseId, $actorId, 20, 'Caja ERP-300B');
$servicePos = erp_pos_create_sale(
    $pdo,
    $clientId,
    [['product_id' => $serviceTwoId, 'quantity' => 1]],
    $warehouseId,
    'TPV',
    'Servicio TPV',
    $actorId,
    'cash'
);
$servicePosDetail = erp_sales_fetch_order_detail($pdo, (int) $servicePos['order_id']);
$assert((string) ($servicePosDetail['status'] ?? '') === 'delivered', 'TPV cobra y entrega una venta de servicio');
$assert(
    (int) $pdo->query('SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ' . (int) $servicePos['order_id'])->fetchColumn() === 0,
    'TPV no reserva stock para el servicio'
);
$integrity = erp_sales_fetch_integrity_snapshot($pdo);
$serviceIntegrityIssues = array_filter($integrity['issues'] ?? [], static fn (array $issue): bool => str_contains((string) ($issue['href'] ?? ''), 'order_id=' . $serviceSaleId));
$assert($serviceIntegrityIssues === [], 'La auditoría de integridad no interpreta el servicio entregado como expedición pendiente');
$pdo->exec("INSERT INTO erp_warehouse_locations (warehouse_id, code, name) VALUES ($warehouseId, 'RESIDUAL', 'Residuo legacy')");
$residualLocationId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO erp_location_stock_balances (warehouse_id, location_id, product_id, quantity) VALUES ($warehouseId, $residualLocationId, $serviceTwoId, 5)");
$locationRows = erp_warehouse_fetch_locations($pdo);
$residualLocation = array_values(array_filter($locationRows, static fn (array $row): bool => (int) ($row['id'] ?? 0) === $residualLocationId))[0] ?? [];
$assert(
    !array_key_exists('assigned_units', $residualLocation)
        && (int) ($residualLocation['assigned_products'] ?? -1) === 0,
    'El resumen de ubicaciones excluye residuos de productos no inventariables'
);

echo PHP_EOL . 'Assertions: ' . $assertions . PHP_EOL;
echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
