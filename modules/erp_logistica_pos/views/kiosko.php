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
$openCreate = in_array($openCreateRaw, ['1', 'true', 'kiosko'], true);

$clients = erp_sales_fetch_client_options($pdo);
$products = erp_catalog_fetch_product_options($pdo);
$warehouses = erp_warehouse_fetch_options($pdo);
$baseAdminUrl = 'admin.php?view=erp_log_pos_kiosko';
$baseRouteUrl = 'router.php?view=erp_log_pos_kiosko';
$heroStyle = "background:linear-gradient(135deg, rgba(13,66,61,.96), rgba(41,163,145,.86)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Kiosko';
    $moduleHeroDescription = 'Gestión operativa de Kiosko.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=kiosko'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=kiosko'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">Nuevo pedido</button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<?php require __DIR__ . '/_form_layout_styles.php'; ?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p></div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">El autoservicio se centra en el catálogo visible. El pedido se abre solo desde CTA.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Productos</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($products); ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Clientes</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($clients); ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Autoservicio asistido</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Pedido kiosko</h3>
                    <p class="text-sm text-secondary mt-2 max-w-3xl">Un único flujo, en orden. Primero identifica el pedido y después añade los artículos visibles del catálogo.</p>
                </div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_pos_create_sale_kiosko'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_pos_create_sale_kiosko'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="space-y-4">
                <input type="hidden" name="channel" value="KIOSKO">
                <div class="erp-pos-composer">
                    <div class="erp-pos-main">
                        <section class="erp-pos-block">
                            <div class="erp-pos-block__header">
                                <span class="erp-pos-step">1</span>
                                <div>
                                    <h4 class="erp-pos-block__title">Datos del pedido</h4>
                                    <p class="erp-pos-block__copy">Identifica quién compra y desde qué almacén se servirá el pedido.</p>
                                </div>
                            </div>
                            <div class="erp-pos-fields">
                                <label class="space-y-1 erp-pos-field-span-6"><span class="label-mono text-[10px] text-secondary">Cliente *</span><select name="client_id" required data-core-select data-core-select-placeholder="Selecciona cliente" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary"><option value="">Selecciona cliente</option><?php foreach ($clients as $client): ?><option value="<?php echo (int) $client['id']; ?>"><?php echo s((string) $client['name']); ?></option><?php endforeach; ?></select></label>
                                <label class="space-y-1 erp-pos-field-span-6"><span class="label-mono text-[10px] text-secondary">Almacén *</span><select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary"><option value="">Selecciona almacén</option><?php foreach ($warehouses as $warehouse): ?><option value="<?php echo (int) $warehouse['id']; ?>"><?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?></option><?php endforeach; ?></select></label>
                            </div>
                        </section>

                        <section class="erp-pos-block">
                            <div class="erp-pos-block__header">
                                <span class="erp-pos-step">2</span>
                                <div>
                                    <h4 class="erp-pos-block__title">Artículos del pedido</h4>
                                    <p class="erp-pos-block__copy">Selecciona los productos visibles del kiosko. La primera línea es obligatoria y las demás son opcionales.</p>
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
                                            <span class="erp-pos-line-card__meta"><?php echo $lineIndex === 0 ? 'Debe contener producto y cantidad.' : 'Úsala solo si hay más referencias.'; ?></span>
                                        </div>
                                        <div class="erp-pos-line-card__grid">
                                            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Producto <?php echo $lineIndex + 1; ?><?php echo $lineIndex === 0 ? ' *' : ''; ?></span><select name="product_id[]" <?php echo $lineIndex === 0 ? 'required' : ''; ?> data-core-select data-core-select-placeholder="Selecciona producto" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary"><option value="">Selecciona producto</option><?php foreach ($products as $product): ?><option value="<?php echo (int) $product['id']; ?>"><?php echo s((string) $product['name'] . ' · ' . number_format((float) ($product['price_sale'] ?? 0), 2, ',', '.') . ' €'); ?></option><?php endforeach; ?></select></label>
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
                                    <h4 class="erp-pos-block__title">Observaciones</h4>
                                    <p class="erp-pos-block__copy">Añade una nota solo si ayuda a preparar o servir mejor el pedido.</p>
                                </div>
                            </div>
                            <label class="space-y-1 erp-pos-field-span-12"><span class="label-mono text-[10px] text-secondary">Observaciones</span><textarea name="notes" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Notas de autoservicio"></textarea></label>
                        </section>
                    </div>

                    <aside class="erp-pos-sidebar">
                        <section class="erp-pos-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Pedido guiado</h4>
                            <p class="text-sm text-white/72 mt-2">La persona que opera solo debe revisar cliente, almacén y una primera línea válida antes de confirmar.</p>
                            <div class="erp-pos-summary-grid mt-4">
                                <div class="erp-pos-summary-kpi">
                                    <p class="kpi-label">Productos</p>
                                    <p class="kpi-value"><?php echo count($products); ?></p>
                                </div>
                                <div class="erp-pos-summary-kpi">
                                    <p class="kpi-label">Clientes</p>
                                    <p class="kpi-value"><?php echo count($clients); ?></p>
                                </div>
                            </div>
                        </section>

                        <section class="erp-pos-sidebar-card erp-pos-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-pos-checklist">
                                <li><span class="erp-pos-check">1</span><span>Elegir cliente y almacén.</span></li>
                                <li><span class="erp-pos-check">2</span><span>Rellenar al menos la primera línea del pedido.</span></li>
                                <li><span class="erp-pos-check">3</span><span>Usar observaciones solo si aportan algo útil.</span></li>
                            </ul>
                        </section>

                        <section class="erp-pos-sidebar-card erp-pos-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-pos-help text-sm text-secondary">
                                Si el pedido es corto, deja vacías las líneas sobrantes. No hace falta limpiar más campos.
                            </div>
                            <div class="erp-pos-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Crear pedido kiosko</button>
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
            <div><p class="label-mono text-secondary mb-1">Catálogo visible</p><h3 class="text-xl font-display font-bold text-primary uppercase">Productos disponibles</h3></div>
            <span class="inline-flex px-3 py-1 rounded-full border border-secondary/15 text-secondary label-mono text-[10px]"><?php echo count($products); ?> productos</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 p-5 md:p-6">
            <?php foreach ($products as $product): ?>
                <article class="rounded-[1.25rem] border border-secondary/10 bg-neutral/20 p-4 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div><p class="font-bold text-primary"><?php echo s((string) $product['name']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) $product['sku']); ?></p></div>
                        <span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo number_format((float) ($product['price_sale'] ?? 0), 2, ',', '.'); ?> €</span>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if ($products === []): ?>
                <div class="md:col-span-2 xl:col-span-3 rounded-[1.25rem] border border-secondary/10 bg-neutral/10 p-8 text-center"><p class="label-mono text-[10px] text-secondary">No hay productos activos en catálogo.</p></div>
            <?php endif; ?>
        </div>
    </section>
</div>
