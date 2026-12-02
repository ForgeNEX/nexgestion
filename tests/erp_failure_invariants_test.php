<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] PDO SQLite no está disponible en este host.\n";
    exit(0);
}

require_once __DIR__ . '/../modules/erp_logistica_ventas/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_pos/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_compras/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_recepcion/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_envios/lib.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};
$throws = static function (callable $operation): bool {
    try {
        $operation();
    } catch (Throwable) {
        return true;
    }
    return false;
};
$count = static function (PDO $pdo, string $table): int {
    return (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec("INSERT INTO clients (name) VALUES ('Cliente ERP')");
$pdo->exec("INSERT INTO users (name) VALUES ('Operador ERP')");
$pdo->exec('ALTER TABLE users ADD COLUMN group_id INTEGER');
$pdo->exec('UPDATE users SET group_id = 1 WHERE id = 1');
$pdo->exec('ALTER TABLE clients ADD COLUMN email TEXT NULL');
$pdo->exec('ALTER TABLE prospects ADD COLUMN email TEXT NULL');
$pdo->exec(file_get_contents(__DIR__ . '/../db/migrations/sqlite/20260525_000081_add_core_proposals_budgets.sql'));
$pdo->exec('ALTER TABLE core_budgets ADD COLUMN footer_terms TEXT NULL');
$pdo->exec("ALTER TABLE core_budgets ADD COLUMN discount_type TEXT NOT NULL DEFAULT 'none'");
$pdo->exec('ALTER TABLE core_budgets ADD COLUMN discount_value NUMERIC NOT NULL DEFAULT 0');
$pdo->exec('ALTER TABLE core_budgets ADD COLUMN discount_total NUMERIC NOT NULL DEFAULT 0');
$pdo->exec('ALTER TABLE core_budget_items ADD COLUMN line_discount_pct NUMERIC NOT NULL DEFAULT 0');
$pdo->exec('ALTER TABLE core_budget_items ADD COLUMN line_discount_amount NUMERIC NOT NULL DEFAULT 0');

erp_shipping_ensure_schema($pdo);
erp_pos_ensure_schema($pdo);
erp_receipts_ensure_schema($pdo);

$pdo->exec("INSERT INTO erp_warehouses (code, name) VALUES ('MAIN', 'Almacén principal')");
$pdo->exec("INSERT INTO erp_warehouses (code, name) VALUES ('BACKUP', 'Almacén secundario')");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-01', 'Producto uno', 'producto-uno', 10, 5, 21)");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-02', 'Producto dos', 'producto-dos', 12, 6, 21)");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-03', 'Producto tres', 'producto-tres', 15, 7, 21)");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-04', 'Producto cuatro', 'producto-cuatro', 9, 4, 21)");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-05', 'Producto cinco', 'producto-cinco', 8, 3, 21)");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-06', 'Producto seis', 'producto-seis', 11, 5, 21)");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-07', 'Producto siete', 'producto-siete', 13, 6, 21)");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, price_cost, tax_rate) VALUES ('SKU-08', 'Producto ocho', 'producto-ocho', 14, 6, 21)");
$warehouseId = 1;
$productOneId = 1;
$productTwoId = 2;
$productThreeId = 3;
$productFourId = 4;
$productFiveId = 5;
$productSixId = 6;
$productSevenId = 7;
$productEightId = 8;

erp_warehouse_apply_entry($pdo, $warehouseId, $productOneId, 10, 'Stock inicial', 1);
$stockBeforeInvalidExit = erp_warehouse_get_balance($pdo, $warehouseId, $productOneId);
$movementsBeforeInvalidExit = $count($pdo, 'erp_stock_movements');
$assert($throws(static fn () => erp_warehouse_apply_exit($pdo, $warehouseId, $productOneId, 11, 'Salida inválida', 1)), 'Una salida sin stock falla');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productOneId) === $stockBeforeInvalidExit, 'Una salida fallida no altera el saldo');
$assert($count($pdo, 'erp_stock_movements') === $movementsBeforeInvalidExit, 'Una salida fallida no crea movimientos');
$stockBeforeInvalidTransfer = erp_warehouse_get_balance($pdo, $warehouseId, $productOneId);
$movementsBeforeInvalidTransfer = $count($pdo, 'erp_stock_movements');
$assert($throws(static fn () => erp_warehouse_apply_transfer($pdo, $warehouseId, 2, $productOneId, 11, 'Transferencia inválida', 1)), 'Una transferencia sin stock falla');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productOneId) === $stockBeforeInvalidTransfer, 'Una transferencia fallida conserva el saldo de origen');
$assert(erp_warehouse_get_balance($pdo, 2, $productOneId) === 0.0, 'Una transferencia fallida no incrementa el destino');
$assert($count($pdo, 'erp_stock_movements') === $movementsBeforeInvalidTransfer, 'Una transferencia fallida no crea movimientos');

