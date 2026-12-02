<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_receipts_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'receipt'], true);
$purchaseOrderId = (int) ($_GET['purchase_order_id'] ?? 0);
$openDetailId = (int) ($_GET['open_detail'] ?? 0);

$receipts = [];
$receiptDetail = null;
$receivableOrders = [];
$selectedOrder = null;
$dashboard = ['summary' => []];

try {
    $receipts = erp_receipts_fetch_receipts($pdo);
    $receiptDetail = $openDetailId > 0 ? erp_receipts_fetch_receipt_by_id($pdo, $openDetailId) : null;
    $receivableOrders = erp_receipts_fetch_receivable_orders($pdo);
    $selectedOrder = $purchaseOrderId > 0 ? erp_purchases_fetch_order_by_id($pdo, $purchaseOrderId) : null;
    $dashboard = erp_receipts_fetch_dashboard_snapshot($pdo);
} catch (Throwable $e) {
    $actionError = 'Error al cargar recepciones ERP.';
}

$summary = is_array($dashboard['summary'] ?? null) ? $dashboard['summary'] : [];
$heroStyle = "background:linear-gradient(135deg, rgba(20,83,45,.96), rgba(16,185,129,.86)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_recepcion_entradas';
$baseRouteUrl = 'router.php?view=erp_log_recepcion_entradas';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Albaranes de entrada';
    $moduleHeroDescription = 'Gestión operativa de Recepciones.';
    ob_start();
?>
<button type="button"
                        hx-get="<?php echo s($baseRouteUrl . '&open_create=receipt'); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl . '&open_create=receipt'); ?>"
                        class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">
                    Nueva recepción
                </button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<?php require __DIR__ . '/../../../views/partials/erp_operation_form_styles.php'; ?>
