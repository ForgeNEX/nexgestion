<?php
declare(strict_types=1);

require_once __DIR__ . '/../modules/erp_logistica_ventas/lib.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$order = [
    'id' => 42,
    'order_number' => 'PV-000042',
    'client_id' => 9,
    'currency_code' => 'EUR',
    'lines' => [
        ['product_name' => 'Kit instalación', 'sku' => 'KIT-01', 'quantity' => 2, 'unit_price' => 15.5, 'tax_percent' => 10],
        ['product_name' => 'Servicio remoto', 'sku' => '', 'quantity' => 1, 'unit_price' => 40, 'tax_percent' => 21],
    ],
];

$payload = erp_sales_build_budget_payload($order);
$assert($payload['client_id'] === 9, 'Conserva el cliente del pedido ERP');
$assert($payload['status'] === 'draft', 'Siempre crea un presupuesto borrador');
$assert(count($payload['items']) === 2, 'Traslada todas las líneas operativas');
$assert($payload['items'][0]['concept'] === 'Kit instalación · SKU KIT-01', 'Mantiene nombre y SKU como fotografía comercial');
$assert((float) $payload['items'][0]['tax_percent'] === 10.0, 'Mantiene el IVA fotografiado en la línea');
$assert((float) $payload['items'][1]['tax_percent'] === 21.0, 'Mantiene impuestos distintos por línea');
$assert(erp_sales_budget_snapshot_hash($order) === erp_sales_budget_snapshot_hash($order), 'La huella del origen es estable');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