$confirmed = erp_sales_create_order($pdo, 1, [['product_id' => $productOneId, 'quantity' => 2]], 'draft', '', null, 1);
erp_sales_update_order_management($pdo, (int) $confirmed['order_id'], 'confirmed', '', $warehouseId, 1);
erp_sales_update_order_management($pdo, (int) $confirmed['order_id'], 'confirmed', '', $warehouseId, 1);
$confirmedDetail = erp_sales_fetch_order_detail($pdo, (int) $confirmed['order_id']);
$assert((float) ($confirmedDetail['lines'][0]['reserved_quantity'] ?? 0) === 2.0, 'Reconfirmar no duplica la reserva');
$assert((int) $pdo->query('SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ' . (int) $confirmed['order_id'] . " AND status = 'active'")->fetchColumn() === 1, 'Reconfirmar conserva una sola reserva activa');
$firstBudget = erp_sales_create_core_budget($pdo, (int) $confirmed['order_id'], 1);
$secondBudget = erp_sales_create_core_budget($pdo, (int) $confirmed['order_id'], 1);
$assert(($firstBudget['created'] ?? false) === true && ($secondBudget['created'] ?? true) === false, 'Crear dos veces el presupuesto ERP es idempotente');
$assert($count($pdo, 'core_budgets') === 1 && $count($pdo, 'erp_sales_commercial_links') === 1, 'El doble presupuesto ERP no duplica efectos financieros');

$oversubscribed = erp_sales_create_order($pdo, 1, [
    ['product_id' => $productOneId, 'quantity' => 6],
    ['product_id' => $productOneId, 'quantity' => 6],
], 'draft', '', null, 1);
$availableBeforeOverReservation = erp_sales_get_available_stock($pdo, $warehouseId, $productOneId);
$assert($throws(static fn () => erp_sales_update_order_management($pdo, (int) $oversubscribed['order_id'], 'confirmed', '', $warehouseId, 1)), 'Confirmar líneas repetidas sin stock suficiente falla');
$assert((int) $pdo->query('SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ' . (int) $oversubscribed['order_id'])->fetchColumn() === 0, 'La confirmación fallida no deja reservas parciales');
$assert(erp_sales_get_available_stock($pdo, $warehouseId, $productOneId) === $availableBeforeOverReservation, 'La confirmación fallida no consume disponibilidad');

$shipmentCountBefore = $count($pdo, 'erp_shipments');
$stockBeforeInvalidShipment = erp_warehouse_get_balance($pdo, $warehouseId, $productOneId);
$movementBeforeInvalidShipment = $count($pdo, 'erp_stock_movements');
$confirmedLineId = (int) ($confirmedDetail['lines'][0]['id'] ?? 0);
$assert($throws(static fn () => erp_shipping_create_shipment($pdo, (int) $confirmed['order_id'], $warehouseId, [['order_line_id' => $confirmedLineId, 'quantity' => 3]], '', '', 'dispatched', '', 1)), 'Una expedición superior al pendiente falla');
$assert($count($pdo, 'erp_shipments') === $shipmentCountBefore, 'Una expedición inválida no crea cabecera');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productOneId) === $stockBeforeInvalidShipment, 'Una expedición inválida no consume stock');
$assert($count($pdo, 'erp_stock_movements') === $movementBeforeInvalidShipment, 'Una expedición inválida no crea movimiento');

$ordersBeforeCashlessPos = $count($pdo, 'erp_sales_orders');
$paymentsBeforeCashlessPos = $count($pdo, 'erp_pos_payments');
$stockBeforeCashlessPos = erp_warehouse_get_balance($pdo, $warehouseId, $productOneId);
$assert($throws(static fn () => erp_pos_create_sale($pdo, 1, [['product_id' => $productOneId, 'quantity' => 1]], $warehouseId, 'TPV', '', 1, 'cash')), 'TPV sin caja abierta falla');
$assert($count($pdo, 'erp_sales_orders') === $ordersBeforeCashlessPos, 'TPV sin caja no crea pedido');
$assert($count($pdo, 'erp_pos_payments') === $paymentsBeforeCashlessPos, 'TPV sin caja no crea pago');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productOneId) === $stockBeforeCashlessPos, 'TPV sin caja no crea movimiento de stock');

