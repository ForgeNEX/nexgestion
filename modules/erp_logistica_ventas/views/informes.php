<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_almacenes/lib.php';

erp_sales_ensure_schema($pdo);
erp_warehouse_ensure_schema($pdo);

$start = date('Y-m-d', strtotime('-30 days'));
$salesStmt = $pdo->prepare("SELECT COUNT(*) AS documents, COALESCE(SUM(total_amount), 0) AS amount FROM erp_sales_orders WHERE status IN ('shipped', 'delivered') AND date(created_at) >= ?");
$salesStmt->execute([$start]); $sales = $salesStmt->fetch(PDO::FETCH_ASSOC) ?: ['documents' => 0, 'amount' => 0];
$pipelineStmt = $pdo->query("SELECT COUNT(*) AS documents, COALESCE(SUM(total_amount), 0) AS amount FROM erp_sales_orders WHERE status IN ('draft', 'confirmed', 'prepared')");
$pipeline = $pipelineStmt ? ($pipelineStmt->fetch(PDO::FETCH_ASSOC) ?: ['documents' => 0, 'amount' => 0]) : ['documents' => 0, 'amount' => 0];
$hasStockBalances = erp_sales_table_exists($pdo, 'erp_stock_balances');
$hasWarehouses = erp_sales_table_exists($pdo, 'erp_warehouses');
$hasProducts = erp_sales_table_exists($pdo, 'erp_products');
$hasReservations = erp_sales_table_exists($pdo, 'erp_sales_order_reservations');
$riskRows = [];
if ($hasStockBalances && $hasWarehouses && $hasProducts) {
    $reservedSql = $hasReservations
        ? "COALESCE((SELECT SUM(r.quantity) FROM erp_sales_order_reservations r INNER JOIN erp_sales_order_lines ol ON ol.id = r.order_line_id WHERE r.warehouse_id = s.warehouse_id AND r.product_id = s.product_id AND r.status = 'active' AND ol.is_stock_managed = 1), 0)"
        : "0";
    $riskStmt = $pdo->query("
        SELECT
            s.warehouse_id,
            s.product_id,
            s.quantity,
            w.name AS warehouse_name,
            p.name AS product_name,
            p.sku,
            u.symbol AS unit_symbol,
            u.quantity_precision,
            {$reservedSql} AS reserved
        FROM erp_stock_balances s
        INNER JOIN erp_warehouses w ON w.id = s.warehouse_id
        INNER JOIN erp_products p ON p.id = s.product_id
        INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id
        WHERE s.quantity > 0 AND p.is_stock_managed = 1
        ORDER BY (s.quantity - {$reservedSql}) ASC
        LIMIT 12
    ");
    $riskRows = $riskStmt ? ($riskStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}
$purchasesAvailable = erp_sales_table_exists($pdo, 'erp_purchase_orders');
$purchasePending = ['documents' => 0, 'amount' => 0];
if ($purchasesAvailable) { $purchaseStmt = $pdo->query("SELECT COUNT(*) AS documents, COALESCE(SUM(total_amount), 0) AS amount FROM erp_purchase_orders WHERE status IN ('draft', 'sent', 'partial')"); $purchasePending = $purchaseStmt ? ($purchaseStmt->fetch(PDO::FETCH_ASSOC) ?: $purchasePending) : $purchasePending; }
$stockMagnitudeCount = 0;
$estimatedMargin = null;
$estimatedMarginRate = null;
try {
    $stockMagnitudeCount = (int) ($pdo->query('SELECT COUNT(DISTINCT u.code) FROM erp_stock_balances s INNER JOIN erp_products p ON p.id = s.product_id INNER JOIN erp_units_of_measure u ON u.id = p.base_unit_id WHERE p.is_stock_managed = 1 AND s.quantity <> 0')?->fetchColumn() ?: 0);
    if ($purchasesAvailable) {
        $marginStmt = $pdo->prepare("SELECT COALESCE(SUM((l.unit_price - COALESCE((SELECT pl.unit_cost FROM erp_purchase_order_lines pl INNER JOIN erp_purchase_orders po ON po.id = pl.purchase_order_id WHERE pl.product_id = l.product_id AND po.status IN ('partial', 'received') ORDER BY COALESCE(po.received_at, po.created_at) DESC, pl.id DESC LIMIT 1), 0)) * l.shipped_quantity), 0) AS margin, COALESCE(SUM(l.unit_price * l.shipped_quantity), 0) AS revenue FROM erp_sales_order_lines l INNER JOIN erp_sales_orders o ON o.id = l.order_id WHERE o.status IN ('shipped', 'delivered') AND date(o.created_at) >= ?");
        $marginStmt->execute([$start]);
        $margin = $marginStmt->fetch(PDO::FETCH_ASSOC) ?: ['margin' => 0, 'revenue' => 0];
        $estimatedMargin = (float) $margin['margin'];
        $estimatedMarginRate = (float) $margin['revenue'] > 0 ? ((float) $margin['margin'] / (float) $margin['revenue']) * 100 : null;
    }
} catch (Throwable) {
    // Los informes siguen disponibles durante actualizaciones de esquema parciales.
}
$shipmentStatus = [];
if (erp_sales_table_exists($pdo, 'erp_shipments')) { $shipmentStmt = $pdo->query("SELECT status, COUNT(*) AS total FROM erp_shipments GROUP BY status"); if ($shipmentStmt) { foreach ($shipmentStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) { $shipmentStatus[(string) $row['status']] = (int) $row['total']; } } }
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Informes';
    $moduleHeroDescription = 'Gestión operativa de Informes.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-reports-view">
  <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="background:linear-gradient(135deg,rgba(45,28,89,.98),rgba(92,62,180,.88)),radial-gradient(circle at top right,rgba(255,255,255,.18),transparent 34%);"><p class="label-mono text-white/70 mb-2">ERP Logística</p><p class="text-sm text-white/80 mt-3 max-w-3xl">Indicadores calculados desde pedidos, reservas, stock, expediciones y compras. No mezclan facturación fiscal: esa lectura pertenece a Finanzas core.</p></section>
  <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
    <article class="rounded-[1.25rem] border border-secondary/10 bg-white p-5"><p class="label-mono text-secondary">Ventas 30 días</p><p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo number_format((float)$sales['amount'],2,',','.'); ?> €</p><p class="text-sm text-secondary mt-2"><?php echo (int)$sales['documents']; ?> pedidos expedidos/entregados</p></article>
    <article class="rounded-[1.25rem] border border-secondary/10 bg-white p-5"><p class="label-mono text-secondary">Pipeline comercial</p><p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo number_format((float)$pipeline['amount'],2,',','.'); ?> €</p><p class="text-sm text-secondary mt-2"><?php echo (int)$pipeline['documents']; ?> pedidos sin finalizar</p></article>
    <article class="rounded-[1.25rem] border border-secondary/10 bg-white p-5"><p class="label-mono text-secondary">Compras pendientes</p><p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo number_format((float)$purchasePending['amount'],2,',','.'); ?> €</p><p class="text-sm text-secondary mt-2"><?php echo $purchasesAvailable ? ((int)$purchasePending['documents'].' pedidos abiertos') : 'Módulo Compras no instalado'; ?></p></article>
    <article class="rounded-[1.25rem] border border-secondary/10 bg-white p-5"><p class="label-mono text-secondary">Expediciones</p><p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo (int)($shipmentStatus['dispatched'] ?? 0) + (int)($shipmentStatus['prepared'] ?? 0); ?></p><p class="text-sm text-secondary mt-2"><?php echo (int)($shipmentStatus['delivered'] ?? 0); ?> entregadas · <?php echo (int)($shipmentStatus['incidence'] ?? 0); ?> incidencias</p></article>
    <article class="rounded-[1.25rem] border border-secondary/10 bg-white p-5"><p class="label-mono text-secondary">Magnitudes de stock</p><p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo $stockMagnitudeCount; ?></p><p class="text-sm text-secondary mt-2">unidades de medida con saldo; sin sumarlas entre sí</p></article>
    <article class="rounded-[1.25rem] border border-secondary/10 bg-white p-5"><p class="label-mono text-secondary">Margen estimado 30d</p><p class="mt-3 text-3xl font-display font-bold text-primary"><?php echo $estimatedMargin === null ? '—' : number_format($estimatedMargin, 2, ',', '.'); ?><?php echo $estimatedMargin === null ? '' : ' €'; ?></p><p class="text-sm text-secondary mt-2"><?php echo $estimatedMarginRate === null ? 'Requiere compras recibidas' : number_format($estimatedMarginRate, 1, ',', '.') . '% sobre venta'; ?></p></article>
  </section>
  <p class="-mt-2 text-xs text-secondary">Las cantidades se comparan únicamente dentro de cada producto y unidad. El margen es operativo: usa el último coste de compra recibido por producto y no sustituye contabilidad ni valoración fiscal.</p>
  <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden"><div class="px-5 py-4 border-b border-secondary/10"><p class="label-mono text-secondary">Disponibilidad</p><h3 class="text-xl font-display font-bold text-primary uppercase">Riesgo de stock por reserva</h3><p class="text-sm text-secondary mt-1">Ordenado por saldo libre: stock físico menos reservas activas del mismo producto.</p></div><div class="overflow-x-auto"><table class="w-full text-sm"><thead class="bg-slate-50 label-mono text-[10px] text-secondary"><tr><th class="px-5 py-3 text-left">Producto</th><th class="px-5 py-3 text-left">Almacén</th><th class="px-5 py-3 text-right">Físico</th><th class="px-5 py-3 text-right">Reservado</th><th class="px-5 py-3 text-right">Libre</th></tr></thead><tbody><?php if($riskRows===[]): ?><tr><td colspan="5" class="px-5 py-12 text-center text-secondary">Aún no hay stock operativo para analizar.</td></tr><?php endif; ?><?php foreach($riskRows as $row): ?><?php $free=(float)$row['quantity']-(float)$row['reserved']; $precision=(int)($row['quantity_precision']??2); $symbol=(string)($row['unit_symbol']??'ud'); ?><tr class="border-t border-secondary/10"><td class="px-5 py-4"><p class="font-bold text-primary"><?php echo s((string)$row['product_name']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string)$row['sku']); ?></p></td><td class="px-5 py-4 text-secondary"><?php echo s((string)$row['warehouse_name']); ?></td><td class="px-5 py-4 text-right"><?php echo s(erp_catalog_format_quantity((float)$row['quantity'],$precision,$symbol)); ?></td><td class="px-5 py-4 text-right"><?php echo s(erp_catalog_format_quantity((float)$row['reserved'],$precision,$symbol)); ?></td><td class="px-5 py-4 text-right font-bold <?php echo $free <= 0.00001 ? 'text-rose-600' : 'text-emerald-700'; ?>"><?php echo s(erp_catalog_format_quantity($free,$precision,$symbol)); ?></td></tr><?php endforeach; ?></tbody></table></div></section>
</div>
