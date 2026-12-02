<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_shipping_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'shipment'], true);
$orderContextId = (int) ($_GET['order_context'] ?? 0);
$clientContextId = (int) ($_GET['client_id'] ?? 0);

$readyOrders = [];
$warehouses = [];
$shipments = [];
$selectedOrder = null;
$clientContextName = '';
try {
    $readyOrders = erp_shipping_fetch_ready_orders($pdo);
    $warehouses = erp_warehouse_fetch_options($pdo);
    $shipments = erp_shipping_fetch_shipments($pdo);
    if ($clientContextId > 0) {
        $readyOrders = array_values(array_filter($readyOrders, static function (array $order) use ($clientContextId): bool {
            return (int) ($order['client_id'] ?? 0) === $clientContextId;
        }));
        $shipments = array_values(array_filter($shipments, static function (array $shipment) use ($clientContextId): bool {
            return (int) ($shipment['client_id'] ?? 0) === $clientContextId;
        }));
        $clientOptions = erp_sales_fetch_client_options($pdo);
        foreach ($clientOptions as $clientRow) {
            if ((int) ($clientRow['id'] ?? 0) === $clientContextId) {
                $clientContextName = (string) ($clientRow['name'] ?? '');
                break;
            }
        }
    }
    if ($orderContextId > 0) {
        $selectedOrder = erp_sales_fetch_order_detail($pdo, $orderContextId);
        if ($selectedOrder && $clientContextId > 0 && (int) ($selectedOrder['client_id'] ?? 0) !== $clientContextId) {
            $selectedOrder = null;
        }
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar expediciones.';
}

$heroStyle = "background:linear-gradient(135deg, rgba(18,42,72,.96), rgba(31,125,163,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_env_procesar' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$baseRouteUrl = 'router.php?view=erp_log_env_procesar' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$statusOptions = erp_shipping_status_options();
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Procesar Envios';
    $moduleHeroDescription = 'Gestión operativa de Procesar Envios.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=shipment'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=shipment'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">
                    Nueva expedición
                </button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<?php require __DIR__ . '/../../../views/partials/erp_operation_form_styles.php'; ?>
<style>
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148,163,184,.10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148,163,184,.12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148,163,184,.05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
    .erp-shipment-line-card__stats { display: grid; gap: .75rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .erp-shipment-line-stat { border-radius: 16px; border: 1px solid rgba(148,163,184,.14); background: rgba(255,255,255,.82); padding: .75rem .85rem; }
    .erp-shipment-line-stat p { margin: 0; }
    .erp-shipment-line-stat .label { font-size: .68rem; text-transform: uppercase; letter-spacing: .08em; color: #64748b; }
    .erp-shipment-line-stat .value { margin-top: .3rem; font-size: 1rem; font-weight: 700; color: #0f172a; }
    .erp-shipment-line-card__controls { display: grid; gap: .875rem; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 960px) {
        .erp-shipment-line-card__stats { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .erp-shipment-line-card__controls { grid-template-columns: minmax(0, 1.2fr) 170px 150px 130px; align-items: end; }
    }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-shipments-view">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">
                    <?php if ($clientContextId > 0 && $clientContextName !== ''): ?>
                        Contexto filtrado al cliente <?php echo s($clientContextName); ?> para preparar salidas solo de su cola logística activa.
                    <?php else: ?>
                        La expedición ya no domina la pantalla: primero ves la cola logística y solo abres la salida cuando realmente vas a preparar una.
                    <?php endif; ?>
                </p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Pendientes</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($readyOrders); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Expediciones</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($shipments); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Salida operativa</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nueva expedición</h3>
                </div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>

            <div class="rounded-[1.25rem] border border-secondary/10 bg-slate-50/80 p-4 mb-5">
                <div class="flex flex-col lg:flex-row lg:items-end gap-4">
                    <div class="flex-1">
                        <p class="label-mono text-[10px] text-secondary mb-1">Contexto del pedido</p>
                        <p class="text-sm text-secondary">La expedición parcial se prepara sobre un pedido concreto. Primero eliges el pedido y luego indicas solo las líneas y cantidades que van a salir ahora.</p>
                    </div>
                    <form method="get" action="<?php echo s($baseRouteUrl); ?>" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=shipment'); ?>" class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_auto] gap-3 lg:min-w-[520px]">
                        <input type="hidden" name="view" value="erp_log_env_procesar">
                        <input type="hidden" name="open_create" value="shipment">
                        <?php if ($clientContextId > 0): ?>
                            <input type="hidden" name="client_id" value="<?php echo (int) $clientContextId; ?>">
                        <?php endif; ?>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Pedido a expedir *</span>
                            <select name="order_context" required data-core-select data-core-select-placeholder="Selecciona pedido" hx-get="<?php echo s($baseRouteUrl . '&open_create=shipment'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=shipment'); ?>" hx-trigger="change" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                <option value="">Selecciona pedido</option>
                                <?php foreach ($readyOrders as $order): ?>
                                    <option value="<?php echo (int) $order['id']; ?>" <?php echo $orderContextId === (int) $order['id'] ? 'selected' : ''; ?>>
                                        <?php echo s((string) $order['order_number'] . ' · ' . ($order['client_name'] ?: 'Cliente') . ' · ' . (int) ($order['pending_lines_count'] ?? 0) . ' líneas pendientes'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="flex items-end">
                            <button type="submit" class="px-4 h-11 rounded-xl border border-secondary/15 bg-white text-primary label-mono text-[10px]">Cargar líneas</button>
                        </div>
                    </form>
                </div>
            </div>

            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_save_shipment'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_save_shipment'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="space-y-4">
                <input type="hidden" name="order_id" value="<?php echo (int) ($selectedOrder['id'] ?? 0); ?>">
                <?php
                $pendingLines = [];
                $locationOptionsByLine = [];
                $locationWarehouseId = (int) ($selectedOrder['warehouse_id'] ?? 0);
                if ($selectedOrder && !empty($selectedOrder['lines'])) {
                    foreach ($selectedOrder['lines'] as $line) {
                        if ((int) ($line['is_stock_managed'] ?? 1) !== 1) {
                            continue;
                        }
                        $remainingQty = max(0, (float) ($line['quantity'] ?? 0) - (float) ($line['shipped_quantity'] ?? 0));
                        if ($remainingQty <= 0.00001) {
                            continue;
                        }
                        $line['remaining_quantity'] = $remainingQty;
                        $pendingLines[] = $line;
                        $locationOptionsByLine[(int) $line['id']] = $locationWarehouseId > 0
                            ? erp_warehouse_fetch_location_stock_options($pdo, $locationWarehouseId, (int) ($line['product_id'] ?? 0))
                            : [];
                    }
                }
                ?>

                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Cabecera de salida</h4>
                                    <p class="erp-operation-block__copy">Confirma el pedido activo, el almacén y los datos de transporte antes de preparar líneas.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <div class="erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Pedido activo</span>
                                    <div class="mt-1 min-h-[56px] rounded-2xl border border-secondary/15 bg-neutral px-4 py-3">
                                        <?php if ($selectedOrder): ?>
                                            <p class="font-display font-bold text-primary uppercase"><?php echo s((string) $selectedOrder['order_number']); ?></p>
                                            <p class="text-sm text-secondary mt-1"><?php echo s((string) (($selectedOrder['client_name'] ?? 'Cliente') . ' · Estado ' . erp_sales_status_label((string) ($selectedOrder['status'] ?? 'draft')))); ?></p>
                                        <?php else: ?>
                                            <p class="text-sm text-secondary">Selecciona un pedido para cargar sus líneas pendientes.</p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Almacén *</span>
                                    <select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <option value="">Selecciona almacén</option>
                                        <?php foreach ($warehouses as $warehouse): ?>
                                            <option value="<?php echo (int) $warehouse['id']; ?>" <?php echo ((int) ($selectedOrder['warehouse_id'] ?? 0) === (int) $warehouse['id']) ? 'selected' : ''; ?>>
                                                <?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Transportista</span>
                                    <input type="text" name="carrier" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="SEUR, GLS, DHL">
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Tracking</span>
                                    <input type="text" name="tracking_code" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Código de seguimiento">
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Estado de salida</span>
                                    <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <?php foreach (['dispatched' => $statusOptions['dispatched'], 'delivered' => $statusOptions['delivered']] as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo $key === 'dispatched' ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-12">
                                    <span class="label-mono text-[10px] text-secondary">Notas</span>
                                    <textarea name="notes" rows="4" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Packing, incidencia o instrucción logística"></textarea>
                                </label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">2</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Líneas a expedir</h4>
                                    <p class="erp-operation-block__copy">Indica solo lo que sale ahora. Cada línea muestra pendiente, pick posible y reserva activa.</p>
                                </div>
                            </div>
                            <?php if ($pendingLines === []): ?>
                                <div class="rounded-2xl border border-dashed border-secondary/20 bg-white px-4 py-5 text-sm text-secondary">
                                    <?php echo $selectedOrder ? 'Este pedido ya no tiene unidades pendientes de expedición.' : 'Selecciona un pedido para cargar sus líneas pendientes.'; ?>
                                </div>
                            <?php else: ?>
                                <div class="erp-operation-line-list">
                                    <?php foreach ($pendingLines as $index => $line): ?>
                                        <?php $lineLocationOptions = $locationOptionsByLine[(int) $line['id']] ?? []; ?>
                                        <div class="erp-operation-line-card">
                                            <input type="hidden" name="order_line_id[]" value="<?php echo (int) $line['id']; ?>">
                                            <div class="erp-operation-line-card__head">
                                                <div class="erp-operation-line-card__index">
                                                    <span class="erp-operation-line-card__badge"><?php echo $index + 1; ?></span>
                                                    <span><?php echo s((string) $line['product_name']); ?></span>
                                                </div>
                                                <span class="erp-operation-line-card__meta"><?php echo s((string) $line['sku']); ?></span>
                                            </div>
                                            <div class="erp-shipment-line-card__stats">
                                                <div class="erp-shipment-line-stat"><p class="label">Pedidas</p><p class="value"><?php echo s(erp_catalog_format_quantity($line['quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p></div>
                                                <div class="erp-shipment-line-stat"><p class="label">Expedidas</p><p class="value"><?php echo s(erp_catalog_format_quantity($line['shipped_quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p></div>
                                                <div class="erp-shipment-line-stat"><p class="label">Pendiente</p><p class="value"><?php echo s(erp_catalog_format_quantity($line['remaining_quantity'], (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p></div>
                                                <div class="erp-shipment-line-stat"><p class="label">Reserva</p><p class="value"><?php echo s(erp_catalog_format_quantity($line['reserved_quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></p></div>
                                            </div>
                                            <div class="erp-shipment-line-card__controls">
                                                <div class="space-y-1">
                                                    <span class="label-mono text-[10px] text-secondary">Origen picking</span>
                                                    <select name="source_location_id[]" data-core-select data-core-select-search="false" data-core-select-placeholder="Sin pick fijo" class="w-full rounded-xl border border-secondary/15 bg-white px-3 py-3 text-sm outline-hidden focus:border-tertiary">
                                                        <option value="">Sin pick fijo</option>
                                                        <?php foreach ($lineLocationOptions as $location): ?>
                                                            <option value="<?php echo (int) $location['location_id']; ?>">
                                                                <?php echo s((string) $location['location_code'] . ' · ' . erp_catalog_format_quantity($location['quantity'] ?? 0, (int) ($location['quantity_precision'] ?? 2), (string) ($location['unit_symbol'] ?? ''))); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <label class="space-y-1">
                                                    <span class="label-mono text-[10px] text-secondary">Expedir ahora</span>
                                                    <input type="number" name="ship_quantity[]" min="0" max="<?php echo s((string) $line['remaining_quantity']); ?>" step="any" value="<?php echo $index === 0 ? s((string) $line['remaining_quantity']) : '0'; ?>" class="w-full h-11 rounded-xl border border-secondary/15 bg-white px-3 text-sm outline-hidden focus:border-tertiary">
                                                </label>
                                                <div class="space-y-1">
                                                    <span class="label-mono text-[10px] text-secondary">Regla</span>
                                                    <div class="h-11 rounded-xl border border-secondary/10 bg-neutral px-3 flex items-center text-sm text-secondary">Solo cantidades &gt; 0</div>
                                                </div>
                                                <div class="space-y-1">
                                                    <span class="label-mono text-[10px] text-secondary">Estado</span>
                                                    <div class="h-11 rounded-xl border border-secondary/10 bg-neutral px-3 flex items-center font-bold text-primary">Parcial permitido</div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Expedición guiada</h4>
                            <p class="text-sm text-white/72 mt-2">La persona que opera solo debe revisar pedido activo, almacén de salida y cantidades realmente expedidas.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Pendientes</p>
                                    <p class="kpi-value"><?php echo count($pendingLines); ?></p>
                                </div>
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Expediciones</p>
                                    <p class="kpi-value"><?php echo count($shipments); ?></p>
                                </div>
                            </div>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Elegir el pedido correcto antes de preparar líneas.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Usar cantidades positivas solo en lo que sale ahora.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Añadir tracking o notas solo si ayudan al seguimiento real.</span></li>
                            </ul>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">
                                Una expedición puede ser parcial. No hace falta vaciar todo el pedido si todavía quedan unidades pendientes.
                            </div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" <?php echo $pendingLines === [] ? 'disabled' : ''; ?> class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight disabled:opacity-40 disabled:pointer-events-none">Crear expedición</button>
                                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-shipments-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-shipments-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="recent">Orden: recientes</option>
            <option value="status">Orden: estado</option>
            <option value="client">Orden: cliente A-Z</option>
        </select>
        <button type="button" id="erp-shipments-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-shipments-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-shipments-search" type="text" placeholder="Buscar por expedición, pedido o tracking..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-shipments-filter-status" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Estado: todos</option>
                <?php foreach ($statusOptions as $key => $label): ?>
                    <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-shipments-filter-warehouse" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Almacén: todos</option>
                <?php foreach ($warehouses as $warehouse): ?>
                    <option value="<?php echo s(mb_strtolower((string) $warehouse['name'], 'UTF-8')); ?>"><?php echo s((string) $warehouse['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-shipments-filter-carrier" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Transportista: todos</option>
                <?php
                $carriers = [];
                foreach ($shipments as $shipment) {
                    $carrier = trim((string) ($shipment['carrier'] ?? ''));
                    if ($carrier !== '') $carriers[$carrier] = true;
                }
                foreach (array_keys($carriers) as $carrier): ?>
                    <option value="<?php echo s(mb_strtolower($carrier, 'UTF-8')); ?>"><?php echo s($carrier); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-shipments-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-shipments-col-toggle="shipment" checked> Expedición</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-shipments-col-toggle="order" checked> Pedido</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-shipments-col-toggle="warehouse" checked> Almacén</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-shipments-col-toggle="status" checked> Estado</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-shipments-col-toggle="tracking" checked> Tracking</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-shipments-col-toggle="lines" checked> Líneas</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-shipments-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1020px]">
                <thead>
                    <tr>
                        <th data-erp-shipments-col="shipment">Expedición</th>
                        <th data-erp-shipments-col="order">Pedido</th>
                        <th data-erp-shipments-col="warehouse">Almacén</th>
                        <th data-erp-shipments-col="status">Estado</th>
                        <th data-erp-shipments-col="tracking">Tracking</th>
                        <th data-erp-shipments-col="lines" class="text-center">Líneas</th>
                    </tr>
                </thead>
                <tbody id="erp-shipments-body">
                    <?php if ($shipments === []): ?>
                        <tr data-erp-shipments-empty-row="1"><td colspan="6" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay expediciones registradas.</p></td></tr>
                    <?php else: ?>
                        <?php foreach ($shipments as $shipment): ?>
                            <?php
                            $clientName = (string) ($shipment['client_name'] ?? 'Cliente');
                            $carrierName = trim((string) ($shipment['carrier'] ?? ''));
                            $searchIndex = mb_strtolower(trim((string) $shipment['shipment_number'] . ' ' . (string) $shipment['order_number'] . ' ' . $clientName . ' ' . (string) ($shipment['tracking_code'] ?? '')), 'UTF-8');
                            ?>
                            <tr class="erp-grid-row" data-erp-shipments-row="1" data-search="<?php echo s($searchIndex); ?>" data-status="<?php echo s((string) ($shipment['status'] ?? 'draft')); ?>" data-warehouse="<?php echo s(mb_strtolower((string) ($shipment['warehouse_name'] ?? ''), 'UTF-8')); ?>" data-carrier="<?php echo s(mb_strtolower($carrierName, 'UTF-8')); ?>" data-client="<?php echo s(mb_strtolower($clientName, 'UTF-8')); ?>">
                                <td data-erp-shipments-col="shipment">
                                    <p class="font-bold text-primary"><?php echo s((string) $shipment['shipment_number']); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s($carrierName !== '' ? $carrierName : 'Sin transportista'); ?></p>
                                </td>
                                <td data-erp-shipments-col="order">
                                    <p class="font-bold text-primary"><?php echo s((string) $shipment['order_number']); ?></p>
                                    <p class="text-sm text-secondary mt-1"><?php echo s($clientName); ?></p>
                                </td>
                                <td data-erp-shipments-col="warehouse" class="text-sm text-secondary"><?php echo s((string) $shipment['warehouse_name'] . ' · ' . $shipment['warehouse_code']); ?></td>
                                <td data-erp-shipments-col="status"><span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_shipping_status_label((string) $shipment['status'])); ?></span></td>
                                <td data-erp-shipments-col="tracking" class="text-sm text-secondary"><?php echo s((string) ($shipment['tracking_code'] ?: '-')); ?></td>
                                <td data-erp-shipments-col="lines" class="text-center font-bold text-primary"><?php echo (int) ($shipment['lines_count'] ?? 0); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($shipments) . ' expediciones';
    $tableFooterPerPageControl = '<select id="erp-shipments-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-shipments-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-shipments-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-shipments-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-shipments-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-shipments-view');
    if (!root) return;
    const rows = Array.from(root.querySelectorAll('[data-erp-shipments-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-shipments-empty-row="1"]');
    const body = root.querySelector('#erp-shipments-body');
    const search = root.querySelector('#erp-shipments-search');
    const status = root.querySelector('#erp-shipments-filter-status');
    const warehouse = root.querySelector('#erp-shipments-filter-warehouse');
    const carrier = root.querySelector('#erp-shipments-filter-carrier');
    const sort = root.querySelector('#erp-shipments-sort');
    const perPage = root.querySelector('#erp-shipments-per-page');
    const prev = root.querySelector('#erp-shipments-prev');
    const next = root.querySelector('#erp-shipments-next');
    const summaryWrap = root.querySelector('.erp-shipments-footer .label-mono');
    const pageLabel = root.querySelector('#erp-shipments-page-label');
    const reset = root.querySelector('#erp-shipments-reset');
    const filtersPanel = root.querySelector('#erp-shipments-filters-panel');
    const columnsPanel = root.querySelector('#erp-shipments-columns-panel');
    const filterToggle = root.querySelector('#erp-shipments-filter-toggle');
    const columnsToggle = root.querySelector('#erp-shipments-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-shipments-col-toggle]'));
    let currentPage = 1;
    function updateColumns(){ colToggles.forEach((t)=>{ const k=t.getAttribute('data-erp-shipments-col-toggle'); const hidden=!t.checked; root.querySelectorAll('[data-erp-shipments-col="'+k+'"]').forEach((c)=>c.classList.toggle('erp-grid-hidden-col', hidden)); });}
    function filteredRows(){ const q=(search?.value||'').trim().toLowerCase(); const st=(status?.value||'').trim().toLowerCase(); const wh=(warehouse?.value||'').trim().toLowerCase(); const cr=(carrier?.value||'').trim().toLowerCase(); return rows.filter((r)=>{ if(q && !String(r.dataset.search||'').includes(q)) return false; if(st && String(r.dataset.status||'')!==st) return false; if(wh && String(r.dataset.warehouse||'')!==wh) return false; if(cr && String(r.dataset.carrier||'')!==cr) return false; return true; });}
    function sortRows(items){ const mode=sort?.value||'recent'; items.sort((a,b)=>{ if(mode==='status') return String(a.dataset.status||'').localeCompare(String(b.dataset.status||''),'es'); if(mode==='client') return String(a.dataset.client||'').localeCompare(String(b.dataset.client||''),'es'); return 0; }); return items; }
    function render(){ const ordered=sortRows(filteredRows()); const pageSize=parseInt(perPage?.value||'25',10); const total=ordered.length; const pages=Math.max(1, Math.ceil(total/pageSize)); if(currentPage>pages) currentPage=pages; const start=(currentPage-1)*pageSize; const end=start+pageSize; const visibleSet=new Set(ordered.slice(start,end)); rows.forEach((r)=>{ r.style.display=visibleSet.has(r)?'':'none'; }); ordered.forEach((r)=>body.appendChild(r)); if(emptyRow) emptyRow.style.display=total===0?'':'none'; if(summaryWrap) summaryWrap.textContent='Mostrando '+(total===0?0:start+1)+'-'+Math.min(end,total)+' de '+total+' expediciones'; if(pageLabel) pageLabel.textContent='Página '+currentPage+'/'+pages; if(prev) prev.disabled=currentPage<=1; if(next) next.disabled=currentPage>=pages; }
    function resetView(){ if(search) search.value=''; if(status) status.value=''; if(warehouse) warehouse.value=''; if(carrier) carrier.value=''; if(sort) sort.value='recent'; if(perPage) perPage.value='25'; colToggles.forEach((t)=>t.checked=true); currentPage=1; updateColumns(); render(); }
    [search,status,warehouse,carrier,sort,perPage].forEach((n)=>{ if(!n) return; n.addEventListener('input', ()=>{ currentPage=1; render(); }); n.addEventListener('change', ()=>{ currentPage=1; render(); }); });
    colToggles.forEach((t)=>t.addEventListener('change', updateColumns));
    if(prev) prev.addEventListener('click', ()=>{ currentPage-=1; render(); });
    if(next) next.addEventListener('click', ()=>{ currentPage+=1; render(); });
    if(reset) reset.addEventListener('click', resetView);
    if(filterToggle && filtersPanel) filterToggle.addEventListener('click', ()=>filtersPanel.classList.toggle('hidden'));
    if(columnsToggle && columnsPanel) columnsToggle.addEventListener('click', ()=>columnsPanel.classList.toggle('hidden'));
    updateColumns(); render();
})();
</script>