$cash = erp_pos_open_cash_session($pdo, $warehouseId, 1, 50, 'Prueba rollback TPV');
$ordersBeforePaymentFailure = $count($pdo, 'erp_sales_orders');
$paymentsBeforePaymentFailure = $count($pdo, 'erp_pos_payments');
$stockBeforePaymentFailure = erp_warehouse_get_balance($pdo, $warehouseId, $productOneId);
$movementsBeforePaymentFailure = $count($pdo, 'erp_stock_movements');
$pdo->exec("CREATE TRIGGER erp_test_reject_pos_payment BEFORE INSERT ON erp_pos_payments BEGIN SELECT RAISE(ABORT, 'payment failure'); END");
$assert($throws(static fn () => erp_pos_create_sale($pdo, 1, [['product_id' => $productOneId, 'quantity' => 1]], $warehouseId, 'TPV', '', 1, 'cash')), 'Un fallo al registrar el pago TPV propaga el error');
$pdo->exec('DROP TRIGGER erp_test_reject_pos_payment');
$assert($count($pdo, 'erp_sales_orders') === $ordersBeforePaymentFailure, 'Un pago TPV fallido revierte el pedido');
$assert($count($pdo, 'erp_pos_payments') === $paymentsBeforePaymentFailure, 'Un pago TPV fallido no deja pago');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productOneId) === $stockBeforePaymentFailure, 'Un pago TPV fallido revierte el stock');
$assert($count($pdo, 'erp_stock_movements') === $movementsBeforePaymentFailure, 'Un pago TPV fallido revierte movimientos');

erp_pos_close_cash_session($pdo, (int) $cash['id'], 1, 50, 'Cierre único');
$assert($throws(static fn () => erp_pos_close_cash_session($pdo, (int) $cash['id'], 1, 50, 'Segundo cierre')), 'Cerrar caja por segunda vez falla');
$assert((int) $pdo->query("SELECT COUNT(*) FROM erp_pos_cash_sessions WHERE status = 'closed'")->fetchColumn() === 1, 'El doble cierre no duplica el efecto de caja');

$supplierId = erp_purchases_create_supplier($pdo, ['name' => 'Proveedor ERP']);
$purchase = erp_purchases_create_order($pdo, $supplierId, $warehouseId, [
    ['product_id' => $productOneId, 'quantity_ordered' => 2, 'unit_cost' => 5, 'expected_at' => null, 'notes' => null],
    ['product_id' => $productTwoId, 'quantity_ordered' => 2, 'unit_cost' => 6, 'expected_at' => null, 'notes' => null],
], 'sent', null, null, 1);
$purchaseLines = $pdo->query('SELECT id, product_id, quantity_received FROM erp_purchase_order_lines WHERE purchase_order_id = ' . (int) $purchase['order_id'] . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$receiptCountBeforeFailure = $count($pdo, 'erp_purchase_receipts');
$receiptLineCountBeforeFailure = $count($pdo, 'erp_purchase_receipt_lines');
$stockOneBeforeReceiptFailure = erp_warehouse_get_balance($pdo, $warehouseId, $productOneId);
$stockTwoBeforeReceiptFailure = erp_warehouse_get_balance($pdo, $warehouseId, $productTwoId);
$movementBeforeReceiptFailure = $count($pdo, 'erp_stock_movements');
$assert($throws(static fn () => erp_receipts_create_from_purchase_order($pdo, (int) $purchase['order_id'], [
    (int) $purchaseLines[0]['id'] => 3,
], null, 'Cantidad superior al pendiente', 1)), 'Una recepción superior al pendiente falla');
$assert($count($pdo, 'erp_purchase_receipts') === $receiptCountBeforeFailure, 'Una recepción superior al pendiente no crea cabecera');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productOneId) === $stockOneBeforeReceiptFailure, 'Una recepción superior al pendiente no altera stock');
$pdo->exec("CREATE TRIGGER erp_test_reject_second_receipt BEFORE INSERT ON erp_stock_movements WHEN NEW.product_id = {$productTwoId} BEGIN SELECT RAISE(ABORT, 'receipt failure'); END");
$assert($throws(static fn () => erp_receipts_create_from_purchase_order($pdo, (int) $purchase['order_id'], [
    (int) $purchaseLines[0]['id'] => 2,
    (int) $purchaseLines[1]['id'] => 2,
], null, 'Prueba rollback recepción', 1)), 'Un fallo durante la recepción propaga el error');
$pdo->exec('DROP TRIGGER erp_test_reject_second_receipt');
$assert($count($pdo, 'erp_purchase_receipts') === $receiptCountBeforeFailure, 'Una recepción fallida revierte la cabecera');
$assert($count($pdo, 'erp_purchase_receipt_lines') === $receiptLineCountBeforeFailure, 'Una recepción fallida revierte sus líneas');
$assert((float) $pdo->query('SELECT SUM(quantity_received) FROM erp_purchase_order_lines WHERE purchase_order_id = ' . (int) $purchase['order_id'])->fetchColumn() === 0.0, 'Una recepción fallida revierte pendientes del pedido');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productOneId) === $stockOneBeforeReceiptFailure, 'Una recepción fallida revierte el primer saldo');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productTwoId) === $stockTwoBeforeReceiptFailure, 'Una recepción fallida revierte el segundo saldo');
$assert($count($pdo, 'erp_stock_movements') === $movementBeforeReceiptFailure, 'Una recepción fallida revierte movimientos');

