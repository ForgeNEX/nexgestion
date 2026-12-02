<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_almacenes/lib.php';

erp_pos_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'sale'], true);

$clients = erp_sales_fetch_client_options($pdo);
$products = erp_catalog_fetch_product_options($pdo);
$warehouses = erp_warehouse_fetch_options($pdo);
$recentSales = erp_pos_fetch_recent_sales($pdo, 100);
$paymentMethods = erp_pos_payment_method_options($pdo);
$openCashSession = null;
foreach ($warehouses as $warehouse) { $openCashSession = erp_pos_fetch_open_cash_session($pdo, (int) $warehouse['id'], (int) ($_SESSION['user_id'] ?? 0)) ?: $openCashSession; }
$heroStyle = "background:linear-gradient(135deg, rgba(63,36,12,.96), rgba(199,116,28,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_pos_tpv';
$baseRouteUrl = 'router.php?view=erp_log_pos_tpv';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'TPV';
    $moduleHeroDescription = 'Gestión operativa de TPV.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=sale'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=sale'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">Nueva venta</button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<?php require __DIR__ . '/_form_layout_styles.php'; ?>
<style>
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148,163,184,.10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148,163,184,.12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148,163,184,.05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-tpv-view">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p></div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">El mostrador entra como lista de ventas recientes con alta puntual, no como formulario fijo.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <a href="admin.php?view=erp_log_pos_caja" hx-get="router.php?view=erp_log_pos_caja" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=erp_log_pos_caja" class="bg-white/15 text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight flex items-center">Caja</a>
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Productos</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($products); ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Ventas</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($recentSales); ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Caja rápida</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nueva venta</h3>
                    <p class="text-sm text-secondary mt-2 max-w-3xl">Un único flujo, en orden. Primero define la venta, después añade artículos y al final confirma el cobro.</p>
                </div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_pos_create_sale'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_pos_create_sale'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="space-y-4">
                <input type="hidden" name="channel" value="TPV">
                <div class="erp-pos-composer">
                    <div class="erp-pos-main">
                        <section class="erp-pos-block">
                            <div class="erp-pos-block__header">
                                <span class="erp-pos-step">1</span>
                                <div>
                                    <h4 class="erp-pos-block__title">Datos de la venta</h4>
                                    <p class="erp-pos-block__copy">Rellena solo lo esencial para abrir el ticket correctamente.</p>
                                </div>
                            </div>
                            <div class="erp-pos-fields">
                                <label class="space-y-1 erp-pos-field-span-4"><span class="label-mono text-[10px] text-secondary">Cliente *</span><select name="client_id" required data-core-select data-core-select-placeholder="Selecciona cliente" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary"><option value="">Selecciona cliente</option><?php foreach ($clients as $client): ?><option value="<?php echo (int) $client['id']; ?>"><?php echo s((string) $client['name']); ?></option><?php endforeach; ?></select></label>
                                <label class="space-y-1 erp-pos-field-span-4"><span class="label-mono text-[10px] text-secondary">Almacén *</span><select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary"><option value="">Selecciona almacén</option><?php foreach ($warehouses as $warehouse): ?><option value="<?php echo (int) $warehouse['id']; ?>"><?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?></option><?php endforeach; ?></select></label>
                                <label class="space-y-1 erp-pos-field-span-4"><span class="label-mono text-[10px] text-secondary">Medio de pago *</span><select name="payment_method" required data-core-select data-core-select-search="false" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm"><option value="">Selecciona medio</option><?php foreach($paymentMethods as $key=>$label): ?><option value="<?php echo s($key); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                            </div>
                        </section>

                        <section class="erp-pos-block">
                            <div class="erp-pos-block__header">
                                <span class="erp-pos-step">2</span>
                                <div>
                                    <h4 class="erp-pos-block__title">Artículos del ticket</h4>
                                    <p class="erp-pos-block__copy">Cada línea es una referencia. La primera es obligatoria. El resto se usa solo si hace falta.</p>
                                </div>
                            </div>
                            <div class="erp-pos-line-list">
                                <?php for ($lineIndex = 0; $lineIndex < 4; $lineIndex++): ?>
                                    <div class="erp-pos-line-card">
                                        <div class="erp-pos-line-card__head">
                                            <div class="erp-pos-line-card__index">
                                                <span class="erp-pos-line-card__badge"><?php echo $lineIndex + 1; ?></span>
                                                <span><?php echo $lineIndex === 0 ? 'Línea obligatoria' : 'Línea opcional'; ?></span>
                                            </div>
                                            <span class="erp-pos-line-card__meta"><?php echo $lineIndex === 0 ? 'Debe contener producto y cantidad.' : 'Déjala vacía si no se usa.'; ?></span>
                                        </div>
                                        <div class="erp-pos-line-card__grid">
                                            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Producto <?php echo $lineIndex + 1; ?><?php echo $lineIndex === 0 ? ' *' : ''; ?></span><select name="product_id[]" <?php echo $lineIndex === 0 ? 'required' : ''; ?> data-core-select data-core-select-placeholder="Selecciona producto" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary"><option value="">Selecciona producto</option><?php foreach ($products as $product): ?><option value="<?php echo (int) $product['id']; ?>"><?php echo s((string) $product['name'] . ' · ' . $product['sku']); ?></option><?php endforeach; ?></select></label>
                                            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Cantidad<?php echo $lineIndex === 0 ? ' *' : ''; ?></span><input type="number" step="any" min="0" name="quantity[]" value="<?php echo $lineIndex === 0 ? '1' : ''; ?>" <?php echo $lineIndex === 0 ? 'required' : ''; ?> class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary"></label>
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </section>

                        <section class="erp-pos-block">
                            <div class="erp-pos-block__header">
                                <span class="erp-pos-step">3</span>
                                <div>
                                    <h4 class="erp-pos-block__title">Notas de mostrador</h4>
                                    <p class="erp-pos-block__copy">Úsalo solo si hay una observación útil para esta venta.</p>
                                </div>
                            </div>
                            <label class="space-y-1 erp-pos-field-span-12"><span class="label-mono text-[10px] text-secondary">Notas</span><textarea name="notes" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Observaciones de mostrador"></textarea></label>
                        </section>
                    </div>

                    <aside class="erp-pos-sidebar">
                        <section class="erp-pos-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Cobro rápido</h4>
                            <p class="text-sm text-white/72 mt-2">La persona que opera solo debe revisar tres cosas: datos base, una línea válida y botón final.</p>
                            <div class="erp-pos-summary-grid mt-4">
                                <div class="erp-pos-summary-kpi">
                                    <p class="kpi-label">Productos</p>
                                    <p class="kpi-value"><?php echo count($products); ?></p>
                                </div>
                                <div class="erp-pos-summary-kpi">
                                    <p class="kpi-label">Ventas recientes</p>
                                    <p class="kpi-value"><?php echo count($recentSales); ?></p>
                                </div>
                            </div>
                        </section>

                        <section class="erp-pos-sidebar-card erp-pos-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-pos-checklist">
                                <li><span class="erp-pos-check">1</span><span>Elegir cliente, almacén y medio de pago.</span></li>
                                <li><span class="erp-pos-check">2</span><span>Rellenar al menos la primera línea del ticket.</span></li>
                                <li><span class="erp-pos-check">3</span><span>Usar notas solo si aportan algo operativo.</span></li>
                            </ul>
                        </section>

                        <section class="erp-pos-sidebar-card erp-pos-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-pos-help text-sm text-secondary">
                                Si una venta tiene pocos artículos, deja las líneas sobrantes vacías. No hace falta borrar nada más.
                            </div>
                            <div class="erp-pos-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Cobrar y registrar</button>
                                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="px-5 md:px-6 py-5 border-b border-secondary/10 flex items-center justify-between gap-3">
            <div><p class="label-mono text-secondary mb-1">Actividad reciente</p><h3 class="text-xl font-display font-bold text-primary uppercase">Ventas TPV / kiosko</h3></div>
            <span class="inline-flex px-3 py-1 rounded-full border border-secondary/15 text-secondary label-mono text-[10px]"><?php echo count($recentSales); ?> movimientos</span>
        </div>
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[960px]">
                <thead><tr><th>Pedido</th><th>Cliente</th><th>Estado</th><th>Almacén</th><th class="text-center">Líneas</th><th class="text-right">Total</th><th>Canal</th></tr></thead>
                <tbody>
                    <?php if ($recentSales === []): ?>
                        <tr><td colspan="7" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay ventas TPV registradas.</p></td></tr>
                    <?php else: ?>
                        <?php foreach ($recentSales as $sale): ?>
                            <?php $channel = str_starts_with((string) ($sale['notes'] ?? ''), '[KIOSKO]') ? 'Kiosko' : 'TPV'; ?>
                            <tr class="erp-grid-row">
                                <td><p class="font-bold text-primary"><?php echo s((string) $sale['order_number']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) $sale['created_at']); ?></p></td>
                                <td class="text-sm text-secondary"><?php echo s((string) ($sale['client_name'] ?: 'Cliente')); ?></td>
                                <td><span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_sales_status_label((string) $sale['status'])); ?></span></td>
                                <td class="text-sm text-secondary"><?php echo s((string) (($sale['warehouse_name'] ?? '') !== '' ? $sale['warehouse_name'] : '-')); ?></td>
                                <td class="text-center font-bold text-primary"><?php echo (int) ($sale['lines_count'] ?? 0); ?></td>
                                <td class="text-right font-bold text-primary"><?php echo number_format((float) ($sale['total_amount'] ?? 0), 2, ',', '.'); ?> €</td>
                                <td class="text-sm text-secondary"><?php echo s($channel); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
