<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_catalogo/lib.php';

erp_purchases_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'order'], true);
$openDetailId = (int) ($_GET['open_detail'] ?? 0);

$orders = [];
$orderDetail = null;
$suppliers = [];
$warehouses = [];
$products = [];
$dashboard = ['summary' => []];
try {
    $orders = erp_purchases_fetch_orders($pdo);
    $orderDetail = $openDetailId > 0 ? erp_purchases_fetch_order_by_id($pdo, $openDetailId) : null;
    $suppliers = erp_purchases_fetch_supplier_options($pdo);
    $warehouses = erp_warehouse_fetch_options($pdo);
    $products = erp_catalog_fetch_product_options($pdo);
    $dashboard = erp_purchases_fetch_dashboard_snapshot($pdo);
} catch (Throwable $e) {
    $actionError = 'Error al cargar compras ERP.';
}

$summary = is_array($dashboard['summary'] ?? null) ? $dashboard['summary'] : [];
$heroStyle = "background:linear-gradient(135deg, rgba(18,52,86,.96), rgba(14,116,144,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_compras_pedidos';
$baseRouteUrl = 'router.php?view=erp_log_compras_pedidos';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Pedidos a proveedor';
    $moduleHeroDescription = 'Gestión operativa de Compras.';
    ob_start();