erp_warehouse_apply_entry($pdo, $warehouseId, $productTwoId, 6, 'Stock expedición', 1);
$shipmentLocationId = erp_warehouse_create_location($pdo, $warehouseId, 'EXP-01', 'Ubicación expedición', '', '');
erp_warehouse_putaway_to_location($pdo, $warehouseId, $shipmentLocationId, $productTwoId, 6, 'Ubicación expedición', 1);
$shipmentRollbackOrder = erp_sales_create_order($pdo, 1, [['product_id' => $productTwoId, 'quantity' => 3]], 'confirmed', '', $warehouseId, 1);
$shipmentRollbackOrderId = (int) $shipmentRollbackOrder['order_id'];
$shipmentRollbackDetail = erp_sales_fetch_order_detail($pdo, $shipmentRollbackOrderId);
$shipmentRollbackLineId = (int) ($shipmentRollbackDetail['lines'][0]['id'] ?? 0);
$shipmentHeadersBeforeRollback = $count($pdo, 'erp_shipments');
$shipmentLinesBeforeRollback = $count($pdo, 'erp_shipment_lines');
$shipmentReservationsBeforeRollback = (int) $pdo->query('SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ' . $shipmentRollbackOrderId . " AND status = 'active'")->fetchColumn();
$shipmentStockBeforeRollback = erp_warehouse_get_balance($pdo, $warehouseId, $productTwoId);
$shipmentLocationBeforeRollback = erp_warehouse_get_location_balance($pdo, $shipmentLocationId, $productTwoId);
$shipmentMovementsBeforeRollback = $count($pdo, 'erp_stock_movements');
$shipmentLoyaltyBeforeRollback = $count($pdo, 'erp_customer_loyalty_movements');
$pdo->exec("CREATE TRIGGER erp_test_reject_shipment_status BEFORE UPDATE OF status ON erp_sales_orders WHEN NEW.id = {$shipmentRollbackOrderId} AND NEW.status = 'shipped' BEGIN SELECT RAISE(ABORT, 'shipment status failure'); END");
$assert($throws(static fn () => erp_shipping_create_shipment($pdo, $shipmentRollbackOrderId, $warehouseId, [['order_line_id' => $shipmentRollbackLineId, 'quantity' => 3, 'source_location_id' => $shipmentLocationId]], '', '', 'dispatched', 'Rollback expedición', 1)), 'Un fallo tardío de expedición propaga el error');
$pdo->exec('DROP TRIGGER erp_test_reject_shipment_status');
$shipmentAfterFailure = erp_sales_fetch_order_detail($pdo, $shipmentRollbackOrderId);
$assert($count($pdo, 'erp_shipments') === $shipmentHeadersBeforeRollback && $count($pdo, 'erp_shipment_lines') === $shipmentLinesBeforeRollback, 'Una expedición fallida revierte cabecera y líneas');
$assert((int) $pdo->query('SELECT COUNT(*) FROM erp_sales_order_reservations WHERE order_id = ' . $shipmentRollbackOrderId . " AND status = 'active'")->fetchColumn() === $shipmentReservationsBeforeRollback, 'Una expedición fallida conserva reservas');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productTwoId) === $shipmentStockBeforeRollback && erp_warehouse_get_location_balance($pdo, $shipmentLocationId, $productTwoId) === $shipmentLocationBeforeRollback, 'Una expedición fallida revierte saldo de almacén y ubicación');
$assert($count($pdo, 'erp_stock_movements') === $shipmentMovementsBeforeRollback, 'Una expedición fallida revierte movimientos');
$assert((float) ($shipmentAfterFailure['lines'][0]['shipped_quantity'] ?? -1) === 0.0 && (string) ($shipmentAfterFailure['status'] ?? '') === 'confirmed', 'Una expedición fallida revierte cantidades derivadas y estado del pedido');
$assert($count($pdo, 'erp_customer_loyalty_movements') === $shipmentLoyaltyBeforeRollback, 'Una expedición fallida no altera fidelización');
$shipmentRetry = null;
try {
    $shipmentRetry = erp_shipping_create_shipment($pdo, $shipmentRollbackOrderId, $warehouseId, [['order_line_id' => $shipmentRollbackLineId, 'quantity' => 3, 'source_location_id' => $shipmentLocationId]], '', '', 'dispatched', 'Reintento expedición', 1);
} catch (Throwable) {
}
$assert((int) ($shipmentRetry['shipment_id'] ?? 0) > 0 && $count($pdo, 'erp_shipments') === $shipmentHeadersBeforeRollback + 1, 'El reintento tras rollback materializa una sola expedición');
$shipmentEffectsAfterRetry = [$count($pdo, 'erp_shipments'), $count($pdo, 'erp_shipment_lines'), $count($pdo, 'erp_stock_movements')];
$assert($throws(static fn () => erp_shipping_create_shipment($pdo, $shipmentRollbackOrderId, $warehouseId, [['order_line_id' => $shipmentRollbackLineId, 'quantity' => 3, 'source_location_id' => $shipmentLocationId]], '', '', 'dispatched', 'Repetición expedición', 1)), 'Repetir una expedición materializada falla');
$assert([$count($pdo, 'erp_shipments'), $count($pdo, 'erp_shipment_lines'), $count($pdo, 'erp_stock_movements')] === $shipmentEffectsAfterRetry, 'Repetir una expedición materializada no duplica efectos');

