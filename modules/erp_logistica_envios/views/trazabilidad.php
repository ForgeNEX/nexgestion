<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_ventas/lib.php';

erp_shipping_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openDetailRaw = strtolower(trim((string) ($_GET['open_detail'] ?? '')));
$openDetail = in_array($openDetailRaw, ['1', 'true', 'shipment'], true);
$detailShipmentId = (int) ($_GET['shipment_id'] ?? 0);
$clientContextId = (int) ($_GET['client_id'] ?? 0);

$shipments = [];
$warehouses = [];
$selectedShipment = null;
$selectedWarranties = [];
$clientContextName = '';
try {
    $shipments = erp_shipping_fetch_shipments($pdo);
    $warehouses = erp_warehouse_fetch_options($pdo);
    if ($clientContextId > 0) {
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
    if ($openDetail && $detailShipmentId > 0) {
        $selectedShipment = erp_shipping_fetch_shipment_detail($pdo, $detailShipmentId);
        if ($selectedShipment) {
            if ($clientContextId > 0 && (int) ($selectedShipment['client_id'] ?? 0) !== $clientContextId) {
                $selectedShipment = null;
                throw new RuntimeException('Expedicion fuera de contexto.');
            }
            $selectedWarranties = erp_shipping_fetch_warranty_cases_for_shipment($pdo, $detailShipmentId);
        } else {
            $actionError = 'No se pudo cargar la expedición solicitada.';
        }
    }
} catch (Throwable $e) {
    $shipments = [];
    if ($actionError === null) {
        $actionError = 'Error al cargar la trazabilidad.';
    }
}

$heroStyle = "background:linear-gradient(135deg, rgba(16,41,62,.96), rgba(41,119,165,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_env_trazabilidad' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$baseRouteUrl = 'router.php?view=erp_log_env_trazabilidad' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Trazabilidad';
    $moduleHeroDescription = 'Gestión operativa de Trazabilidad.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<style>
    .erp-grid-card { background: #fff; border: 1px solid rgba(148,163,184,.12); border-radius: 20px; }
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148,163,184,.10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148,163,184,.12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148,163,184,.05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-shipping-trace-view">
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
                        Contexto filtrado al cliente <?php echo s($clientContextName); ?> para seguir sus expediciones, transportistas y entregas sin mezclar el resto.
                    <?php else: ?>
                        Seguimiento unificado de expediciones, pedido origen, almacén, transportista y momentos clave del ciclo de entrega.
                    <?php endif; ?>
                </p>
            </div>
            <div class="grid grid-cols-3 gap-3 min-w-[360px]">
                <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Expediciones</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($shipments); ?></p></div>
                <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Almacenes</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($warehouses); ?></p></div>
                <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Entregadas</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count(array_filter($shipments, static fn(array $row): bool => (string) ($row['status'] ?? '') === 'delivered')); ?></p></div>
            </div>
        </div>
    </section>

    <?php if ($openDetail && $selectedShipment): ?>
        <?php
        $detailAdminUrl = $baseAdminUrl . '&open_detail=shipment&shipment_id=' . (int) $selectedShipment['id'];
        $detailRouteUrl = $baseRouteUrl . '&open_detail=shipment&shipment_id=' . (int) $selectedShipment['id'];
        $totalUnits = 0.0;
        foreach (($selectedShipment['lines'] ?? []) as $line) {
            $totalUnits += (float) ($line['quantity'] ?? 0);
        }
        ?>
        <section class="erp-grid-card p-5 md:p-6 space-y-5">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
                <div>
                    <p class="label-mono text-secondary mb-1">Ficha logística</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo s((string) $selectedShipment['shipment_number']); ?></h3>
                    <p class="text-sm text-secondary mt-2"><?php echo s((string) (($selectedShipment['order_number'] ?? '') . ' · ' . ($selectedShipment['client_name'] ?? 'Cliente') . ' · ' . ($selectedShipment['warehouse_name'] ?? 'Almacén'))); ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <?php if (($selectedShipment['delivery_note'] ?? null) !== null): ?>
                        <a href="<?php echo s('admin.php?view=erp_log_env_albaranes'); ?>" hx-get="<?php echo s('router.php?view=erp_log_env_albaranes'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=erp_log_env_albaranes" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Ver albarán <?php echo s((string) $selectedShipment['delivery_note']['delivery_note_number']); ?></a>
                    <?php elseif (in_array((string) ($selectedShipment['status'] ?? ''), ['dispatched', 'delivered'], true)): ?>
                        <a href="<?php echo s('admin.php?view=erp_log_env_albaranes'); ?>" hx-get="<?php echo s('router.php?view=erp_log_env_albaranes'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=erp_log_env_albaranes" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Generar albarán</a>
                    <?php endif; ?>
                    <a href="<?php echo s('admin.php?view=erp_log_env_garantias&open_create=warranty&shipment_context=' . (int) $selectedShipment['id']); ?>"
                       hx-get="<?php echo s('router.php?view=erp_log_env_garantias&open_create=warranty&shipment_context=' . (int) $selectedShipment['id']); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s('admin.php?view=erp_log_env_garantias&open_create=warranty&shipment_context=' . (int) $selectedShipment['id']); ?>"
                       class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Abrir garantía</a>
                    <button type="button"
                            hx-get="<?php echo s($baseRouteUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                            class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar ficha</button>
                </div>
            </div>

            <div class="grid grid-cols-2 xl:grid-cols-5 gap-3">
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Estado</p><p class="mt-2 text-xl font-display font-bold text-primary"><?php echo s(erp_shipping_status_label((string) ($selectedShipment['status'] ?? 'prepared'))); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Líneas</p><p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo count($selectedShipment['lines'] ?? []); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Unidades</p><p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo s(number_format($totalUnits, 2, ',', '.')); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Salida</p><p class="mt-2 text-sm font-bold text-primary"><?php echo s((string) (($selectedShipment['shipped_at'] ?? '') !== '' ? $selectedShipment['shipped_at'] : '-')); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Entrega</p><p class="mt-2 text-sm font-bold text-primary"><?php echo s((string) (($selectedShipment['delivered_at'] ?? '') !== '' ? $selectedShipment['delivered_at'] : '-')); ?></p></div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
                <div class="xl:col-span-1 rounded-[1.25rem] border border-secondary/10 bg-slate-50/80 p-4 space-y-4">
                    <div>
                        <p class="label-mono text-secondary mb-1">Gestión inline</p>
                        <h4 class="text-lg font-display font-bold text-primary uppercase">Actualizar expedición</h4>
                    </div>
                    <form method="post"
                          action="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_update_shipment'); ?>"
                          hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_update_shipment'); ?>"
                          hx-target="#main-content"
                          hx-swap="innerHTML"
                          hx-push-url="<?php echo s($detailAdminUrl); ?>"
                          hx-sync="#main-content:replace"
                          class="space-y-4">
                        <input type="hidden" name="shipment_id" value="<?php echo (int) $selectedShipment['id']; ?>">
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Estado</span>
                            <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                <?php foreach (erp_shipping_status_options() as $key => $label): ?>
                                    <option value="<?php echo s($key); ?>" <?php echo ((string) ($selectedShipment['status'] ?? '') === $key) ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Transportista</span>
                            <input type="text" name="carrier" value="<?php echo s((string) ($selectedShipment['carrier'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="SEUR, GLS, DHL">
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Tracking</span>
                            <input type="text" name="tracking_code" value="<?php echo s((string) ($selectedShipment['tracking_code'] ?? '')); ?>" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Código de seguimiento">
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Notas</span>
                            <textarea name="notes" rows="6" class="w-full rounded-[1.25rem] border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Incidencia, packing o confirmación de entrega"><?php echo s((string) ($selectedShipment['notes'] ?? '')); ?></textarea>
                        </label>
                        <button type="submit" class="w-full h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar expedición</button>
                    </form>
                </div>

                <div class="xl:col-span-2 space-y-5">
                    <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
                        <div class="px-4 py-4 border-b border-secondary/10">
                            <p class="label-mono text-secondary">Líneas</p>
                            <h4 class="text-lg font-display font-bold text-primary uppercase">Contenido expedido</h4>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="erp-grid-table min-w-[860px]">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>SKU</th>
                                        <th>Origen</th>
                                        <th class="text-right">Expedido</th>
                                        <th class="text-right">Pedido</th>
                                        <th class="text-right">Devuelto</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (($selectedShipment['lines'] ?? []) as $line): ?>
                                        <tr>
                                            <td><p class="font-bold text-primary"><?php echo s((string) $line['product_name']); ?></p></td>
                                            <td class="text-sm text-secondary"><?php echo s((string) $line['sku']); ?></td>
                                            <td class="text-sm text-secondary"><?php echo s((string) (($line['source_location_code'] ?? '') !== '' ? (($line['source_location_code'] ?? '') . ' · ' . ($line['source_location_name'] ?? '')) : 'Sin pick fijo')); ?></td>
                                            <td class="text-right font-bold text-primary"><?php echo s(erp_catalog_format_quantity($line['quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity($line['ordered_quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity($line['returned_quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                        <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
                            <div class="px-4 py-4 border-b border-secondary/10">
                                <p class="label-mono text-secondary">Origen</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Pedido vinculado</h4>
                            </div>
                            <div class="p-4 space-y-3">
                                <div class="rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-3">
                                    <p class="font-bold text-primary"><?php echo s((string) ($selectedShipment['order_number'] ?? '')); ?></p>
                                    <p class="text-sm text-secondary mt-1"><?php echo s((string) (($selectedShipment['client_name'] ?? 'Cliente') . ' · ' . erp_sales_status_label((string) ($selectedShipment['order_status'] ?? 'draft')))); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-2"><?php echo s(number_format((float) ($selectedShipment['total_amount'] ?? 0), 2, ',', '.') . ' EUR'); ?></p>
                                </div>
                                <a href="<?php echo s('admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedShipment['order_id']); ?>"
                                   hx-get="<?php echo s('router.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedShipment['order_id']); ?>"
                                   hx-target="#main-content"
                                   hx-swap="innerHTML"
                                   hx-push-url="<?php echo s('admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedShipment['order_id']); ?>"
                                   class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Abrir pedido</a>
                            </div>
                        </section>

                        <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
                            <div class="px-4 py-4 border-b border-secondary/10">
                                <p class="label-mono text-secondary">Postventa</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Garantías asociadas</h4>
                            </div>
                            <div class="p-4 space-y-3">
                                <?php if ($selectedWarranties === []): ?>
                                    <p class="text-sm text-secondary">Todavía no hay garantías ligadas a esta expedición.</p>
                                <?php else: ?>
                                    <?php foreach ($selectedWarranties as $warranty): ?>
                                        <div class="rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-3">
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <p class="font-bold text-primary"><?php echo s((string) ($warranty['case_number'] ?? '')); ?></p>
                                                    <p class="text-sm text-secondary mt-1"><?php echo s(erp_shipping_issue_type_label((string) ($warranty['issue_type'] ?? 'general'))); ?></p>
                                                </div>
                                                <span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_shipping_warranty_status_label((string) ($warranty['status'] ?? 'open'))); ?></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </section>
                    </div>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-trace-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-trace-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="recent">Orden: recientes</option>
            <option value="status">Orden: estado</option>
            <option value="client">Orden: cliente A-Z</option>
        </select>
        <button type="button" id="erp-trace-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-trace-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-trace-search" type="text" placeholder="Buscar por expedición, pedido o tracking..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-trace-filter-status" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Estado: todos</option>
                <?php foreach (erp_shipping_status_options() as $key => $label): ?>
                    <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-trace-filter-warehouse" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Almacén: todos</option>
                <?php foreach ($warehouses as $warehouse): ?>
                    <option value="<?php echo s(mb_strtolower((string) $warehouse['name'], 'UTF-8')); ?>"><?php echo s((string) $warehouse['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-trace-filter-carrier" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Transportista: todos</option>
                <?php
                $carriers = [];
                foreach ($shipments as $shipment) {
                    $carrier = trim((string) ($shipment['carrier'] ?? ''));
                    if ($carrier !== '') {
                        $carriers[$carrier] = true;
                    }
                }
                foreach (array_keys($carriers) as $carrier): ?>
                    <option value="<?php echo s(mb_strtolower($carrier, 'UTF-8')); ?>"><?php echo s($carrier); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-trace-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-trace-col-toggle="shipment" checked> Expedición</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-trace-col-toggle="order" checked> Pedido</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-trace-col-toggle="client" checked> Cliente</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-trace-col-toggle="warehouse" checked> Almacén</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-trace-col-toggle="status" checked> Estado</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-trace-col-toggle="tracking" checked> Tracking</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-trace-col-toggle="actions" checked> Gestión</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-trace-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1260px]">
                <thead>
                    <tr>
                        <th data-erp-trace-col="shipment">Expedición</th>
                        <th data-erp-trace-col="order">Pedido</th>
                        <th data-erp-trace-col="client">Cliente</th>
                        <th data-erp-trace-col="warehouse">Almacén</th>
                        <th data-erp-trace-col="status">Estado</th>
                        <th>Transportista</th>
                        <th data-erp-trace-col="tracking">Tracking</th>
                        <th>Salida</th>
                        <th>Entrega</th>
                        <th data-erp-trace-col="actions" class="text-right">Gestión</th>
                    </tr>
                </thead>
                <tbody id="erp-trace-body">
                    <?php if ($shipments === []): ?>
                        <tr data-erp-trace-empty-row="1"><td colspan="10" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Sin expediciones todavía.</p></td></tr>
                    <?php else: ?>
                        <?php foreach ($shipments as $shipment): ?>
                            <?php
                            $clientName = (string) ($shipment['client_name'] ?: 'Cliente');
                            $carrierName = trim((string) ($shipment['carrier'] ?? ''));
                            $searchIndex = mb_strtolower(trim((string) $shipment['shipment_number'] . ' ' . (string) $shipment['order_number'] . ' ' . $clientName . ' ' . (string) ($shipment['tracking_code'] ?? '')), 'UTF-8');
                            ?>
                            <tr class="erp-grid-row" data-erp-trace-row="1" data-search="<?php echo s($searchIndex); ?>" data-status="<?php echo s((string) ($shipment['status'] ?? '')); ?>" data-warehouse="<?php echo s(mb_strtolower((string) ($shipment['warehouse_name'] ?? ''), 'UTF-8')); ?>" data-carrier="<?php echo s(mb_strtolower($carrierName, 'UTF-8')); ?>" data-client="<?php echo s(mb_strtolower($clientName, 'UTF-8')); ?>">
                                <td data-erp-trace-col="shipment"><p class="font-bold text-primary"><?php echo s((string) $shipment['shipment_number']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($shipment['created_at'] ?? '')); ?></p></td>
                                <td data-erp-trace-col="order"><p class="font-bold text-primary"><?php echo s((string) $shipment['order_number']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo number_format((float) ($shipment['total_amount'] ?? 0), 2, ',', '.'); ?> €</p></td>
                                <td data-erp-trace-col="client" class="text-sm text-secondary"><?php echo s($clientName); ?></td>
                                <td data-erp-trace-col="warehouse" class="text-sm text-secondary"><?php echo s((string) (($shipment['warehouse_name'] ?? '') . ' · ' . ($shipment['warehouse_code'] ?? ''))); ?></td>
                                <td data-erp-trace-col="status"><span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_shipping_status_label((string) $shipment['status'])); ?></span></td>
                                <td class="text-sm text-secondary"><?php echo s($carrierName !== '' ? $carrierName : '-'); ?></td>
                                <td data-erp-trace-col="tracking" class="text-sm text-secondary"><?php echo s((string) ($shipment['tracking_code'] ?: '-')); ?></td>
                                <td class="text-sm text-secondary"><?php echo s((string) ($shipment['shipped_at'] ?: '-')); ?></td>
                                <td class="text-sm text-secondary"><?php echo s((string) ($shipment['delivered_at'] ?: '-')); ?></td>
                                <td data-erp-trace-col="actions" class="text-right">
                                    <a href="<?php echo s($baseAdminUrl . '&open_detail=shipment&shipment_id=' . (int) $shipment['id']); ?>"
                                       hx-get="<?php echo s($baseRouteUrl . '&open_detail=shipment&shipment_id=' . (int) $shipment['id']); ?>"
                                       hx-target="#main-content"
                                       hx-swap="innerHTML"
                                       hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=shipment&shipment_id=' . (int) $shipment['id']); ?>"
                                       class="inline-flex items-center justify-center px-3 h-9 rounded-lg border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Ver ficha</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($shipments) . ' expediciones';
    $tableFooterPerPageControl = '<select id="erp-trace-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-trace-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-trace-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-trace-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-trace-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-shipping-trace-view');
    if (!root) return;
    const rows = Array.from(root.querySelectorAll('[data-erp-trace-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-trace-empty-row="1"]');
    const body = root.querySelector('#erp-trace-body');
    const search = root.querySelector('#erp-trace-search');
    const status = root.querySelector('#erp-trace-filter-status');
    const warehouse = root.querySelector('#erp-trace-filter-warehouse');
    const carrier = root.querySelector('#erp-trace-filter-carrier');
    const sort = root.querySelector('#erp-trace-sort');
    const perPage = root.querySelector('#erp-trace-per-page');
    const prev = root.querySelector('#erp-trace-prev');
    const next = root.querySelector('#erp-trace-next');
    const summaryWrap = root.querySelector('.erp-trace-footer .label-mono');
    const pageLabel = root.querySelector('#erp-trace-page-label');
    const reset = root.querySelector('#erp-trace-reset');
    const filtersPanel = root.querySelector('#erp-trace-filters-panel');
    const columnsPanel = root.querySelector('#erp-trace-columns-panel');
    const filterToggle = root.querySelector('#erp-trace-filter-toggle');
    const columnsToggle = root.querySelector('#erp-trace-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-trace-col-toggle]'));
    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-trace-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-trace-col="' + key + '"]').forEach((cell) => {
                cell.classList.toggle('erp-grid-hidden-col', hidden);
            });
        });
    }

    function filteredRows() {
        const q = (search?.value || '').trim().toLowerCase();
        const st = (status?.value || '').trim().toLowerCase();
        const wh = (warehouse?.value || '').trim().toLowerCase();
        const cr = (carrier?.value || '').trim().toLowerCase();
        return rows.filter((row) => {
            if (q && !String(row.dataset.search || '').includes(q)) return false;
            if (st && String(row.dataset.status || '') !== st) return false;
            if (wh && String(row.dataset.warehouse || '') !== wh) return false;
            if (cr && String(row.dataset.carrier || '') !== cr) return false;
            return true;
        });
    }

    function sortRows(items) {
        const mode = sort?.value || 'recent';
        items.sort((a, b) => {
            if (mode === 'status') return String(a.dataset.status || '').localeCompare(String(b.dataset.status || ''), 'es');
            if (mode === 'client') return String(a.dataset.client || '').localeCompare(String(b.dataset.client || ''), 'es');
            return 0;
        });
        return items;
    }

    function render() {
        const ordered = sortRows(filteredRows());
        const pageSize = parseInt(perPage?.value || '25', 10);
        const total = ordered.length;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        if (currentPage > pages) currentPage = pages;
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;
        const visibleSet = new Set(ordered.slice(start, end));
        rows.forEach((row) => { row.style.display = visibleSet.has(row) ? '' : 'none'; });
        ordered.forEach((row) => body.appendChild(row));
        if (emptyRow) emptyRow.style.display = total === 0 ? '' : 'none';
        if (summaryWrap) summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' expediciones';
        if (pageLabel) pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (status) status.value = '';
        if (warehouse) warehouse.value = '';
        if (carrier) carrier.value = '';
        if (sort) sort.value = 'recent';
        if (perPage) perPage.value = '25';
        colToggles.forEach((toggle) => { toggle.checked = true; });
        currentPage = 1;
        updateColumns();
        render();
    }

    [search, status, warehouse, carrier, sort, perPage].forEach((node) => {
        if (!node) return;
        node.addEventListener('input', () => { currentPage = 1; render(); });
        node.addEventListener('change', () => { currentPage = 1; render(); });
    });
    colToggles.forEach((toggle) => toggle.addEventListener('change', updateColumns));
    if (prev) prev.addEventListener('click', () => { currentPage -= 1; render(); });
    if (next) next.addEventListener('click', () => { currentPage += 1; render(); });
    if (reset) reset.addEventListener('click', resetView);
    if (filterToggle && filtersPanel) filterToggle.addEventListener('click', () => filtersPanel.classList.toggle('hidden'));
    if (columnsToggle && columnsPanel) columnsToggle.addEventListener('click', () => columnsPanel.classList.toggle('hidden'));
    updateColumns();
    render();
})();
</script>
