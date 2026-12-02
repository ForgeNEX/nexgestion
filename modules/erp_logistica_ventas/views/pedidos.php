<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_catalogo/lib.php';
require_once __DIR__ . '/../../erp_logistica_almacenes/lib.php';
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
$openCreate = in_array($openCreateRaw, ['1', 'true', 'order'], true);
$openDetailRaw = strtolower(trim((string) ($_GET['open_detail'] ?? '')));
$openDetail = in_array($openDetailRaw, ['1', 'true', 'order'], true);
$detailOrderId = (int) ($_GET['order_id'] ?? 0);
$clientContextId = (int) ($_GET['client_id'] ?? 0);

$orders = [];
$clients = [];
$products = [];
$warehouses = [];
$selectedOrder = null;
$selectedOrderBudgetLink = null;
$selectedOrderShipments = [];
$selectedOrderReturns = [];
$clientContextName = '';

try {
    $orders = erp_sales_fetch_orders($pdo);
    $clients = erp_sales_fetch_client_options($pdo);
    $products = erp_catalog_fetch_product_options($pdo);
    $warehouses = erp_warehouse_fetch_options($pdo);
    if ($clientContextId > 0) {
        $orders = array_values(array_filter($orders, static function (array $order) use ($clientContextId): bool {
            return (int) ($order['client_id'] ?? 0) === $clientContextId;
        }));
        foreach ($clients as $clientRow) {
            if ((int) ($clientRow['id'] ?? 0) === $clientContextId) {
                $clientContextName = (string) ($clientRow['name'] ?? '');
                break;
            }
        }
    }
    if ($openDetail && $detailOrderId > 0) {
        $selectedOrder = erp_sales_fetch_order_detail($pdo, $detailOrderId);
        if ($selectedOrder) {
            $selectedOrderShipments = erp_sales_fetch_order_shipments($pdo, $detailOrderId);
            $selectedOrderReturns = erp_sales_fetch_order_returns($pdo, $detailOrderId);
            $selectedOrderBudgetLink = erp_sales_fetch_commercial_link($pdo, $detailOrderId, 'budget');
        } else {
            $actionError = 'No se pudo cargar el pedido solicitado.';
        }
    }
} catch (Throwable $e) {
    $actionError = 'Error al cargar los pedidos de venta.';
}