erp_warehouse_apply_entry($pdo, $warehouseId, $productThreeId, 4, 'Stock devolución', 1);
$returnOrder = erp_sales_create_order($pdo, 1, [['product_id' => $productThreeId, 'quantity' => 2]], 'draft', '', null, 1);
$returnOrderDetail = erp_sales_fetch_order_detail($pdo, (int) $returnOrder['order_id']);
$returnOrderLineId = (int) ($returnOrderDetail['lines'][0]['id'] ?? 0);
$returnCreated = erp_sales_create_return($pdo, $returnOrderLineId, $warehouseId, 2, 'requested', 'general', 'Rollback devolución', 1);
$returnId = (int) $returnCreated['return_id'];
$returnBeforeFailure = erp_sales_fetch_return_detail($pdo, $returnId);
$returnOrderBeforeFailure = erp_sales_fetch_order_detail($pdo, (int) $returnOrder['order_id']);
$returnHeadersBeforeFailure = $count($pdo, 'erp_sales_returns');
$returnLinesBeforeFailure = $count($pdo, 'erp_sales_return_lines');
$returnStockBeforeFailure = erp_warehouse_get_balance($pdo, $warehouseId, $productThreeId);
$returnLocationBeforeFailure = erp_warehouse_get_location_balance($pdo, $shipmentLocationId, $productThreeId);
$returnMovementsBeforeFailure = $count($pdo, 'erp_stock_movements');
$returnLoyaltyBeforeFailure = $count($pdo, 'erp_customer_loyalty_movements');
$returnDerivedBeforeFailure = (float) ($returnOrderBeforeFailure['lines'][0]['returned_quantity'] ?? 0);
$pdo->exec("CREATE TRIGGER erp_test_reject_return_sync BEFORE UPDATE ON erp_sales_order_lines WHEN NEW.id = {$returnOrderLineId} BEGIN SELECT RAISE(ABORT, 'return sync failure'); END");
$assert($throws(static fn () => erp_sales_update_return_management($pdo, $returnId, 'received', 'general', 'Recibida', $warehouseId, 1)), 'Un fallo tardío de devolución propaga el error');
$pdo->exec('DROP TRIGGER erp_test_reject_return_sync');
$returnAfterFailure = erp_sales_fetch_return_detail($pdo, $returnId);
$returnOrderAfterFailure = erp_sales_fetch_order_detail($pdo, (int) $returnOrder['order_id']);
$assert($count($pdo, 'erp_sales_returns') === $returnHeadersBeforeFailure && $count($pdo, 'erp_sales_return_lines') === $returnLinesBeforeFailure, 'Una devolución fallida conserva una única cabecera y línea');
$assert((string) ($returnAfterFailure['status'] ?? '') === (string) ($returnBeforeFailure['status'] ?? '') && (float) ($returnOrderAfterFailure['lines'][0]['returned_quantity'] ?? -1) === $returnDerivedBeforeFailure, 'Una devolución fallida revierte estado y cantidad derivada');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productThreeId) === $returnStockBeforeFailure && erp_warehouse_get_location_balance($pdo, $shipmentLocationId, $productThreeId) === $returnLocationBeforeFailure, 'Una devolución fallida revierte saldo de almacén y ubicación');
$assert($count($pdo, 'erp_stock_movements') === $returnMovementsBeforeFailure && $count($pdo, 'erp_customer_loyalty_movements') === $returnLoyaltyBeforeFailure, 'Una devolución fallida revierte movimientos y fidelización');
$returnRetry = erp_sales_update_return_management($pdo, $returnId, 'received', 'general', 'Recibida', $warehouseId, 1);
$assert((string) ($returnRetry['status'] ?? '') === 'received' && erp_warehouse_get_balance($pdo, $warehouseId, $productThreeId) === $returnStockBeforeFailure + 2.0, 'El reintento tras rollback recibe una sola devolución');
$returnEffectsAfterRetry = [$count($pdo, 'erp_stock_movements'), $count($pdo, 'erp_customer_loyalty_movements'), erp_warehouse_get_balance($pdo, $warehouseId, $productThreeId)];
erp_sales_update_return_management($pdo, $returnId, 'received', 'general', 'Reintento idempotente', $warehouseId, 1);
$assert([$count($pdo, 'erp_stock_movements'), $count($pdo, 'erp_customer_loyalty_movements'), erp_warehouse_get_balance($pdo, $warehouseId, $productThreeId)] === $returnEffectsAfterRetry, 'Repetir una devolución recibida no duplica efectos');