<style>
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148, 163, 184, .10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148, 163, 184, .12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148, 163, 184, .05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .po-chip { display:inline-flex; align-items:center; padding:.35rem .7rem; border-radius:999px; font-size:11px; font-weight:600; }
    .erp-receipt-line-card__stats { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .erp-receipt-line-stat { border-radius: 16px; border: 1px solid rgba(148,163,184,.14); background: rgba(255,255,255,.82); padding: .75rem .85rem; }
    .erp-receipt-line-stat p { margin: 0; }
    .erp-receipt-line-stat .label { font-size: .68rem; text-transform: uppercase; letter-spacing: .08em; color: #64748b; }
    .erp-receipt-line-stat .value { margin-top: .3rem; font-size: 1rem; font-weight: 700; color: #0f172a; }
    @media (min-width: 960px) {
        .erp-receipt-line-card__stats { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-receipts-view">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Recepción</p>
       rada</h2>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Registro físico de mercancía recibida con impacto directo en stock.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[320px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Recepciones 7d</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo (int) ($summary['receipts_7d'] ?? 0); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Líneas recibidas 7d</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo (int) ($summary['lines_7d'] ?? 0); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <article class="erp-grid-panel p-5">
            <p class="label-mono text-secondary mb-2">Recepciones hoy</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) ($summary['receipts_today'] ?? 0); ?></p>
        </article>
        <article class="erp-grid-panel p-5">
            <p class="label-mono text-secondary mb-2">Pedidos esperando</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) ($summary['orders_waiting'] ?? 0); ?></p>
        </article>
        <article class="erp-grid-panel p-5 md:col-span-2">
            <p class="label-mono text-secondary mb-2">Recepción desacoplada</p>
            <p class="text-sm text-secondary">Compras define qué se pidió; recepción define qué llegó realmente. Esto permite parciales, diferencias y trazabilidad limpia.</p>
        </article>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta inline</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nueva recepción</h3>
                    <p class="text-sm text-secondary mt-2">Selecciona un pedido pendiente y registra solo lo que realmente ha entrado.</p>
                </div>
                <button type="button"
                        hx-get="<?php echo s($baseRouteUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl); ?>"
                        class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                    Cerrar alta
                </button>
            </div>

            <?php if (!$selectedOrder): ?>
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    <?php if ($receivableOrders === []): ?>
                        <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-5 text-sm text-secondary">
                            No hay pedidos pendientes de recibir.
                        </div>
                    <?php else: ?>
                        <?php foreach ($receivableOrders as $order): ?>
                            <article class="rounded-2xl border border-secondary/10 bg-neutral/40 p-5 flex flex-col gap-4">
                                <div>
                                    <p class="label-mono text-secondary"><?php echo s((string) ($order['order_number'] ?? '')); ?></p>
                                    <h4 class="text-lg font-display font-bold text-primary mt-1"><?php echo s((string) ($order['supplier_name'] ?? '')); ?></h4>
                                    <p class="text-sm text-secondary mt-2"><?php echo s((string) ($order['warehouse_name'] ?? '')); ?> · <?php echo (int) ($order['lines_count'] ?? 0); ?> líneas</p>
                                </div>
                                <div class="grid grid-cols-2 gap-3 text-sm">
                                    <div>
                                        <span class="label-mono text-secondary block">Líneas</span>
                                        <span class="font-semibold text-primary"><?php echo (int) ($order['lines_count'] ?? 0); ?></span>
                                    </div>
                                    <div>
                                        <span class="label-mono text-secondary block">Completadas</span>
                                        <span class="font-semibold text-primary"><?php echo (int) ($order['completed_lines_count'] ?? 0); ?></span>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-xs text-secondary"><?php echo s((string) (($order['expected_at'] ?? '') !== '' ? $order['expected_at'] : 'Sin prevista')); ?></span>
                                    <button type="button"
                                            hx-get="<?php echo s($baseRouteUrl . '&open_create=receipt&purchase_order_id=' . (int) $order['id']); ?>"
                                            hx-target="#main-content"
                                            hx-swap="innerHTML"
                                            hx-push-url="<?php echo s($baseAdminUrl . '&open_create=receipt&purchase_order_id=' . (int) $order['id']); ?>"
                                            class="px-4 h-10 rounded-xl bg-primary text-white label-mono text-[10px]">
                                        Seleccionar pedido
                                    </button>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <form method="post"
                      action="<?php echo s($baseRouteUrl . '&action=erp_logistica_recepcion_save_receipt'); ?>"
                      hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_recepcion_save_receipt'); ?>"
                      hx-target="#main-content"
                      hx-swap="innerHTML"
                      hx-push-url="<?php echo s($baseAdminUrl); ?>"
                      hx-sync="#main-content:replace"
                      class="space-y-4">
                    <input type="hidden" name="purchase_order_id" value="<?php echo (int) $selectedOrder['id']; ?>">
                    <div class="erp-operation-composer">
                        <div class="erp-operation-main">
                            <section class="erp-operation-block">
                                <div class="erp-operation-block__header">
                                    <span class="erp-operation-step">1</span>
                                    <div>
                                        <h4 class="erp-operation-block__title">Pedido y recepción</h4>
                                        <p class="erp-operation-block__copy">Confirma el pedido activo y registra cuándo ha llegado realmente la mercancía.</p>
                                    </div>
                                </div>
                                <div class="erp-operation-fields">
                                    <div class="erp-operation-field-span-4">
                                        <span class="label-mono text-[10px] text-secondary">Pedido</span>
                                        <div class="mt-1 rounded-2xl border border-secondary/10 bg-neutral/40 px-4 py-3 min-h-[56px]">
                                            <p class="font-semibold text-primary"><?php echo s((string) ($selectedOrder['order_number'] ?? '')); ?></p>
                                            <p class="text-xs text-secondary mt-1">Documento base de la recepción.</p>
                                        </div>
                                    </div>
                                    <div class="erp-operation-field-span-4">
                                        <span class="label-mono text-[10px] text-secondary">Proveedor</span>
                                        <div class="mt-1 rounded-2xl border border-secondary/10 bg-neutral/40 px-4 py-3 min-h-[56px]">
                                            <p class="font-semibold text-primary"><?php echo s((string) ($selectedOrder['supplier_name'] ?? '')); ?></p>
                                            <p class="text-xs text-secondary mt-1">Origen de la mercancía.</p>
                                        </div>
                                    </div>
                                    <div class="erp-operation-field-span-4">
                                        <span class="label-mono text-[10px] text-secondary">Almacén</span>
                                        <div class="mt-1 rounded-2xl border border-secondary/10 bg-neutral/40 px-4 py-3 min-h-[56px]">
                                            <p class="font-semibold text-primary"><?php echo s((string) ($selectedOrder['warehouse_name'] ?? '')); ?></p>
                                            <p class="text-xs text-secondary mt-1"><?php echo s((string) (($selectedOrder['expected_at'] ?? '') !== '' ? 'Prevista ' . $selectedOrder['expected_at'] : 'Sin fecha prevista')); ?></p>
                                        </div>
                                    </div>
                                    <label class="space-y-1 erp-operation-field-span-6">
                                        <span class="label-mono text-[10px] text-secondary">Fecha/hora de recepción</span>
                                        <input type="text" name="received_at" value="<?php echo s(date('Y-m-d\TH:i')); ?>" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Recibido el" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                    </label>
                                    <label class="space-y-1 erp-operation-field-span-6">
                                        <span class="label-mono text-[10px] text-secondary">Notas</span>
                                        <input type="text" name="notes" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Incidencias, diferencias o bultos">
                                    </label>
                                </div>
                            </section>

                            <section class="erp-operation-block">
                                <div class="erp-operation-block__header">
                                    <span class="erp-operation-step">2</span>
                                    <div>
                                        <h4 class="erp-operation-block__title">Líneas a recibir</h4>
                                        <p class="erp-operation-block__copy">Registra solo las cantidades que han entrado ahora. Cada línea muestra pedido, recibido y pendiente.</p>
                                    </div>
                                </div>
                                <div class="erp-operation-line-list">
                                    <?php $receiptLineIndex = 0; ?>
                                    <?php foreach (($selectedOrder['lines'] ?? []) as $line): ?>
                                        <?php
                                            $ordered = (float) ($line['quantity_ordered'] ?? 0);
                                            $received = (float) ($line['quantity_received'] ?? 0);
                                            $remaining = max(0, $ordered - $received);
                                            if ($remaining <= 0) {
                                                continue;
                                            }
                                            $receiptLineIndex++;
                                        ?>
                                        <div class="erp-operation-line-card">
                                            <input type="hidden" name="line_id[]" value="<?php echo (int) $line['id']; ?>">
                                            <div class="erp-operation-line-card__head">
                                                <div class="erp-operation-line-card__index">
                                                    <span class="erp-operation-line-card__badge"><?php echo $receiptLineIndex; ?></span>
                                                    <span><?php echo s((string) ($line['product_name'] ?? 'Producto')); ?></span>
                                                </div>
                                                <span class="erp-operation-line-card__meta"><?php echo s((string) ($line['sku'] ?? '')); ?></span>
                                            </div>
                                            <div class="erp-receipt-line-card__stats">
                                                <div class="erp-receipt-line-stat"><p class="label">Pedido</p><p class="value"><?php echo s(erp_catalog_format_quantity($ordered, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p></div>
                                                <div class="erp-receipt-line-stat"><p class="label">Recibido</p><p class="value"><?php echo s(erp_catalog_format_quantity($received, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p></div>
                                                <div class="erp-receipt-line-stat"><p class="label">Pendiente</p><p class="value"><?php echo s(erp_catalog_format_quantity($remaining, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p></div>
                                                <div class="erp-receipt-line-stat"><p class="label">Coste</p><p class="value"><?php echo number_format((float) ($line['unit_cost'] ?? 0), 2, ',', '.'); ?> €</p></div>
                                            </div>
                                            <div class="erp-operation-line-card__grid">
                                                <div class="space-y-1">
                                                    <span class="label-mono text-[10px] text-secondary">Referencia</span>
                                                    <div class="rounded-2xl border border-secondary/10 bg-white px-4 py-3 text-sm text-secondary">Puedes registrar una recepción parcial; no hace falta recibir todo el pendiente.</div>
                                                </div>
                                                <label class="space-y-1">
                                                    <span class="label-mono text-[10px] text-secondary">Recibir ahora</span>
                                                    <input type="number" name="receive_quantity[]" min="0" max="<?php echo s((string) $remaining); ?>" step="any" value="<?php echo s((string) $remaining); ?>" class="w-full rounded-xl border border-secondary/15 bg-white px-3 py-3 text-sm">
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        </div>

                        <aside class="erp-operation-sidebar">
                            <section class="erp-operation-sidebar-card">
                                <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                                <h4 class="text-xl font-display font-bold uppercase tracking-tight">Recepción guiada</h4>
                                <p class="text-sm text-white/72 mt-2">La persona que opera solo debe revisar pedido activo, fecha de entrada y cantidades realmente recibidas.</p>
                                <div class="erp-operation-summary-grid mt-4">
                                    <div class="erp-operation-summary-kpi">
                                        <p class="kpi-label">Líneas</p>
                                        <p class="kpi-value"><?php echo count(array_filter((array) ($selectedOrder['lines'] ?? []), static function (array $line): bool { return max(0, (float) ($line['quantity_ordered'] ?? 0) - (float) ($line['quantity_received'] ?? 0)) > 0; })); ?></p>
                                    </div>
                                    <div class="erp-operation-summary-kpi">
                                        <p class="kpi-label">Prevista</p>
                                        <p class="kpi-value text-base"><?php echo s((string) (($selectedOrder['expected_at'] ?? '') !== '' ? $selectedOrder['expected_at'] : '-')); ?></p>
                                    </div>
                                </div>
                            </section>

                            <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                                <p class="label-mono text-secondary mb-2">Checklist</p>
                                <ul class="erp-operation-checklist">
                                    <li><span class="erp-operation-check">1</span><span>Verifica que el pedido activo es el correcto.</span></li>
                                    <li><span class="erp-operation-check">2</span><span>Indica solo las unidades que han entrado ahora.</span></li>
                                    <li><span class="erp-operation-check">3</span><span>Anota incidencias solo si afectan a recepción o stock.</span></li>
                                </ul>
                            </section>

                            <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                                <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                                <div class="erp-operation-help text-sm text-secondary">
                                    Si llega menos mercancía que la pedida, registra solo lo recibido. El pedido seguirá pendiente para próximas entradas.
                                </div>
                                <div class="erp-operation-actions mt-4">
                                    <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Registrar albarán</button>
                                    <button type="button"
                                            hx-get="<?php echo s($baseRouteUrl . '&open_create=receipt'); ?>"
                                            hx-target="#main-content"
                                            hx-swap="innerHTML"
                                            hx-push-url="<?php echo s($baseAdminUrl . '&open_create=receipt'); ?>"
                                            class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cambiar pedido</button>
                                    <button type="button"
                                            hx-get="<?php echo s($baseRouteUrl); ?>"
                                            hx-target="#main-content"
                                            hx-swap="innerHTML"
                                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                                            class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                                </div>
                            </section>
                        </aside>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($receiptDetail): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Detalle activo</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo s((string) ($receiptDetail['receipt_number'] ?? 'Recepción')); ?></h3>
                    <p class="text-sm text-secondary mt-2"><?php echo s((string) ($receiptDetail['supplier_name'] ?? '')); ?> · <?php echo s((string) ($receiptDetail['warehouse_name'] ?? '')); ?> · Pedido <?php echo s((string) ($receiptDetail['order_number'] ?? '')); ?></p>
                </div>
                <button type="button"
                        hx-get="<?php echo s($baseRouteUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl); ?>"
                        class="px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                    Cerrar detalle
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-5">
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Líneas recibidas</p>
                    <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo (int) ($receiptDetail['lines_count'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Líneas</p>
                    <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo (int) ($receiptDetail['lines_count'] ?? 0); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Fecha recepción</p>
                    <p class="mt-2 text-sm font-semibold text-primary"><?php echo s((string) (($receiptDetail['received_at'] ?? '') !== '' ? $receiptDetail['received_at'] : '-')); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Estado</p>
                    <p class="mt-2"><span class="po-chip bg-emerald-100 text-emerald-700">Registrado</span></p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="erp-grid-table min-w-[900px]">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>SKU</th>
                            <th>Recibido</th>
                            <th>Coste</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (($receiptDetail['lines'] ?? []) as $line): ?>
                            <tr>
                                <td><?php echo s((string) ($line['product_name'] ?? '')); ?></td>
                                <td><?php echo s((string) ($line['sku'] ?? '')); ?></td>
                                <td><?php echo s(erp_catalog_format_quantity($line['quantity_received'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                <td><?php echo number_format((float) ($line['unit_cost'] ?? 0), 2, ',', '.'); ?> €</td>
                                <td><?php echo number_format((float) ($line['line_total'] ?? 0), 2, ',', '.'); ?> €</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-receipts-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-receipts-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="received_desc">Orden: recientes</option>
            <option value="units_desc">Orden: unidades alta-baja</option>
            <option value="supplier_asc">Orden: proveedor A-Z</option>
        </select>
        <button type="button" id="erp-receipts-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input id="erp-receipts-search" type="text" placeholder="Buscar por albarán, pedido, proveedor o almacén..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-receipts-filter-supplier" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Proveedor: todos</option>
                <?php foreach ($receipts as $receipt): ?>
                    <option value="<?php echo s(mb_strtolower((string) ($receipt['supplier_name'] ?? ''), 'UTF-8')); ?>"><?php echo s((string) ($receipt['supplier_name'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-receipts-filter-warehouse" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Almacén: todos</option>
                <?php foreach ($receipts as $receipt): ?>
                    <option value="<?php echo s(mb_strtolower((string) ($receipt['warehouse_name'] ?? ''), 'UTF-8')); ?>"><?php echo s((string) ($receipt['warehouse_name'] ?? '')); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-receipts-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1040px]">
                <thead>
                    <tr>
                        <th>Albarán</th>
                        <th>Pedido</th>
                        <th>Proveedor</th>
                        <th>Almacén</th>
                        <th>Líneas</th>
                        <th>Recepción</th>
                        <th class="text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody id="erp-receipts-table-body">
                    <?php if ($receipts === []): ?>
                        <tr>
                            <td colspan="7" class="erp-grid-empty">Todavía no hay albaranes de entrada registrados.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($receipts as $receipt): ?>
                            <tr class="erp-grid-row"
                                data-supplier="<?php echo s(mb_strtolower((string) ($receipt['supplier_name'] ?? ''), 'UTF-8')); ?>"
                                data-warehouse="<?php echo s(mb_strtolower((string) ($receipt['warehouse_name'] ?? ''), 'UTF-8')); ?>"
                                data-received="<?php echo s((string) (($receipt['received_at'] ?? '') !== '' ? $receipt['received_at'] : ($receipt['created_at'] ?? ''))); ?>">
                                <td>
                                    <div class="space-y-1">
                                        <p class="font-semibold text-primary"><?php echo s((string) ($receipt['receipt_number'] ?? '')); ?></p>
                                        <p class="text-xs text-secondary">Estado registrado</p>
                                    </div>
                                </td>
                                <td><?php echo s((string) ($receipt['order_number'] ?? '')); ?></td>
                                <td>
                                    <div class="space-y-1">
                                        <p class="font-semibold text-primary"><?php echo s((string) ($receipt['supplier_name'] ?? '')); ?></p>
                                        <p class="text-xs text-secondary"><?php echo s((string) ($receipt['supplier_code'] ?? '')); ?></p>
                                    </div>
                                </td>
                                <td><?php echo s((string) ($receipt['warehouse_name'] ?? '')); ?></td>
                                <td><?php echo (int) ($receipt['lines_count'] ?? 0); ?></td>
                                <td><?php echo s((string) (($receipt['received_at'] ?? '') !== '' ? $receipt['received_at'] : '-')); ?></td>
                                <td class="text-right">
                                    <button type="button"
                                            hx-get="<?php echo s($baseRouteUrl . '&open_detail=' . (int) $receipt['id']); ?>"
                                            hx-target="#main-content"
                                            hx-swap="innerHTML"
                                            hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=' . (int) $receipt['id']); ?>"
                                            class="inline-flex items-center px-3 h-9 rounded-lg border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                                        Ver detalle
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script>
(function () {
    const root = document.getElementById('erp-receipts-view');
    if (!root) return;
    if (window.CoreSelect && typeof window.CoreSelect.mountAll === 'function') {
        window.CoreSelect.mountAll(root);
    }

    const searchInput = root.querySelector('#erp-receipts-search');
    const supplierFilter = root.querySelector('#erp-receipts-filter-supplier');
    const warehouseFilter = root.querySelector('#erp-receipts-filter-warehouse');
    const sortSelect = root.querySelector('#erp-receipts-sort');
    const rows = () => Array.from(root.querySelectorAll('#erp-receipts-table-body tr[data-supplier]'));

    const apply = () => {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const supplier = (supplierFilter?.value || '').trim().toLowerCase();
        const warehouse = (warehouseFilter?.value || '').trim().toLowerCase();
        const body = root.querySelector('#erp-receipts-table-body');
        const activeRows = rows().filter((row) => {
            const text = row.textContent.toLowerCase();
            const ok = (!q || text.includes(q))
                && (!supplier || (row.dataset.supplier || '') === supplier)
                && (!warehouse || (row.dataset.warehouse || '') === warehouse);
            row.style.display = ok ? '' : 'none';
            return ok;
        });

        const sort = sortSelect?.value || 'received_desc';
        const sorted = [...activeRows].sort((a, b) => {
            if (sort === 'units_desc') {
                return Number(b.dataset.units || 0) - Number(a.dataset.units || 0);
            }
            if (sort === 'supplier_asc') {
                return (a.dataset.supplier || '').localeCompare(b.dataset.supplier || '', 'es');
            }
            return (b.dataset.received || '').localeCompare(a.dataset.received || '');
        });
        sorted.forEach((row) => body.appendChild(row));
    };

    [searchInput, supplierFilter, warehouseFilter, sortSelect].forEach((el) => {
        el?.addEventListener('input', apply);
        el?.addEventListener('change', apply);
    });
    root.querySelector('#erp-receipts-reset')?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (supplierFilter) supplierFilter.value = '';
        if (warehouseFilter) warehouseFilter.value = '';
        if (sortSelect) sortSelect.value = 'received_desc';
        apply();
    });
    root.querySelector('#erp-receipts-filter-toggle')?.addEventListener('click', () => {
        root.querySelector('#erp-receipts-filters-panel')?.classList.toggle('hidden');
    });
    apply();
})();
</script>