$heroStyle = "background:linear-gradient(135deg, rgba(47,18,62,.96), rgba(175,72,97,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_ventas_pedidos' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$baseRouteUrl = 'router.php?view=erp_log_ventas_pedidos' . ($clientContextId > 0 ? '&client_id=' . $clientContextId : '');
$statusOptions = erp_sales_status_options();
$statusCounts = [];
foreach ($orders as $orderRow) {
    $key = (string) ($orderRow['status'] ?? 'draft');
    $statusCounts[$key] = ($statusCounts[$key] ?? 0) + 1;
}
$confirmedCount = (int) ($statusCounts['confirmed'] ?? 0) + (int) ($statusCounts['prepared'] ?? 0);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Pedidos de Venta';
    $moduleHeroDescription = 'Gestión operativa de Pedidos de Venta.';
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
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-sales-view">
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
                        Contexto filtrado al cliente <?php echo s($clientContextName); ?>, con acceso directo a su operativa ERP y alta inline cuando hace falta.
                    <?php else: ?>
                        Lista operativa de pedidos enlazada a clientes CRM y catálogo, con alta inline solo cuando hace falta.
                    <?php endif; ?>
                </p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Pedidos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($orders); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Preparados</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $confirmedCount; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openDetail && $selectedOrder): ?>
        <?php
        $detailAdminUrl = $baseAdminUrl . '&open_detail=order&order_id=' . (int) $selectedOrder['id'];
        $detailRouteUrl = $baseRouteUrl . '&open_detail=order&order_id=' . (int) $selectedOrder['id'];
        $canCreateCoreBudget = true;
        if (isset($gestor_modulos) && $gestor_modulos instanceof \App\Modulos\GestorModulos) {
            $canCreateCoreBudget = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id ?? null);
        }
        ?>
        <section class="erp-grid-panel p-5 md:p-6 space-y-5">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
                <div>
                    <p class="label-mono text-secondary mb-1">Ficha operativa</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo s((string) $selectedOrder['order_number']); ?></h3>
                    <p class="text-sm text-secondary mt-2"><?php echo s((string) (($selectedOrder['client_name'] ?? 'Cliente') . ' · ' . erp_sales_status_label((string) ($selectedOrder['status'] ?? 'draft')) . ' · ' . ($selectedOrder['warehouse_name'] ?: 'Sin almacén asignado'))); ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <?php if ($selectedOrderBudgetLink): ?>
                        <a href="admin.php?view=propuestas_presupuestos"
                           hx-get="router.php?view=propuestas_presupuestos"
                           hx-target="#main-content"
                           hx-swap="innerHTML"
                           hx-push-url="admin.php?view=propuestas_presupuestos"
                           class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-emerald-500/30 bg-emerald-50 text-emerald-700 label-mono text-[10px]">Ver presupuesto #<?php echo (int) $selectedOrderBudgetLink['document_id']; ?></a>
                    <?php elseif ($canCreateCoreBudget): ?>
                        <form method="post"
                              action="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_create_core_budget'); ?>"
                              hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_create_core_budget'); ?>"
                              hx-target="#main-content"
                              hx-swap="innerHTML"
                              hx-push-url="<?php echo s($detailAdminUrl); ?>"
                              hx-sync="#main-content:replace"
                              hx-confirm="Se creará un presupuesto borrador en Finanzas. El pedido seguirá siendo operativo y no se emitirá ninguna factura.">
                            <input type="hidden" name="order_id" value="<?php echo (int) $selectedOrder['id']; ?>">
                            <button type="submit" class="inline-flex items-center justify-center px-4 h-10 rounded-xl bg-emerald-600 text-white label-mono text-[10px]">Crear presupuesto</button>
                        </form>
                    <?php endif; ?>
                    <a href="<?php echo s('admin.php?view=erp_log_env_procesar&open_create=shipment&order_context=' . (int) $selectedOrder['id']); ?>"
                       hx-get="<?php echo s('router.php?view=erp_log_env_procesar&open_create=shipment&order_context=' . (int) $selectedOrder['id']); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s('admin.php?view=erp_log_env_procesar&open_create=shipment&order_context=' . (int) $selectedOrder['id']); ?>"
                       class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Ir a envíos</a>
                    <button type="button"
                            hx-get="<?php echo s($baseRouteUrl); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl); ?>"
                            class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar ficha</button>
                </div>
            </div>

            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Líneas</p><p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo count($selectedOrder['lines'] ?? []); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Estado</p><p class="mt-2 text-lg font-display font-bold text-primary"><?php echo s(erp_sales_status_label((string) ($selectedOrder['status'] ?? 'draft'))); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Almacén</p><p class="mt-2 text-lg font-display font-bold text-primary"><?php echo s((string) ($selectedOrder['warehouse_name'] ?: 'Sin asignar')); ?></p></div>
                <div class="rounded-2xl border border-secondary/10 bg-slate-50/80 px-4 py-4"><p class="label-mono text-secondary">Importe</p><p class="mt-2 text-2xl font-display font-bold text-primary"><?php echo s(number_format((float) ($selectedOrder['total_amount'] ?? 0), 2, ',', '.')); ?> €</p></div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
                <div class="xl:col-span-1 rounded-[1.25rem] border border-secondary/10 bg-slate-50/80 p-4 space-y-4">
                    <div class="rounded-2xl border border-emerald-500/20 bg-emerald-50/70 px-4 py-3">
                        <p class="label-mono text-[10px] text-emerald-700">Finanzas core</p>
                        <p class="mt-1 text-sm text-emerald-900"><?php echo $selectedOrderBudgetLink ? 'El presupuesto ya pertenece a Finanzas; ERP conserva solo el enlace operativo.' : 'Este pedido puede crear un presupuesto borrador. Facturas y rectificaciones se emiten exclusivamente desde Finanzas.'; ?></p>
                    </div>
                    <div>
                        <p class="label-mono text-secondary mb-1">Gestión inline</p>
                        <h4 class="text-lg font-display font-bold text-primary uppercase">Editar control del pedido</h4>
                    </div>
                    <form method="post"
                          action="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_update_order'); ?>"
                          hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_update_order'); ?>"
                          hx-target="#main-content"
                          hx-swap="innerHTML"
                          hx-push-url="<?php echo s($detailAdminUrl); ?>"
                          hx-sync="#main-content:replace"
                          class="space-y-4">
                        <input type="hidden" name="order_id" value="<?php echo (int) $selectedOrder['id']; ?>">
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Estado</span>
                            <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                <?php foreach ($statusOptions as $key => $label): ?>
                                    <option value="<?php echo s($key); ?>" <?php echo ((string) $selectedOrder['status'] === $key) ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Almacén de control</span>
                            <select name="warehouse_id" data-core-select data-core-select-placeholder="Sin almacén asignado" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                <option value="">Sin almacén asignado</option>
                                <?php foreach ($warehouses as $warehouse): ?>
                                    <option value="<?php echo (int) $warehouse['id']; ?>" <?php echo ((int) ($selectedOrder['warehouse_id'] ?? 0) === (int) $warehouse['id']) ? 'selected' : ''; ?>><?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="label-mono text-[10px] text-secondary">Notas internas</span>
                            <textarea name="notes" rows="6" class="w-full rounded-[1.25rem] border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Seguimiento comercial, pactos o incidencias"><?php echo s((string) ($selectedOrder['notes'] ?? '')); ?></textarea>
                        </label>
                        <button type="submit" class="w-full h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar cambios</button>
                    </form>
                </div>

                <div class="xl:col-span-2 space-y-5">
                    <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
                        <div class="px-4 py-4 border-b border-secondary/10">
                            <p class="label-mono text-secondary">Composición</p>
                            <h4 class="text-lg font-display font-bold text-primary uppercase">Líneas del pedido</h4>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="erp-grid-table min-w-[920px]">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>SKU</th>
                                        <th class="text-right">Pedidas</th>
                                        <th class="text-right">Reservadas</th>
                                        <th class="text-right">Expedidas</th>
                                        <th class="text-right">Pendientes</th>
                                        <th class="text-right">Devueltas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (($selectedOrder['lines'] ?? []) as $line): ?>
                                        <?php
                                        $isStockManaged = (int) ($line['is_stock_managed'] ?? 1) === 1;
                                        $pendingQty = $isStockManaged
                                            ? max(0, (float) ($line['quantity'] ?? 0) - (float) ($line['shipped_quantity'] ?? 0))
                                            : 0.0;
                                        ?>
                                        <tr>
                                            <td><p class="font-bold text-primary"><?php echo s((string) $line['product_name']); ?></p></td>
                                            <td class="text-sm text-secondary"><?php echo s((string) $line['sku']); ?></td>
                                            <td class="text-right font-bold text-primary"><?php echo s(erp_catalog_format_quantity($line['quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity($line['reserved_quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right text-secondary"><?php echo s(erp_catalog_format_quantity($line['shipped_quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))); ?></td>
                                            <td class="text-right font-bold <?php echo $pendingQty > 0.00001 ? 'text-amber-600' : 'text-emerald-600'; ?>"><?php echo $isStockManaged ? s(erp_catalog_format_quantity($pendingQty, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))) : 'No aplica'; ?></td>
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
                                <p class="label-mono text-secondary">Logística</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Expediciones</h4>
                            </div>
                            <div class="p-4 space-y-3">
                                <?php if ($selectedOrderShipments === []): ?>
                                    <p class="text-sm text-secondary">Todavía no hay expediciones para este pedido.</p>
                                <?php else: ?>
                                    <?php foreach ($selectedOrderShipments as $shipment): ?>
                                        <div class="rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-3">
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <p class="font-bold text-primary"><?php echo s((string) $shipment['shipment_number']); ?></p>
                                                    <p class="text-sm text-secondary mt-1"><?php echo s((string) (($shipment['warehouse_name'] ?: 'Sin almacén') . ' · ' . ($shipment['carrier'] ?: 'Sin transportista'))); ?></p>
                                                </div>
                                                <span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_shipping_status_label((string) ($shipment['status'] ?? 'prepared'))); ?></span>
                                            </div>
                                            <p class="label-mono text-[10px] text-secondary mt-2"><?php echo s((string) ('Líneas: ' . (int) ($shipment['lines_count'] ?? 0) . ' · Tracking: ' . (($shipment['tracking_code'] ?? '') !== '' ? $shipment['tracking_code'] : '-'))); ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </section>

                        <section class="rounded-[1.25rem] border border-secondary/10 bg-white overflow-hidden">
                            <div class="px-4 py-4 border-b border-secondary/10">
                                <p class="label-mono text-secondary">Postventa</p>
                                <h4 class="text-lg font-display font-bold text-primary uppercase">Devoluciones</h4>
                            </div>
                            <div class="p-4 space-y-3">
                                <?php if ($selectedOrderReturns === []): ?>
                                    <p class="text-sm text-secondary">Todavía no hay devoluciones para este pedido.</p>
                                <?php else: ?>
                                    <?php foreach ($selectedOrderReturns as $returnRow): ?>
                                        <div class="rounded-2xl border border-secondary/10 bg-slate-50/70 px-4 py-3">
                                            <div class="flex items-start justify-between gap-3">
                                                <div>
                                                    <p class="font-bold text-primary"><?php echo s((string) $returnRow['return_number']); ?></p>
                                                    <p class="text-sm text-secondary mt-1"><?php echo s((string) (($returnRow['warehouse_name'] ?: 'Sin almacén') . ' · ' . erp_sales_return_reason_label((string) ($returnRow['reason_code'] ?? 'general')))); ?></p>
                                                </div>
                                                <span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_sales_return_status_label((string) ($returnRow['status'] ?? 'requested'))); ?></span>
                                            </div>
                                            <p class="label-mono text-[10px] text-secondary mt-2"><?php echo s((string) ('Líneas: ' . (int) ($returnRow['lines_count'] ?? 0) . ' · Importe: ' . number_format((float) ($returnRow['total_amount'] ?? 0), 2, ',', '.') . ' EUR')); ?></p>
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
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo pedido</h3>
                    <p class="text-sm text-secondary mt-2">La carga se abre sobre demanda para mantener la vista comercial limpia.</p>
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
                  action="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_save_order'); ?>"
                  hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_ventas_save_order'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($baseAdminUrl); ?>"
                  hx-sync="#main-content:replace"
                  class="space-y-4">
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Cabecera comercial</h4>
                                    <p class="erp-operation-block__copy">Define cliente, estado y reserva inicial antes de cargar artículos.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-12">
                                    <span class="label-mono text-[10px] text-secondary">Cliente *</span>
                                    <select name="client_id" required data-core-select data-core-select-placeholder="Selecciona cliente" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <option value="">Selecciona cliente</option>
                                        <?php foreach ($clients as $client): ?>
                                            <option value="<?php echo (int) $client['id']; ?>" <?php echo ((int) $client['id'] === $clientContextId) ? 'selected' : ''; ?>><?php echo s((string) $client['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Estado</span>
                                    <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <?php foreach ($statusOptions as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Reserva de almacén</span>
                                    <select name="warehouse_id" data-core-select data-core-select-placeholder="Sin reserva inmediata" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <option value="">Sin reserva inmediata</option>
                                        <?php foreach ($warehouses as $warehouse): ?>
                                            <option value="<?php echo (int) $warehouse['id']; ?>"><?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">2</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Líneas del pedido</h4>
                                    <p class="erp-operation-block__copy">Puedes cargar hasta 4 referencias en esta iteración. La primera línea es obligatoria; las demás son opcionales.</p>
                                </div>
                            </div>
                            <div class="erp-operation-line-list">
                                <?php for ($lineIndex = 0; $lineIndex < 4; $lineIndex++): ?>
                                    <div class="erp-operation-line-card">
                                        <div class="erp-operation-line-card__head">
                                            <div class="erp-operation-line-card__index">
                                                <span class="erp-operation-line-card__badge"><?php echo $lineIndex + 1; ?></span>
                                                <span><?php echo $lineIndex === 0 ? 'Línea obligatoria' : 'Línea opcional'; ?></span>
                                            </div>
                                            <span class="erp-operation-line-card__meta"><?php echo $lineIndex === 0 ? 'Debe llevar producto y cantidad.' : 'Déjala vacía si no se usa.'; ?></span>
                                        </div>
                                        <div class="erp-operation-line-card__grid">
                                            <label class="space-y-1">
                                                <span class="label-mono text-[10px] text-secondary">Producto <?php echo $lineIndex + 1; ?><?php echo $lineIndex === 0 ? ' *' : ''; ?></span>
                                                <select name="product_id[]" <?php echo $lineIndex === 0 ? 'required' : ''; ?> data-core-select data-core-select-placeholder="Selecciona producto" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                                    <option value="">Selecciona producto</option>
                                                    <?php foreach ($products as $product): ?>
                                                        <option value="<?php echo (int) $product['id']; ?>"><?php echo s((string) $product['name'] . ' · ' . $product['sku']); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label class="space-y-1">
                                                <span class="label-mono text-[10px] text-secondary">Cantidad<?php echo $lineIndex === 0 ? ' *' : ''; ?></span>
                                                <input type="number" step="any" min="0" name="quantity[]" value="<?php echo $lineIndex === 0 ? '1' : ''; ?>" <?php echo $lineIndex === 0 ? 'required' : ''; ?> class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                            </label>
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">3</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Notas internas</h4>
                                    <p class="erp-operation-block__copy">Usa este campo solo si necesitas dejar contexto comercial u operativo.</p>
                                </div>
                            </div>
                            <label class="space-y-1 erp-operation-field-span-12">
                                <span class="label-mono text-[10px] text-secondary">Notas internas</span>
                                <textarea name="notes" rows="4" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Prioridad, instrucciones o contexto comercial"></textarea>
                            </label>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Pedido guiado</h4>
                            <p class="text-sm text-white/72 mt-2">La persona que opera solo debe revisar cliente, estado y una primera línea válida antes de crear el pedido.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Clientes</p>
                                    <p class="kpi-value"><?php echo count($clients); ?></p>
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
                                <li><span class="erp-operation-check">1</span><span>Elegir el cliente correcto.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Añadir al menos una línea válida con cantidad.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Usar notas solo si aportan contexto comercial real.</span></li>
                            </ul>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">
                                Si el pedido es corto, deja vacías las líneas sobrantes. La reserva de almacén es opcional y puede definirse más tarde.
                            </div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Crear pedido</button>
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

    <?php ob_start(); ?>
                    <button type="button" id="erp-sales-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-sales-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="date_desc">Orden: recientes</option>
            <option value="date_asc">Orden: antiguos</option>
            <option value="total_desc">Orden: total alto-bajo</option>
            <option value="total_asc">Orden: total bajo-alto</option>
            <option value="client_asc">Orden: cliente A-Z</option>
        </select>
        <button type="button" id="erp-sales-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-sales-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-sales-search" type="text" placeholder="Buscar por pedido, cliente o notas..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-sales-filter-status" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Estado: todos</option>
                <?php foreach ($statusOptions as $key => $label): ?>
                    <option value="<?php echo s($key); ?>"><?php echo s($label); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-sales-filter-client" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Cliente: todos</option>
                <?php foreach ($clients as $client): ?>
                    <option value="<?php echo s(mb_strtolower((string) $client['name'], 'UTF-8')); ?>" <?php echo ($clientContextId > 0 && (int) $client['id'] === $clientContextId) ? 'selected' : ''; ?>><?php echo s((string) $client['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-sales-filter-lines" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Líneas: todas</option>
                <option value="1">1 línea</option>
                <option value="2">2+ líneas</option>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-sales-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-col-toggle="order" checked> Pedido</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-col-toggle="client" checked> Cliente</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-col-toggle="status" checked> Estado</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-col-toggle="warehouse" checked> Reserva</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-col-toggle="lines" checked> Líneas</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-col-toggle="total" checked> Total</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-sales-col-toggle="actions" checked> Gestión</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'erp-sales-columns-panel';
        $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
        include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[980px]">
                <thead>
                    <tr>
                        <th data-erp-sales-col="order">Pedido</th>
                        <th data-erp-sales-col="client">Cliente</th>
                        <th data-erp-sales-col="status">Estado</th>
                        <th data-erp-sales-col="warehouse">Reserva</th>
                        <th data-erp-sales-col="lines" class="text-center">Líneas</th>
                        <th data-erp-sales-col="total" class="text-right">Total</th>
                        <th data-erp-sales-col="actions" class="text-right">Gestión</th>
                    </tr>
                </thead>
                <tbody id="erp-sales-body">
                    <?php if ($orders === []): ?>
                        <tr data-erp-sales-empty-row="1">
                            <td colspan="7" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Todavía no hay pedidos creados.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order): ?>
                            <?php
                            $statusKey = (string) ($order['status'] ?? 'draft');
                            $clientName = (string) ($order['client_name'] ?? 'Cliente eliminado');
                            $searchIndex = mb_strtolower(trim(
                                (string) ($order['order_number'] ?? '') . ' ' .
                                $clientName . ' ' .
                                (string) ($order['notes'] ?? '')
                            ), 'UTF-8');
                            $createdAt = (string) ($order['created_at'] ?? '');
                            $createdSort = strtotime($createdAt) ?: 0;
                            $linesCount = (int) ($order['lines_count'] ?? 0);
                            $totalAmount = (float) ($order['total_amount'] ?? 0);
                            ?>
                            <tr class="erp-grid-row"
                                data-erp-sales-row="1"
                                data-search="<?php echo s($searchIndex); ?>"
                                data-status="<?php echo s($statusKey); ?>"
                                data-client="<?php echo s(mb_strtolower($clientName, 'UTF-8')); ?>"
                                data-lines="<?php echo s((string) $linesCount); ?>"
                                data-date="<?php echo s((string) $createdSort); ?>"
                                data-total="<?php echo s((string) $totalAmount); ?>">
                                <td data-erp-sales-col="order">
                                    <p class="font-bold text-primary"><?php echo s((string) $order['order_number']); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s($createdAt); ?></p>
                                </td>
                                <td data-erp-sales-col="client" class="text-sm text-secondary"><?php echo s($clientName); ?></td>
                                <td data-erp-sales-col="status">
                                    <span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_sales_status_label($statusKey)); ?></span>
                                </td>
                                <td data-erp-sales-col="warehouse" class="text-sm text-secondary"><?php echo s((string) (($order['warehouse_name'] ?? '') !== '' ? $order['warehouse_name'] : '-')); ?></td>
                                <td data-erp-sales-col="lines" class="text-center font-bold text-primary"><?php echo $linesCount; ?></td>
                                <td data-erp-sales-col="total" class="text-right font-bold text-primary"><?php echo number_format($totalAmount, 2, ',', '.'); ?> €</td>
                                <td data-erp-sales-col="actions" class="text-right">
                                    <a href="<?php echo s($baseAdminUrl . '&open_detail=order&order_id=' . (int) $order['id']); ?>"
                                       hx-get="<?php echo s($baseRouteUrl . '&open_detail=order&order_id=' . (int) $order['id']); ?>"
                                       hx-target="#main-content"
                                       hx-swap="innerHTML"
                                       hx-push-url="<?php echo s($baseAdminUrl . '&open_detail=order&order_id=' . (int) $order['id']); ?>"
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
        $tableFooterSummary = 'Mostrando 0 de ' . count($orders) . ' pedidos';
        $tableFooterPerPageControl = '<select id="erp-sales-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select>';
        $tableFooterNav = '<button type="button" id="erp-sales-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-sales-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-sales-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
        $tableFooterClass = 'mt-3 erp-sales-footer';
        include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-sales-view');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-erp-sales-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-sales-empty-row="1"]');
    const body = root.querySelector('#erp-sales-body');
    const search = root.querySelector('#erp-sales-search');
    const status = root.querySelector('#erp-sales-filter-status');
    const client = root.querySelector('#erp-sales-filter-client');
    const lines = root.querySelector('#erp-sales-filter-lines');
    const sort = root.querySelector('#erp-sales-sort');
    const perPage = root.querySelector('#erp-sales-per-page');
    const prev = root.querySelector('#erp-sales-prev');
    const next = root.querySelector('#erp-sales-next');
    const summaryWrap = root.querySelector('.erp-sales-footer .label-mono');
    const pageLabel = root.querySelector('#erp-sales-page-label');
    const reset = root.querySelector('#erp-sales-reset');
    const filtersPanel = root.querySelector('#erp-sales-filters-panel');
    const columnsPanel = root.querySelector('#erp-sales-columns-panel');
    const filterToggle = root.querySelector('#erp-sales-filter-toggle');
    const columnsToggle = root.querySelector('#erp-sales-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-sales-col-toggle]'));

    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-sales-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-sales-col="' + key + '"]').forEach((cell) => {
                cell.classList.toggle('erp-grid-hidden-col', hidden);
            });
        });
    }

    function filteredRows() {
        const searchValue = (search?.value || '').trim().toLowerCase();
        const statusValue = (status?.value || '').trim().toLowerCase();
        const clientValue = (client?.value || '').trim().toLowerCase();
        const linesValue = (lines?.value || '').trim();

        return rows.filter((row) => {
            if (searchValue && !String(row.dataset.search || '').includes(searchValue)) return false;
            if (statusValue && String(row.dataset.status || '') !== statusValue) return false;
            if (clientValue && String(row.dataset.client || '') !== clientValue) return false;
            if (linesValue === '1' && parseInt(row.dataset.lines || '0', 10) !== 1) return false;
            if (linesValue === '2' && parseInt(row.dataset.lines || '0', 10) < 2) return false;
            return true;
        });
    }

    function sortRows(items) {
        const mode = sort?.value || 'date_desc';
        items.sort((a, b) => {
            if (mode === 'date_asc') return parseInt(a.dataset.date || '0', 10) - parseInt(b.dataset.date || '0', 10);
            if (mode === 'total_desc') return parseFloat(b.dataset.total || '0') - parseFloat(a.dataset.total || '0');
            if (mode === 'total_asc') return parseFloat(a.dataset.total || '0') - parseFloat(b.dataset.total || '0');
            if (mode === 'client_asc') return String(a.dataset.client || '').localeCompare(String(b.dataset.client || ''), 'es');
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
        if (summaryWrap) summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' pedidos';
        if (pageLabel) pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (status) status.value = '';
        if (client) client.value = '';
        if (lines) lines.value = '';
        if (sort) sort.value = 'date_desc';
        if (perPage) perPage.value = '25';
        colToggles.forEach((toggle) => { toggle.checked = true; });
        currentPage = 1;
        updateColumns();
        render();
    }

    [search, status, client, lines, sort, perPage].forEach((node) => {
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
