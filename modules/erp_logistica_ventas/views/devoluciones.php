<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_envios/lib.php';

erp_sales_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'return'], true);
$openDetailRaw = strtolower(trim((string) ($_GET['open_detail'] ?? '')));
$openDetail = in_array($openDetailRaw, ['1', 'true', 'return'], true);
$detailReturnId = (int) ($_GET['return_id'] ?? 0);
$clientContextId = (int) ($_GET['client_id'] ?? 0);

$returns = [];
$returnableLines = [];
$warehouses = [];
$selectedReturn = null;
$selectedOrder = null;
$selectedOrderShipments = [];
$clientContextName = '';

try {
    $returns = erp_sales_fetch_returns($pdo);
    $returnableLines = erp_sales_fetch_returnable_line_options($pdo);
    $warehouses = erp_warehouse_fetch_options($pdo);
    if ($clientContextId > 0) {
        $returns = array_values(array_filter($returns, static function (array $return) use ($clientContextId): bool {
            return (int) ($return['client_id'] ?? 0) === $clientContextId;
        }));
        $returnableLines = array_values(array_filter($returnableLines, static function (array $line) use ($clientContextId): bool {
            return (int) ($line['client_id'] ?? 0) === $clientContextId;
        }));
        $clientOptions = erp_sales_fetch_client_options($pdo);
        foreach ($clientOptions as $clientRow) {
            if ((int) ($clientRow['id'] ?? 0) === $clientContextId) {
                $clientContextName = (string) ($clientRow['name'] ?? '');
                break;
            }
        }
    }
    if ($openDetail && $detailReturnId > 0) {
        $selectedReturn = erp_sales_fetch_return_detail($pdo, $detailReturnId);
        if ($selectedReturn) {
            $selectedOrder = erp_sales_fetch_order_detail($pdo, (int) ($selectedReturn['order_id'] ?? 0));
            $selectedOrderShipments = erp_sales_fetch_order_shipments($pdo, (int) ($selectedReturn['order_id'] ?? 0));
        } else {
            $actionError = 'No se pudo cargar la devolución solicitada.';
        }
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar las devoluciones.';
}

$heroStyle = "background:linear-gradient(135deg, rgba(84,28,22,.96), rgba(201,111,65,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 36%);";
$baseAdminUrl = 'admin.php?view=erp_log_ventas_devoluciones' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$baseRouteUrl = 'router.php?view=erp_log_ventas_devoluciones' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$statusOptions = erp_sales_return_status_options();
$reasonOptions = erp_sales_return_reason_options();
$receivedCount = 0;
$resolvedCount = 0;
foreach ($returns as $returnRow) {
    $statusKey = (string) ($returnRow['status'] ?? 'requested');
    if ($statusKey === 'received') {
        $receivedCount++;
    } elseif ($statusKey === 'resolved') {
        $resolvedCount++;
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Devoluciones';
    $moduleHeroDescription = 'Gestión operativa de Devoluciones.';
    ob_start();
?>
<button type="button"
                        hx-get="<?php echo s($baseRouteUrl . '&open_create=return'); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl . '&open_create=return'); ?>"
                        class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">
                    Nueva devolución
                </button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<style>
    .erp-grid-card { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148, 163, 184, .10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148, 163, 184, .12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148, 163, 184, .05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-panel { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-panel[hidden] { display: none !important; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-sales-returns-view">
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
                        Contexto filtrado al cliente <?php echo s($clientContextName); ?> para revisar devoluciones, reentrada física y postventa sin ruido del resto.
                    <?php else: ?>
                        Circuito de retorno enlazado con pedidos y reentrada física de stock sobre almacenes del ERP.
                    <?php endif; ?>
                </p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-3 gap-3 min-w-[360px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Casos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($returns); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Recibidas</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $receivedCount; ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Resueltas</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $resolvedCount; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openDetail && $selectedReturn): ?>
        <?php
        $detailAdminUrl = $baseAdminUrl . '&open_detail=return&return_id=' . (int) $selectedReturn['id'];
        $detailRouteUrl = $baseRouteUrl . '&open_detail=return&return_id=' . (int) $selectedReturn['id'];
        ?>
        <section class="erp-grid-panel p-5 md:p-6 space-y-5">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
                <div>
                    <p class="label-mono text-secondary mb-1">Ficha postventa</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo s((string) $selectedReturn['return_number']); ?></h3>
                    <p class="text-sm text-secondary mt-2"><?php echo s((string) (($selectedReturn['order_number'] ?? '') . ' · ' . ($selectedReturn['client_name'] ?? 'Cliente') . ' · ' . ($selectedReturn['warehouse_name'] ?? 'Sin almacén'))); ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="<?php echo s('admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedReturn['order_id']); ?>"
                       hx-get="<?php echo s('router.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedReturn['order_id']); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s('admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedReturn['order_id']); ?>"
                       class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Abrir pedido</a>
                    <button type="button"
                            hx-get="<?php echo s($baseRouteUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                            class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar ficha</button>
                </div>
            </div>

            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Estado</p><p class="mt-2 text-xl font-display font-bold text-primary"><?php echo s(erp_sales_return_status_label((string) ($selectedReturn['status'] ?? 'requested'))); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Motivo</p><p class="mt-2 text-sm font-bold text-primary"><?php echo s(erp_sales_return_reason_label((string) ($selectedReturn['reason_code'] ?? 'general'))); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Líneas</p><p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo count($selectedReturn['lines'] ?? []); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Importe</p><p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo s(number_format((float) ($selectedReturn['total_amount'] ?? 0), 2, ',', '.')); ?> €</p></div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
                <div class="xl:col-span-1 rounded-[1.25rem] border border-secondary/10 bg-slate-50/80 p-4 space-y-4">
                    <div>
                        <p class="label-mono text-secondary mb-1">Gestión inline</p>
                        <h4 class="text-lg font-display font-bold text-primary uppercase">Actualizar devolución</h4>
                    </div>
                    <form method="post"
                          action="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_update_return'); ?>"
                          hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_update_return'); ?>"
                          hx-target="#main-content"
                          hx-swap="innerHTML"
                          hx-push-url="<?php echo s($detailAdminUrl); ?>"
                          hx-sync="#main-content:replace"
                          class="space-y-4">
                        <input type="hidden" name="return_id" value="<?php echo (int) $selectedReturn['id']; ?>">
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Estado</span>
                            <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                <?php foreach ($statusOptions as $key => $label): ?>
                                    <option value="<?php echo s($key); ?>" <?php echo ((string) ($selectedReturn['status'] ?? '') === $key) ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Motivo</span>
                            <select name="reason_code" data-core-select data-core-select-search="false" data-core-select-placeholder="Motivo" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                <?php foreach ($reasonOptions as $key => $label): ?>
                                    <option value="<?php echo s($key); ?>" <?php echo ((string) ($selectedReturn['reason_code'] ?? '') === $key) ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Almacén de retorno</span>
                            <select name="warehouse_id" data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                <?php foreach ($warehouses as $warehouse): ?>
                                    <option value="<?php echo (int) $warehouse['id']; ?>" <?php echo ((int) ($selectedReturn['warehouse_id'] ?? 0) === (int) $warehouse['id']) ? 'selected' : ''; ?>><?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Notas</span>
                            <textarea name="notes" rows="6" class="w-full rounded-[1.25rem] border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Contexto de recepción, inspección o decisión comercial"><?php echo s((string) ($selectedReturn['notes'] ?? '')); ?></textarea>
                        </label>
                        <button type="submit" class="w-full h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar devolución</button>
                    </form>
                </div>

                <div class="xl:col-span-2 space-y-5">
                    <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
                        <div class="px-4 py-4 border-b border-secondary/10">
                            <p class="label-mono text-secondary">Líneas</p>
                            <h4 class="text-lg font-display font-bold text-primary uppercase">Contenido devuelto</h4>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="erp-grid-table min-w-[860px]">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>SKU</th>
                                        <th class="text-right">Devuelto</th>
                                        <th class="text-right">Pedido</th>
                                        <th class="text-right">Expedido</th>
                                        <th class="text-right">Saldo línea</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (($selectedReturn['lines'] ?? []) as $line): ?>
                                        <?php
                                        $orderedQty = (float) ($line['ordered_quantity'] ?? 0);
                                        $returnedQty = (float) ($line['order_line_returned_quantity'] ?? 0);
                                        $remainingQty = max(0, $orderedQty - $returnedQty);
                                        ?>
                                        <tr>
                                            <td><p class="font-bold text-primary"><?php echo s((string) $line['product_name']); ?></p></td>
                                            <td class="text-sm text-secondary"><?php echo s((string) $line['sku']); ?></td>
                                            <td class="text-right font-bold text-primary"><?php echo s(erp_catalog_format_quantity($line['quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity($orderedQty, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity($line['shipped_quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right font-bold <?php echo $remainingQty > 0.00001 ? 'text-amber-600' : 'text-emerald-600'; ?>"><?php echo s(erp_catalog_format_quantity($remainingQty, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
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
                                <?php if ($selectedOrder): ?>
                                    <div class="rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-3">
                                        <p class="font-bold text-primary"><?php echo s((string) ($selectedOrder['order_number'] ?? '')); ?></p>
                                        <p class="text-sm text-secondary mt-1"><?php echo s((string) (($selectedOrder['client_name'] ?? 'Cliente') . ' · ' . erp_sales_status_label((string) ($selectedOrder['status'] ?? 'draft')))); ?></p>
                                        <p class="label-mono text-[10px] text-secondary mt-2"><?php echo s(number_format((float) ($selectedOrder['total_amount'] ?? 0), 2, ',', '.') . ' EUR'); ?></p>
                                    </div>
                                <?php endif; ?>
                                <a href="<?php echo s('admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedReturn['order_id']); ?>"
                                   hx-get="<?php echo s('router.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedReturn['order_id']); ?>"
                                   hx-target="#main-content"
                                   hx-swap="innerHTML"
                                   hx-push-url="<?php echo s('admin.php?view=erp_log_ventas_pedidos&open_detail=order&order_id=' . (int) $selectedReturn['order_id']); ?>"
                                   class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Abrir pedido</a>
                            </div>
                        </section>

                        <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
                            <div class="px-4 py-4 border-b border-secondary/10">
                                <p class="label-mono text-secondary">Logística relacionada</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Expediciones del pedido</h4>
                            </div>
                            <div class="p-4 space-y-3">
                                <?php if ($selectedOrderShipments === []): ?>
                                    <p class="text-sm text-secondary">El pedido todavía no tiene expediciones relacionadas.</p>
                                <?php else: ?>
                                    <?php foreach ($selectedOrderShipments as $shipment): ?>
                                        <div class="rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-3">
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <p class="font-bold text-primary"><?php echo s((string) ($shipment['shipment_number'] ?? '')); ?></p>
                                                    <p class="text-sm text-secondary mt-1"><?php echo s((string) (($shipment['warehouse_name'] ?? 'Sin almacén') . ' · ' . ($shipment['carrier'] ?: 'Sin transportista'))); ?></p>
                                                </div>
                                                <span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_shipping_status_label((string) ($shipment['status'] ?? 'prepared'))); ?></span>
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

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta inline</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nueva devolución</h3>
                    <p class="text-sm text-secondary mt-2">Si marcas la devolución como recibida o resuelta, el stock reentra automáticamente en el almacén seleccionado.</p>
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
                  action="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_save_return'); ?>"
                  hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_save_return'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($baseAdminUrl); ?>"
                  hx-sync="#main-content:replace"
                  class="erp-inline-form-shell space-y-4">
                <div class="erp-inline-form-grid">
                    <label class="space-y-1 erp-inline-form-span-2">
                        <span class="label-mono text-[10px] text-secondary">Línea devolvible *</span>
                        <select name="order_line_id" required data-core-select data-core-select-placeholder="Selecciona línea" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <option value="">Selecciona línea</option>
                            <?php foreach ($returnableLines as $line): ?>
                                <?php $availableQty = max(0, (float) ($line['quantity'] ?? 0) - (float) ($line['returned_quantity'] ?? 0)); ?>
                                <option value="<?php echo (int) $line['id']; ?>">
                                    <?php echo s((string) $line['order_number'] . ' · ' . (string) ($line['client_name'] ?? 'Sin cliente') . ' · ' . (string) $line['product_name'] . ' · disponible ' . erp_catalog_format_quantity($availableQty, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1 erp-inline-form-span-2">
                        <span class="label-mono text-[10px] text-secondary">Almacén de retorno</span>
                        <select name="warehouse_id" data-core-select data-core-select-placeholder="No aplica a servicios" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <option value="">No aplica a servicios</option>
                            <?php foreach ($warehouses as $warehouse): ?>
                                <option value="<?php echo (int) $warehouse['id']; ?>"><?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="text-xs text-secondary">Obligatorio sólo para productos inventariables.</span>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Cantidad *</span>
                        <input type="number" step="any" min="0" name="quantity" value="1" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Estado</span>
                        <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <?php foreach ($statusOptions as $key => $label): ?>
                                <option value="<?php echo s($key); ?>" <?php echo $key === 'received' ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Motivo</span>
                        <select name="reason_code" data-core-select data-core-select-search="false" data-core-select-placeholder="Motivo" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <?php foreach ($reasonOptions as $key => $label): ?>
                                <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1 erp-inline-form-full">
                        <span class="label-mono text-[10px] text-secondary">Notas</span>
                        <textarea name="notes" rows="4" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Qué ha pasado, estado del material y decisión comercial"></textarea>
                    </label>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button"
                            hx-get="<?php echo s($baseRouteUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                            class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                        Cancelar
                    </button>
                    <button type="submit" class="px-5 h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">
                        Registrar devolución
                    </button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-sales-returns-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-sales-returns-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="date_desc">Orden: recientes</option>
            <option value="date_asc">Orden: antiguas</option>
            <option value="total_desc">Orden: importe alto-bajo</option>
            <option value="total_asc">Orden: importe bajo-alto</option>
        </select>
        <button type="button" id="erp-sales-returns-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-sales-returns-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-sales-returns-search" type="text" placeholder="Buscar por devolución, pedido, cliente o notas..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-sales-returns-filter-status" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Estado: todos</option>
                <?php foreach ($statusOptions as $key => $label): ?>
                    <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-sales-returns-filter-reason" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Motivo: todos</option>
                <?php foreach ($reasonOptions as $key => $label): ?>
                    <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-sales-returns-filter-warehouse" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Almacén: todos</option>
                <?php foreach ($warehouses as $warehouse): ?>
                    <option value="<?php echo s(mb_strtolower((string) $warehouse['name'], 'UTF-8')); ?>"><?php echo s((string) $warehouse['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-sales-returns-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-returns-col-toggle="return" checked> Devolución</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-returns-col-toggle="order" checked> Pedido</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-returns-col-toggle="client" checked> Cliente</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-returns-col-toggle="status" checked> Estado</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-returns-col-toggle="warehouse" checked> Almacén</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-returns-col-toggle="total" checked> Importe</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-returns-col-toggle="actions" checked> Gestión</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'erp-sales-returns-columns-panel';
        $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
        include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1100px]">
                <thead>
                    <tr>
                        <th data-erp-sales-returns-col="return">Devolución</th>
                        <th data-erp-sales-returns-col="order">Pedido</th>
                        <th data-erp-sales-returns-col="client">Cliente</th>
                        <th data-erp-sales-returns-col="status">Estado</th>
                        <th data-erp-sales-returns-col="warehouse">Almacén</th>
                        <th class="text-right">Líneas</th>
                        <th data-erp-sales-returns-col="total" class="text-right">Importe</th>
                        <th data-erp-sales-returns-col="actions" class="text-right">Gestión</th>
                    </tr>
                </thead>
                <tbody id="erp-sales-returns-body">
                    <?php if ($returns === []): ?>
                        <tr data-erp-sales-returns-empty-row="1">
                            <td colspan="8" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Todavía no hay devoluciones registradas.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($returns as $return): ?>
                            <?php
                            $statusKey = (string) ($return['status'] ?? 'requested');
                            $reasonKey = (string) ($return['reason_code'] ?? 'general');
                            $clientName = (string) ($return['client_name'] ?? 'Cliente eliminado');
                            $warehouseName = (string) ($return['warehouse_name'] ?? 'Sin almacén');
                            $searchIndex = mb_strtolower(trim(
                                (string) ($return['return_number'] ?? '') . ' ' .
                                (string) ($return['order_number'] ?? '') . ' ' .
                                $clientName . ' ' .
                                (string) ($return['notes'] ?? '')
                            ), 'UTF-8');
                            $createdAt = (string) ($return['created_at'] ?? '');
                            $createdSort = strtotime($createdAt) ?: 0;
                            $totalAmount = (float) ($return['total_amount'] ?? 0);
                            $linesCount = (int) ($return['lines_count'] ?? 0);
                            ?>
                            <tr class="erp-grid-row"
                                data-erp-sales-returns-row="1"
                                data-search="<?php echo s($searchIndex); ?>"
                                data-status="<?php echo s($statusKey); ?>"
                                data-reason="<?php echo s($reasonKey); ?>"
                                data-warehouse="<?php echo s(mb_strtolower($warehouseName, 'UTF-8')); ?>"
                                data-date="<?php echo s((string) $createdSort); ?>"
                                data-total="<?php echo s((string) $totalAmount); ?>">
                                <td data-erp-sales-returns-col="return">
                                    <p class="font-bold text-primary"><?php echo s((string) $return['return_number']); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s($createdAt); ?></p>
                                </td>
                                <td data-erp-sales-returns-col="order">
                                    <p class="font-bold text-primary"><?php echo s((string) ($return['order_number'] ?? '')); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s(erp_sales_return_reason_label($reasonKey)); ?></p>
                                </td>
                                <td data-erp-sales-returns-col="client" class="text-sm text-secondary"><?php echo s($clientName); ?></td>
                                <td data-erp-sales-returns-col="status">
                                    <span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_sales_return_status_label($statusKey)); ?></span>
                                </td>
                                <td data-erp-sales-returns-col="warehouse" class="text-sm text-secondary"><?php echo s($warehouseName); ?></td>
                                <td class="text-right font-bold text-primary"><?php echo $linesCount; ?></td>
                                <td data-erp-sales-returns-col="total" class="text-right font-bold text-primary"><?php echo number_format($totalAmount, 2, ',', '.'); ?> €</td>
                                <td data-erp-sales-returns-col="actions" class="text-right">
                                    <a href="<?php echo s($baseAdminUrl . '&open_detail=return&return_id=' . (int) $return['id']); ?>"
                                       hx-get="<?php echo s($baseRouteUrl . '&open_detail=return&return_id=' . (int) $return['id']); ?>"
                                       hx-target="#main-content"
                                       hx-swap="innerHTML"
                                       hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=return&return_id=' . (int) $return['id']); ?>"
                                       class="inline-flex items-center justify-center px-3 h-9 rounded-lg border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">
                                        Ver ficha
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
        $tableFooterSummary = 'Mostrando 0 de ' . count($returns) . ' devoluciones';
        $tableFooterPerPageControl = '<select id="erp-sales-returns-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select>';
        $tableFooterNav = '<button type="button" id="erp-sales-returns-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-sales-returns-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-sales-returns-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
        $tableFooterClass = 'mt-3 erp-sales-returns-footer';
        include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-sales-returns-view');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-erp-sales-returns-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-sales-returns-empty-row="1"]');
    const body = root.querySelector('#erp-sales-returns-body');
    const search = root.querySelector('#erp-sales-returns-search');
    const status = root.querySelector('#erp-sales-returns-filter-status');
    const reason = root.querySelector('#erp-sales-returns-filter-reason');
    const warehouse = root.querySelector('#erp-sales-returns-filter-warehouse');
    const sort = root.querySelector('#erp-sales-returns-sort');
    const perPage = root.querySelector('#erp-sales-returns-per-page');
    const prev = root.querySelector('#erp-sales-returns-prev');
    const next = root.querySelector('#erp-sales-returns-next');
    const summaryWrap = root.querySelector('.erp-sales-returns-footer .label-mono');
    const pageLabel = root.querySelector('#erp-sales-returns-page-label');
    const reset = root.querySelector('#erp-sales-returns-reset');
    const filtersPanel = root.querySelector('#erp-sales-returns-filters-panel');
    const columnsPanel = root.querySelector('#erp-sales-returns-columns-panel');
    const filterToggle = root.querySelector('#erp-sales-returns-filter-toggle');
    const columnsToggle = root.querySelector('#erp-sales-returns-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-sales-returns-col-toggle]'));
    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-sales-returns-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-sales-returns-col="' + key + '"]').forEach((cell) => {
                cell.classList.toggle('erp-grid-hidden-col', hidden);
            });
        });
    }

    function filteredRows() {
        const searchValue = (search?.value || '').trim().toLowerCase();
        const statusValue = (status?.value || '').trim().toLowerCase();
        const reasonValue = (reason?.value || '').trim().toLowerCase();
        const warehouseValue = (warehouse?.value || '').trim().toLowerCase();

        return rows.filter((row) => {
            if (searchValue && !String(row.dataset.search || '').includes(searchValue)) return false;
            if (statusValue && String(row.dataset.status || '') !== statusValue) return false;
            if (reasonValue && String(row.dataset.reason || '') !== reasonValue) return false;
            if (warehouseValue && String(row.dataset.warehouse || '') !== warehouseValue) return false;
            return true;
        });
    }

    function sortRows(items) {
        const mode = sort?.value || 'date_desc';
        items.sort((a, b) => {
            if (mode === 'date_asc') return parseInt(a.dataset.date || '0', 10) - parseInt(b.dataset.date || '0', 10);
            if (mode === 'total_desc') return parseFloat(b.dataset.total || '0') - parseFloat(a.dataset.total || '0');
            if (mode === 'total_asc') return parseFloat(a.dataset.total || '0') - parseFloat(b.dataset.total || '0');
            return parseInt(b.dataset.date || '0', 10) - parseInt(a.dataset.date || '0', 10);
        });
        return items;
    }

    function render() {
        if (!body) return;
        const ordered = sortRows(filteredRows());
        const pageSize = parseInt(perPage?.value || '25', 10);
        const total = ordered.length;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        if (currentPage > pages) currentPage = pages;
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;
        const visibleSet = new Set(ordered.slice(start, end));

        rows.forEach((row) => {
            row.style.display = visibleSet.has(row) ? '' : 'none';
        });
        ordered.forEach((row) => body.appendChild(row));

        if (emptyRow) emptyRow.style.display = total === 0 ? '' : 'none';
        if (summaryWrap) summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' devoluciones';
        if (pageLabel) pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (status) status.value = '';
        if (reason) reason.value = '';
        if (warehouse) warehouse.value = '';
        if (sort) sort.value = 'date_desc';
        if (perPage) perPage.value = '25';
        colToggles.forEach((toggle) => { toggle.checked = true; });
        currentPage = 1;
        updateColumns();
        render();
    }

    [search, status, reason, warehouse, sort, perPage].forEach((node) => {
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