erp_warehouse_apply_entry($pdo, $warehouseId, $productFourId, 3, 'Stock requests duplicados', 1);
$duplicateRequestOrder = erp_sales_create_order($pdo, 1, [['product_id' => $productFourId, 'quantity' => 3]], 'confirmed', '', $warehouseId, 1);
$duplicateRequestDetail = erp_sales_fetch_order_detail($pdo, (int) $duplicateRequestOrder['order_id']);
$duplicateRequestLineId = (int) ($duplicateRequestDetail['lines'][0]['id'] ?? 0);
$duplicateShipmentCounts = [$count($pdo, 'erp_shipments'), $count($pdo, 'erp_shipment_lines'), $count($pdo, 'erp_stock_movements')];
$duplicateStockBefore = erp_warehouse_get_balance($pdo, $warehouseId, $productFourId);
$assert($throws(static fn () => erp_shipping_create_shipment($pdo, (int) $duplicateRequestOrder['order_id'], $warehouseId, [
    ['order_line_id' => $duplicateRequestLineId, 'quantity' => 2],
    ['order_line_id' => $duplicateRequestLineId, 'quantity' => 2],
], '', '', 'dispatched', 'Líneas duplicadas', 1)), 'Una expedición con requests duplicados falla sin sobreexpedir');
$duplicateRequestAfter = erp_sales_fetch_order_detail($pdo, (int) $duplicateRequestOrder['order_id']);
$assert([$count($pdo, 'erp_shipments'), $count($pdo, 'erp_shipment_lines'), $count($pdo, 'erp_stock_movements')] === $duplicateShipmentCounts && erp_warehouse_get_balance($pdo, $warehouseId, $productFourId) === $duplicateStockBefore, 'Requests duplicados no dejan efectos parciales');
$assert((float) ($duplicateRequestAfter['lines'][0]['shipped_quantity'] ?? -1) <= (float) ($duplicateRequestAfter['lines'][0]['quantity'] ?? 0), 'Requests duplicados no superan la cantidad pedida');
$splitShipment = erp_shipping_create_shipment($pdo, (int) $duplicateRequestOrder['order_id'], $warehouseId, [
    ['order_line_id' => $duplicateRequestLineId, 'quantity' => 1],
    ['order_line_id' => $duplicateRequestLineId, 'quantity' => 2],
], '', '', 'dispatched', 'División válida', 1);
$splitShipmentDetail = erp_sales_fetch_order_detail($pdo, (int) $duplicateRequestOrder['order_id']);
$assert((int) ($splitShipment['shipment_id'] ?? 0) > 0 && (float) ($splitShipmentDetail['lines'][0]['shipped_quantity'] ?? 0) === 3.0, 'Una línea puede dividirse en varios requests si el total es válido');

