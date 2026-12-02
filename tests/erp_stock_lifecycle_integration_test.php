<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] PDO SQLite no está disponible en este host.\n";
    exit(0);
}

require_once __DIR__ . '/../modules/erp_logistica_ventas/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_pos/lib.php';
require_once __DIR__ . '/../modules/erp_logistica_compras/lib.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE core_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, title TEXT NOT NULL, description TEXT NULL, category TEXT NOT NULL, tags_json TEXT NULL, template_snapshot_json TEXT NULL, amount NUMERIC NOT NULL, currency TEXT NOT NULL, expense_date TEXT NOT NULL, client_id INTEGER NULL, prospect_id INTEGER NULL, created_by_user_id INTEGER NULL, updated_by_user_id INTEGER NULL)');
$pdo->exec('CREATE TABLE core_expense_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, expense_id INTEGER NOT NULL, position INTEGER NOT NULL, title TEXT NOT NULL, category TEXT NOT NULL, amount NUMERIC NOT NULL, currency TEXT NOT NULL)');
$pdo->exec('CREATE TABLE core_media (id INTEGER PRIMARY KEY AUTOINCREMENT, filename TEXT NOT NULL, original_name TEXT NOT NULL, mime_type TEXT NOT NULL, size INTEGER NOT NULL DEFAULT 0, path TEXT NOT NULL, entity_type TEXT NULL, entity_id INTEGER NULL, access_scope TEXT NOT NULL DEFAULT "owner_admin")');
$pdo->exec("INSERT INTO clients (name) VALUES ('Cliente de prueba')");
erp_sales_ensure_schema($pdo);
erp_pos_ensure_schema($pdo);
erp_purchases_ensure_schema($pdo);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT NULL)');
$pdo->exec("INSERT INTO erp_warehouses (code, name) VALUES ('MAIN', 'Almacén principal')");
$pdo->exec("INSERT INTO erp_products (sku, name, slug, price_sale, tax_rate) VALUES ('SKU-01', 'Producto de prueba', 'producto-prueba', 10, 21)");
$warehouseId = 1;
$productId = 1;
erp_warehouse_apply_entry($pdo, $warehouseId, $productId, 10, 'Stock inicial', 1);

$draft = erp_sales_create_order($pdo, 1, [['product_id' => $productId, 'quantity' => 2]], 'draft', '', null, 1);
erp_sales_update_order_management($pdo, (int) $draft['order_id'], 'confirmed', '', $warehouseId, 1);
$detail = erp_sales_fetch_order_detail($pdo, (int) $draft['order_id']);
$assert((float) ($detail['lines'][0]['reserved_quantity'] ?? 0) === 2.0, 'Confirmar un borrador reserva stock');
$assert(erp_sales_get_available_stock($pdo, $warehouseId, $productId) === 8.0, 'La reserva reduce solo el stock disponible');

erp_sales_update_order_management($pdo, (int) $draft['order_id'], 'cancelled', '', $warehouseId, 1);
$detail = erp_sales_fetch_order_detail($pdo, (int) $draft['order_id']);
$assert((float) ($detail['lines'][0]['reserved_quantity'] ?? 0) === 0.0, 'Cancelar libera la reserva');

erp_pos_open_cash_session($pdo, $warehouseId, 1, 50.0, 'Prueba de ciclo');
$pos = erp_pos_create_sale($pdo, 1, [['product_id' => $productId, 'quantity' => 3]], $warehouseId, 'TPV', '', 1, 'cash');
$posDetail = erp_sales_fetch_order_detail($pdo, (int) $pos['order_id']);
$assert((string) ($posDetail['status'] ?? '') === 'delivered', 'TPV termina la venta como entregada');
$assert((float) ($posDetail['lines'][0]['reserved_quantity'] ?? 0) === 0.0, 'TPV consume su reserva');
$assert((float) ($posDetail['lines'][0]['shipped_quantity'] ?? 0) === 3.0, 'TPV registra las unidades entregadas');
$assert(erp_warehouse_get_balance($pdo, $warehouseId, $productId) === 7.0, 'TPV descuenta stock físico');

$supplierId = erp_purchases_create_supplier($pdo, ['name' => 'Proveedor de prueba']);
$pdo->exec("INSERT INTO core_media (filename, original_name, mime_type, path) VALUES ('factura.pdf', 'factura.pdf', 'application/pdf', 'uploads/factura.pdf')");
$supplierInvoice = erp_purchases_create_supplier_invoice($pdo, [
    'supplier_id' => $supplierId,
    'invoice_number' => 'PRV-2026-001',
    'invoice_date' => '2026-07-22',
    'amount' => 23.45,
    'currency_code' => 'EUR',
    'category' => 'Compras',
    'media_id' => 1,
], 1, 1);
$assert((int) ($supplierInvoice['core_expense_id'] ?? 0) > 0, 'Factura de proveedor crea un gasto core');
$assert((int) $pdo->query('SELECT COUNT(*) FROM erp_supplier_invoices')->fetchColumn() === 1, 'Factura de proveedor deja enlace ERP único');
$assert((string) $pdo->query('SELECT entity_type FROM core_media WHERE id = 1')->fetchColumn() === 'expense', 'El comprobante queda asociado al gasto core');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