?>
<button type="button"
                        hx-get="<?php echo s($baseRouteUrl . '&open_create=order'); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl . '&open_create=order'); ?>"
                        class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">
                    Nuevo pedido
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
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
    .po-chip { display:inline-flex; align-items:center; padding:.35rem .7rem; border-radius:999px; font-size:11px; font-weight:600; }
    .erp-purchase-line-card__controls { display: grid; gap: .875rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 960px) {
        .erp-purchase-line-card__controls { grid-template-columns: minmax(0, 2.3fr) 130px 130px 170px 96px; align-items: end; }
    }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-purchase-orders-view">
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
                <p class="label-mono text-white/70 mb-2">ERP Compras</p>
    oveedor</h2>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Aprovisionamiento central: toda entrada física se registra mediante recepción y albarán.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[320px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Proveedores</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo (int) ($summary['suppliers'] ?? 0); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Pedidos abiertos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo (int) ($summary['orders_open'] ?? 0); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <article class="erp-grid-panel p-5">
            <p class="label-mono text-secondary mb-2">Parciales</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) ($summary['orders_partial'] ?? 0); ?></p>
            <p class="text-xs text-secondary mt-2">Pedidos con recepción en curso.</p>
        </article>
        <article class="erp-grid-panel p-5">
            <p class="label-mono text-secondary mb-2">Recibidos 30d</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo (int) ($summary['orders_received_30d'] ?? 0); ?></p>
            <p class="text-xs text-secondary mt-2">Compras cerradas en el último mes.</p>
        </article>
        <article class="erp-grid-panel p-5">
            <p class="label-mono text-secondary mb-2">Importe abierto</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo number_format((float) ($summary['amount_open'] ?? 0), 2, ',', '.'); ?> €</p>
            <p class="text-xs text-secondary mt-2">Borradores, enviados y parciales.</p>
        </article>
        <article class="erp-grid-panel p-5">
            <p class="label-mono text-secondary mb-2">Almacenes destino</p>
            <p class="text-3xl font-display font-bold text-primary"><?php echo count($warehouses); ?></p>
            <p class="text-xs text-secondary mt-2">Recepciones conectadas con stock ERP.</p>
        </article>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta inline</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo pedido de compra</h3>
                    <p class="text-sm text-secondary mt-2">Pedido vivo con líneas, coste, almacén destino y expectativa de recepción.</p>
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

            <form method="post"
                  action="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_save_purchase_order'); ?>"
                  hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_save_purchase_order'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($baseAdminUrl); ?>"
                  hx-sync="#main-content:replace"
                  x-data="erpPurchaseOrderCreate()"
                  class="space-y-4">
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Cabecera del pedido</h4>
                                    <p class="erp-operation-block__copy">Define proveedor, almacén destino y ventana prevista antes de cargar artículos.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-12">
                                    <span class="label-mono text-[10px] text-secondary">Proveedor *</span>
                                    <select name="supplier_id" required data-core-select data-core-select-placeholder="Selecciona proveedor" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <option value="">Selecciona proveedor</option>
                                        <?php foreach ($suppliers as $supplier): ?>
                                            <option value="<?php echo (int) $supplier['id']; ?>"><?php echo s((string) $supplier['name'] . ' · ' . ($supplier['supplier_code'] ?? '')); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Almacén destino *</span>
                                    <select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <option value="">Selecciona almacén</option>
                                        <?php foreach ($warehouses as $warehouse): ?>
                                            <option value="<?php echo (int) $warehouse['id']; ?>"><?php echo s((string) $warehouse['name'] . ' · ' . ($warehouse['code'] ?? '')); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Estado inicial</span>
                                    <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <?php foreach (erp_purchases_status_options() as $value => $label): ?>
                                            <option value="<?php echo s($value); ?>" <?php echo $value === 'draft' ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Fecha prevista</span>
                                    <input type="text" name="expected_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Recepción prevista" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                </label>
                                <label class="space-y-1 erp-operation-field-span-12">
                                    <span class="label-mono text-[10px] text-secondary">Notas</span>
                                    <textarea name="notes" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Condiciones, urgencia o alcance del pedido"></textarea>
                                </label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">2</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Líneas del pedido</h4>
                                    <p class="erp-operation-block__copy">Añade artículos del catálogo con cantidad, coste y previsión. Cada línea debe leerse como una unidad independiente.</p>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-3 mb-4">
                                <div>
                                    <p class="label-mono text-secondary">Artículos</p>
                                    <p class="text-sm text-secondary">Se pueden añadir o quitar líneas sin salir del alta.</p>
                                </div>
                                <button type="button" @click="addRow()" class="px-4 h-10 rounded-xl border border-secondary/15 bg-white text-primary label-mono text-[10px]">Añadir línea</button>
                            </div>

                            <div class="erp-operation-line-list">
                                <template x-for="(row, index) in rows" :key="row.uid">
                                    <div class="erp-operation-line-card">
                                        <div class="erp-operation-line-card__head">
                                            <div class="erp-operation-line-card__index">
                                                <span class="erp-operation-line-card__badge" x-text="index + 1"></span>
                                                <span>Línea de compra</span>
                                            </div>
                                            <span class="erp-operation-line-card__meta">Producto, cantidad, coste y fecha prevista.</span>
                                        </div>
                                        <div class="erp-purchase-line-card__controls">
                                            <label class="space-y-1">
                                                <span class="label-mono text-[10px] text-secondary">Producto *</span>
                                                <select :name="`product_id[${index}]`" x-model="row.productId" data-core-select data-core-select-placeholder="Producto" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                                    <option value="">Selecciona producto</option>
                                                    <?php foreach ($products as $product): ?>
                                                        <option value="<?php echo (int) $product['id']; ?>"><?php echo s((string) $product['name'] . ' · ' . $product['sku']); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label class="space-y-1">
                                                <span class="label-mono text-[10px] text-secondary">Cantidad *</span>
                                                <input type="number" min="0" step="any" :name="`quantity_ordered[${index}]`" x-model="row.quantity" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                            </label>
                                            <label class="space-y-1">
                                                <span class="label-mono text-[10px] text-secondary">Coste unit.</span>
                                                <input type="number" min="0" step="0.01" :name="`unit_cost[${index}]`" x-model="row.unitCost" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                            </label>
                                            <label class="space-y-1">
                                                <span class="label-mono text-[10px] text-secondary">Prevista</span>
                                                <input type="text" :name="`line_expected_at[${index}]`" x-model="row.expectedAt" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Prevista" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                            </label>
                                            <div class="flex justify-end">
                                                <button type="button" @click="removeRow(index)" class="px-3 h-11 rounded-xl border border-red-200 bg-red-50 text-red-700 label-mono text-[10px]">Quitar</button>
                                            </div>
                                        </div>
                                        <label class="space-y-1">
                                            <span class="label-mono text-[10px] text-secondary">Nota línea</span>
                                            <input type="text" :name="`line_notes[${index}]`" x-model="row.notes" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Referencia proveedor, urgencia o alcance">
                                        </label>
                                    </div>
                                </template>
                            </div>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Compra guiada</h4>
                            <p class="text-sm text-white/72 mt-2">La persona que opera solo debe revisar proveedor, almacén destino y líneas válidas antes de guardar.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Proveedores</p>
                                    <p class="kpi-value"><?php echo count($suppliers); ?></p>
                                </div>
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Almacenes</p>
                                    <p class="kpi-value"><?php echo count($warehouses); ?></p>
                                </div>
                            </div>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Elegir proveedor y almacén destino correctos.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Añadir al menos una línea válida de producto.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Usar notas solo si aportan contexto logístico o comercial.</span></li>
                            </ul>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">
                                Cada línea del pedido puede tener su propia fecha prevista. Si no la necesitas, déjala vacía y usa solo la fecha general del pedido.
                            </div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar pedido</button>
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
        </section>
    <?php endif; ?>

    <?php if ($orderDetail): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Detalle activo</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo s((string) ($orderDetail['order_number'] ?? 'Pedido')); ?></h3>
                    <p class="text-sm text-secondary mt-2">
                        <?php echo s((string) ($orderDetail['supplier_name'] ?? '')); ?> ·
                        <?php echo s((string) ($orderDetail['warehouse_name'] ?? '')); ?> ·
                        <?php echo s(erp_purchases_status_label((string) ($orderDetail['status'] ?? 'draft'))); ?>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <?php if (in_array((string) ($orderDetail['status'] ?? ''), ['sent', 'partial'], true)): ?>
                        <button type="button"
                                hx-get="<?php echo s('router.php?view=erp_log_recepcion_entradas&open_create=receipt&purchase_order_id=' . (int) $orderDetail['id']); ?>"
                                hx-target="#main-content"
                                hx-swap="innerHTML"
                                hx-push-url="<?php echo s('admin.php?view=erp_log_recepcion_entradas&open_create=receipt&purchase_order_id=' . (int) $orderDetail['id']); ?>"
                                class="px-4 h-10 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 label-mono text-[10px]">
                            Generar recepción
                        </button>
                    <?php endif; ?>
                    <?php if (($orderDetail['status'] ?? '') === 'draft'): ?>
                        <form method="post"
                              action="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_update_purchase_order_status'); ?>"
                              hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_update_purchase_order_status'); ?>"
                              hx-target="#main-content"
                              hx-swap="innerHTML"
                              hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=' . (int) $orderDetail['id']); ?>">
                            <input type="hidden" name="order_id" value="<?php echo (int) $orderDetail['id']; ?>">
                            <input type="hidden" name="status" value="sent">
                            <button type="submit" class="px-4 h-10 rounded-xl bg-primary text-white label-mono text-[10px]">Marcar enviado</button>
                        </form>
                    <?php endif; ?>
                    <?php if (in_array((string) ($orderDetail['status'] ?? ''), ['draft', 'sent'], true)): ?>
                        <form method="post"
                              action="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_update_purchase_order_status'); ?>"
                              hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_compras_update_purchase_order_status'); ?>"
                              hx-target="#main-content"
                              hx-swap="innerHTML"
                              hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=' . (int) $orderDetail['id']); ?>">
                            <input type="hidden" name="order_id" value="<?php echo (int) $orderDetail['id']; ?>">
                            <input type="hidden" name="status" value="cancelled">
                            <button type="submit" class="px-4 h-10 rounded-xl border border-red-200 bg-red-50 text-red-700 label-mono text-[10px]">Cancelar</button>
                        </form>
                    <?php endif; ?>
                    <button type="button"
                            hx-get="<?php echo s($baseRouteUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                            class="px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                        Cerrar detalle
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-4 gap-4 mb-5">
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Importe</p>
                    <p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo number_format((float) ($orderDetail['total_amount'] ?? 0), 2, ',', '.'); ?> €</p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Prevista</p>
                    <p class="mt-2 text-sm font-semibold text-primary"><?php echo s((string) ($orderDetail['expected_at'] ?: '-')); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Enviado</p>
                    <p class="mt-2 text-sm font-semibold text-primary"><?php echo s((string) ($orderDetail['ordered_at'] ?: '-')); ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-neutral/40 p-4">
                    <p class="label-mono text-secondary">Recibido</p>
                    <p class="mt-2 text-sm font-semibold text-primary"><?php echo s((string) ($orderDetail['received_at'] ?: '-')); ?></p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="erp-grid-table min-w-[980px]">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Pedido</th>
                            <th>Recibido</th>
                            <th>Estado</th>
                            <th>Coste</th>
                            <th>Prevista</th>
                            <th>Recepción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (($orderDetail['lines'] ?? []) as $line): ?>
                            <?php
                                $remaining = max(0, (float) ($line['quantity_ordered'] ?? 0) - (float) ($line['quantity_received'] ?? 0));
                                $lineStatus = (string) ($line['line_status'] ?? 'pending');
                            ?>
                            <tr>
                                <td>
                                    <div class="space-y-1">
                                        <p class="font-semibold text-primary"><?php echo s((string) ($line['product_name'] ?? '')); ?></p>
                                        <p class="text-xs text-secondary"><?php echo s((string) ($line['sku'] ?? '')); ?></p>
                                    </div>
                                </td>
                                <td><?php echo s(erp_catalog_format_quantity($line['quantity_ordered'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                <td>
                                    <?php echo s(erp_catalog_format_quantity($line['quantity_received'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?>
                                    <?php if ($remaining > 0): ?>
                                        <p class="text-xs text-secondary">Pendiente <?php echo s(erp_catalog_format_quantity($remaining, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="po-chip <?php echo $lineStatus === 'received' ? 'bg-emerald-100 text-emerald-700' : ($lineStatus === 'partial' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-700'); ?>">
                                        <?php echo s(erp_purchases_line_status_label($lineStatus)); ?>
                                    </span>
                                </td>
                                <td><?php echo number_format((float) ($line['unit_cost'] ?? 0), 2, ',', '.'); ?> €</td>
                                <td><?php echo s((string) (($line['expected_at'] ?? '') !== '' ? $line['expected_at'] : '-')); ?></td>
                                <td>
                                    <?php if ($remaining > 0 && !in_array((string) ($orderDetail['status'] ?? ''), ['cancelled', 'received'], true)): ?>
                                        <button type="button"
                                                hx-get="<?php echo s('router.php?view=erp_log_recepcion_entradas&open_create=receipt&purchase_order_id=' . (int) $orderDetail['id']); ?>"
                                                hx-target="#main-content"
                                                hx-swap="innerHTML"
                                                hx-push-url="<?php echo s('admin.php?view=erp_log_recepcion_entradas&open_create=receipt&purchase_order_id=' . (int) $orderDetail['id']); ?>"
                                                class="px-3 h-9 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 label-mono text-[10px]">Registrar albarán</button>
                                    <?php else: ?>
                                        <span class="text-xs text-secondary">Sin pendiente</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-purchase-orders-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-purchase-orders-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="created_desc">Orden: recientes</option>
            <option value="expected_asc">Orden: prevista próxima</option>
            <option value="amount_desc">Orden: importe alto-bajo</option>
            <option value="supplier_asc">Orden: proveedor A-Z</option>
        </select>
        <button type="button" id="erp-purchase-orders-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-purchase-orders-search" type="text" placeholder="Buscar por pedido, proveedor o almacén..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-purchase-orders-filter-status" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Estado: todos</option>
                <?php foreach (erp_purchases_status_options() as $value => $label): ?>
                    <option value="<?php echo s($value); ?>"><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-purchase-orders-filter-supplier" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Proveedor: todos</option>
                <?php foreach ($suppliers as $supplier): ?>
                    <option value="<?php echo s(mb_strtolower((string) $supplier['name'], 'UTF-8')); ?>"><?php echo s((string) $supplier['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-purchase-orders-filter-state" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Recepción: cualquiera</option>
                <option value="pending">Pendientes</option>
                <option value="partial">Parciales</option>
                <option value="received">Recibidos</option>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-purchase-orders-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1080px]">
                <thead>
                    <tr>
                        <th>Pedido</th>
                        <th>Proveedor</th>
                        <th>Almacén</th>
                        <th>Estado</th>
                        <th>Progreso líneas</th>
                        <th>Importe</th>
                        <th>Prevista</th>
                        <th>Recibido</th>
                        <th class="text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody id="erp-purchase-orders-table-body">
                    <?php if ($orders === []): ?>
                        <tr>
                            <td colspan="9" class="erp-grid-empty">Todavía no hay pedidos de compra ERP.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order): ?>
                            <?php
                                $status = (string) ($order['status'] ?? 'draft');
                                $receiptState = 'pending';
                                $lineCount = (int) ($order['lines_count'] ?? 0);
                                $receivedLineCount = (int) ($order['received_lines_count'] ?? 0);
                                $completedLineCount = (int) ($order['completed_lines_count'] ?? 0);
                                if ($receivedLineCount > 0 && $completedLineCount < $lineCount) {
                                    $receiptState = 'partial';
                                } elseif ($lineCount > 0 && $completedLineCount >= $lineCount) {
                                    $receiptState = 'received';
                                }
                            ?>
                            <tr class="erp-grid-row"
                                data-status="<?php echo s($status); ?>"
                                data-supplier="<?php echo s(mb_strtolower((string) ($order['supplier_name'] ?? ''), 'UTF-8')); ?>"
                                data-receipt="<?php echo s($receiptState); ?>"
                                data-created="<?php echo s((string) ($order['created_at'] ?? '')); ?>"
                                data-expected="<?php echo s((string) ($order['expected_at'] ?? '')); ?>"
                                data-amount="<?php echo s((string) ($order['total_amount'] ?? '0')); ?>">
                                <td>
                                    <div class="space-y-1">
                                        <p class="font-semibold text-primary"><?php echo s((string) ($order['order_number'] ?? '')); ?></p>
                                        <p class="text-xs text-secondary"><?php echo (int) ($order['lines_count'] ?? 0); ?> líneas</p>
                                    </div>
                                </td>
                                <td>
                                    <div class="space-y-1">
                                        <p class="font-semibold text-primary"><?php echo s((string) ($order['supplier_name'] ?? '')); ?></p>
                                        <p class="text-xs text-secondary"><?php echo s((string) ($order['supplier_code'] ?? '')); ?></p>
                                    </div>
                                </td>
                                <td><?php echo s((string) ($order['warehouse_name'] ?? '')); ?></td>
                                <td>
                                    <span class="po-chip <?php echo $status === 'received' ? 'bg-emerald-100 text-emerald-700' : ($status === 'partial' ? 'bg-amber-100 text-amber-700' : ($status === 'cancelled' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-700')); ?>">
                                        <?php echo s(erp_purchases_status_label($status)); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php echo $completedLineCount; ?> / <?php echo $lineCount; ?>
                                    <p class="text-xs text-secondary"><?php echo $receivedLineCount; ?> líneas con recepción</p>
                                </td>
                                <td><?php echo number_format((float) ($order['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                                <td><?php echo s((string) (($order['expected_at'] ?? '') !== '' ? $order['expected_at'] : '-')); ?></td>
                                <td><?php echo s((string) (($order['received_at'] ?? '') !== '' ? $order['received_at'] : '-')); ?></td>
                                <td class="text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <?php if (in_array((string) ($order['status'] ?? ''), ['sent', 'partial'], true)): ?>
                                            <button type="button"
                                                    hx-get="<?php echo s('router.php?view=erp_log_recepcion_entradas&open_create=receipt&purchase_order_id=' . (int) $order['id']); ?>"
                                                    hx-target="#main-content"
                                                    hx-swap="innerHTML"
                                                    hx-push-url="<?php echo s('admin.php?view=erp_log_recepcion_entradas&open_create=receipt&purchase_order_id=' . (int) $order['id']); ?>"
                                                    class="inline-flex items-center px-3 h-9 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 label-mono text-[10px]">
                                                Recibir
                                            </button>
                                        <?php endif; ?>
                                        <button type="button"
                                                hx-get="<?php echo s($baseRouteUrl . '&open_detail=' . (int) $order['id']); ?>"
                                                hx-target="#main-content"
                                                hx-swap="innerHTML"
                                                hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=' . (int) $order['id']); ?>"
                                                class="inline-flex items-center px-3 h-9 rounded-lg border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                                            Ver detalle
                                        </button>
                                    </div>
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
function erpPurchaseOrderCreate() {
    return {
        rows: [
            { uid: Date.now(), productId: '', quantity: 1, unitCost: '', expectedAt: '', notes: '' }
        ],
        addRow() {
            this.rows.push({ uid: Date.now() + Math.random(), productId: '', quantity: 1, unitCost: '', expectedAt: '', notes: '' });
            queueMicrotask(() => {
                if (window.CoreSelect && typeof window.CoreSelect.mountAll === 'function') {
                    window.CoreSelect.mountAll(document.getElementById('erp-purchase-orders-view'));
                }
            });
        },
        removeRow(index) {
            if (this.rows.length === 1) {
                this.rows[0] = { uid: Date.now() + Math.random(), productId: '', quantity: 1, unitCost: '', expectedAt: '', notes: '' };
                return;
            }
            this.rows.splice(index, 1);
        }
    };
}

(function () {
    const root = document.getElementById('erp-purchase-orders-view');
    if (!root) return;
    if (window.CoreSelect && typeof window.CoreSelect.mountAll === 'function') {
        window.CoreSelect.mountAll(root);
    }

    const searchInput = root.querySelector('#erp-purchase-orders-search');
    const statusFilter = root.querySelector('#erp-purchase-orders-filter-status');
    const supplierFilter = root.querySelector('#erp-purchase-orders-filter-supplier');
    const receiptFilter = root.querySelector('#erp-purchase-orders-filter-state');
    const sortSelect = root.querySelector('#erp-purchase-orders-sort');
    const rows = () => Array.from(root.querySelectorAll('#erp-purchase-orders-table-body tr[data-status]'));

    const apply = () => {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const status = (statusFilter?.value || '').trim().toLowerCase();
        const supplier = (supplierFilter?.value || '').trim().toLowerCase();
        const receipt = (receiptFilter?.value || '').trim().toLowerCase();
        const body = root.querySelector('#erp-purchase-orders-table-body');
        const activeRows = rows().filter((row) => {
            const text = row.textContent.toLowerCase();
            const ok = (!q || text.includes(q))
                && (!status || (row.dataset.status || '') === status)
                && (!supplier || (row.dataset.supplier || '') === supplier)
                && (!receipt || (row.dataset.receipt || '') === receipt);
            row.style.display = ok ? '' : 'none';
            return ok;
        });

        const sort = sortSelect?.value || 'created_desc';
        const sorted = [...activeRows].sort((a, b) => {
            if (sort === 'expected_asc') {
                return (a.dataset.expected || '9999').localeCompare(b.dataset.expected || '9999');
            }
            if (sort === 'amount_desc') {
                return Number(b.dataset.amount || 0) - Number(a.dataset.amount || 0);
            }
            if (sort === 'supplier_asc') {
                return (a.dataset.supplier || '').localeCompare(b.dataset.supplier || '', 'es');
            }
            return (b.dataset.created || '').localeCompare(a.dataset.created || '');
        });
        sorted.forEach((row) => body.appendChild(row));
    };

    [searchInput, statusFilter, supplierFilter, receiptFilter, sortSelect].forEach((el) => {
        el?.addEventListener('input', apply);
        el?.addEventListener('change', apply);
    });
    root.querySelector('#erp-purchase-orders-reset')?.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        if (statusFilter) statusFilter.value = '';
        if (supplierFilter) supplierFilter.value = '';
        if (receiptFilter) receiptFilter.value = '';
        if (sortSelect) sortSelect.value = 'created_desc';
        apply();
    });
    root.querySelector('#erp-purchase-orders-filter-toggle')?.addEventListener('click', () => {
        root.querySelector('#erp-purchase-orders-filters-panel')?.classList.toggle('hidden');
    });
    apply();
})();
</script>