erp_warehouse_apply_entry($pdo, $warehouseId, $productSixId, 5, 'Stock compartido', 1);
$blockingOrder = erp_sales_create_order($pdo, 1, [['product_id' => $productSixId, 'quantity' => 3]], 'confirmed', '', $warehouseId, 1);
$reservedByOtherOrder = erp_sales_create_order($pdo, 1, [['product_id' => $productSixId, 'quantity' => 3]], 'draft', '', null, 1);
$reservedByOtherDetail = erp_sales_fetch_order_detail($pdo, (int) $reservedByOtherOrder['order_id']);
$reservedByOtherLineId = (int) ($reservedByOtherDetail['lines'][0]['id'] ?? 0);
$sharedStockBefore = erp_warehouse_get_balance($pdo, $warehouseId, $productSixId);
$sharedShipmentCounts = [$count($pdo, 'erp_shipments'), $count($pdo, 'erp_stock_movements')];
$assert($throws(static fn () => erp_shipping_create_shipment($pdo, (int) $reservedByOtherOrder['order_id'], $warehouseId, [['order_line_id' => $reservedByOtherLineId, 'quantity' => 3]], '', '', 'dispatched', 'No invadir reserva ajena', 1)), 'Una expedición no consume stock reservado por otro pedido');
$sharedStockAfter = erp_sales_fetch_order_detail($pdo, (int) $reservedByOtherOrder['order_id']);
$assert([$count($pdo, 'erp_shipments'), $count($pdo, 'erp_stock_movements')] === $sharedShipmentCounts && erp_warehouse_get_balance($pdo, $warehouseId, $productSixId) === $sharedStockBefore && (float) ($sharedStockAfter['lines'][0]['shipped_quantity'] ?? -1) === 0.0, 'Una reserva ajena bloquea la expedición sin efectos parciales');

erp_warehouse_apply_entry($pdo, $warehouseId, $productSevenId, 5, 'Stock líneas compartidas', 1);
$sharedProductOrder = erp_sales_create_order($pdo, 1, [
    ['product_id' => $productSevenId, 'quantity' => 3],
    ['product_id' => $productSevenId, 'quantity' => 3],
], 'draft', '', null, 1);
$sharedProductDetail = erp_sales_fetch_order_detail($pdo, (int) $sharedProductOrder['order_id']);
$sharedProductCounts = [$count($pdo, 'erp_shipments'), $count($pdo, 'erp_shipment_lines'), $count($pdo, 'erp_stock_movements')];
$assert($throws(static fn () => erp_shipping_create_shipment($pdo, (int) $sharedProductOrder['order_id'], $warehouseId, [
    ['order_line_id' => (int) $sharedProductDetail['lines'][0]['id'], 'quantity' => 3],
    ['order_line_id' => (int) $sharedProductDetail['lines'][1]['id'], 'quantity' => 3],
], '', '', 'dispatched', 'Producto repetido', 1)), 'Dos líneas del mismo producto no consumen más stock que el físico');
$sharedProductAfter = erp_sales_fetch_order_detail($pdo, (int) $sharedProductOrder['order_id']);
$assert([$count($pdo, 'erp_shipments'), $count($pdo, 'erp_shipment_lines'), $count($pdo, 'erp_stock_movements')] === $sharedProductCounts && (float) ($sharedProductAfter['lines'][0]['shipped_quantity'] ?? -1) === 0.0 && (float) ($sharedProductAfter['lines'][1]['shipped_quantity'] ?? -1) === 0.0, 'Dos líneas del mismo producto fallidas no dejan efectos parciales');

erp_warehouse_apply_entry($pdo, $warehouseId, $productEightId, 4, 'Stock creación devolución', 1);
$createReturnOrder = erp_sales_create_order($pdo, 1, [['product_id' => $productEightId, 'quantity' => 2]], 'draft', '', null, 1);
$createReturnOrderDetail = erp_sales_fetch_order_detail($pdo, (int) $createReturnOrder['order_id']);
$createReturnLineId = (int) ($createReturnOrderDetail['lines'][0]['id'] ?? 0);
$createReturnCountsBefore = [$count($pdo, 'erp_sales_returns'), $count($pdo, 'erp_sales_return_lines'), $count($pdo, 'erp_stock_movements'), $count($pdo, 'erp_customer_loyalty_movements')];
$createReturnStockBefore = erp_warehouse_get_balance($pdo, $warehouseId, $productEightId);
$pdo->exec("CREATE TRIGGER erp_test_reject_create_return_sync BEFORE UPDATE ON erp_sales_order_lines WHEN NEW.id = {$createReturnLineId} BEGIN SELECT RAISE(ABORT, 'create return sync failure'); END");
$assert($throws(static fn () => erp_sales_create_return($pdo, $createReturnLineId, $warehouseId, 2, 'received', 'general', 'Rollback creación devolución', 1)), 'Un fallo tardío al crear una devolución recibida propaga el error');
$pdo->exec('DROP TRIGGER erp_test_reject_create_return_sync');
$createReturnAfterFailure = erp_sales_fetch_order_detail($pdo, (int) $createReturnOrder['order_id']);
$assert([$count($pdo, 'erp_sales_returns'), $count($pdo, 'erp_sales_return_lines'), $count($pdo, 'erp_stock_movements'), $count($pdo, 'erp_customer_loyalty_movements')] === $createReturnCountsBefore, 'Una creación de devolución fallida revierte cabecera, línea, movimientos y fidelización');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productEightId) === $createReturnStockBefore && (float) ($createReturnAfterFailure['lines'][0]['returned_quantity'] ?? -1) === 0.0, 'Una creación de devolución fallida revierte stock y contador derivado');
$createdReturnRetry = erp_sales_create_return($pdo, $createReturnLineId, $warehouseId, 2, 'received', 'general', 'Reintento creación devolución', 1);
$assert((int) ($createdReturnRetry['return_id'] ?? 0) > 0 && $count($pdo, 'erp_sales_returns') === $createReturnCountsBefore[0] + 1 && erp_warehouse_get_balance($pdo, $warehouseId, $productEightId) === $createReturnStockBefore + 2.0, 'El reintento crea una sola devolución recibida');
$createReturnEffectsAfterRetry = [$count($pdo, 'erp_sales_returns'), $count($pdo, 'erp_sales_return_lines'), $count($pdo, 'erp_stock_movements'), $count($pdo, 'erp_customer_loyalty_movements')];
$assert($throws(static fn () => erp_sales_create_return($pdo, $createReturnLineId, $warehouseId, 2, 'received', 'general', 'Repetición creación devolución', 1)), 'Repetir una devolución ya creada falla');
$assert([$count($pdo, 'erp_sales_returns'), $count($pdo, 'erp_sales_return_lines'), $count($pdo, 'erp_stock_movements'), $count($pdo, 'erp_customer_loyalty_movements')] === $createReturnEffectsAfterRetry, 'Repetir una devolución creada no duplica efectos');

$rejectedReturnOrder = erp_sales_create_order($pdo, 1, [['product_id' => $productFiveId, 'quantity' => 2]], 'draft', '', null, 1);
$rejectedReturnOrderDetail = erp_sales_fetch_order_detail($pdo, (int) $rejectedReturnOrder['order_id']);
$rejectedReturnLineId = (int) ($rejectedReturnOrderDetail['lines'][0]['id'] ?? 0);
erp_sales_create_return($pdo, $rejectedReturnLineId, $warehouseId, 2, 'rejected', 'general', 'Rechazada', 1);
$rejectedReturnAfter = erp_sales_fetch_order_detail($pdo, (int) $rejectedReturnOrder['order_id']);
$assert((float) ($rejectedReturnAfter['lines'][0]['returned_quantity'] ?? -1) === 0.0, 'Una devolución rechazada no incrementa la cantidad devuelta canónica');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
