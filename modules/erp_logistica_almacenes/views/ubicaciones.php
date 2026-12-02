<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'location'], true);
$openPutaway = in_array($openCreateRaw, ['putaway', 'assign', 'stock'], true);

$rows = erp_warehouse_fetch_locations($pdo);
$warehouses = erp_warehouse_fetch_options($pdo);
$products = erp_catalog_fetch_product_options($pdo, true);
$locationStock = erp_warehouse_fetch_location_stock($pdo);
$baseAdminUrl = 'admin.php?view=erp_log_alm_ubicaciones';
$baseRouteUrl = 'router.php?view=erp_log_alm_ubicaciones';
$heroStyle = "background:linear-gradient(135deg, rgba(67,20,7,.96), rgba(234,88,12,.84)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";

$assignedProducts = 0;
foreach ($rows as $row) {
    $assignedProducts += (int) ($row['assigned_products'] ?? 0);
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Ubicaciones';
    $moduleHeroDescription = 'Gestión operativa de Ubicaciones.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=location'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=location'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs">Nueva ubicación</button>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=putaway'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=putaway'); ?>" class="bg-neutral text-primary px-5 h-11 rounded-xl border border-secondary/20 label-mono text-[10px] uppercase tracking-tight">Ubicar stock</button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<style>
    .erp-grid-card { background:#fff; border:1px solid rgba(148,163,184,.12); border-radius:20px; }
    .erp-grid-table { width:100%; border-collapse:collapse; font-size:13px; }
    .erp-grid-table th { padding:14px 18px; text-align:left; font-size:10px; text-transform:uppercase; letter-spacing:.08em; color:#64748b; background:rgba(148,163,184,.10); }
    .erp-grid-table td { padding:16px 18px; border-top:1px solid rgba(148,163,184,.12); vertical-align:middle; }
    .erp-grid-row:hover { background:rgba(148,163,184,.05); }
    .erp-grid-empty { padding:48px 24px; text-align:center; color:#64748b; }
    .erp-grid-panel { background:#fff; border:1px solid rgba(148,163,184,.12); border-radius:20px; }
    .erp-grid-hidden-col { display:none; }
    .erp-grid-page-btn[disabled] { opacity:.45; pointer-events:none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-locations-view">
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
                <p class="label-mono text-white/70 mb-2">ERP Logística · Almacenes</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Gestiona zonas y racks reales del almacén, ubica stock y deja lista la operativa de picking sin salir del ERP.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                
                <div class="grid grid-cols-3 gap-3 min-w-[420px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Ubicaciones</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($rows); ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Almacenes</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($warehouses); ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Referencias ubicadas</p><p class="mt-2 text-3xl font-display font-bold"><?php echo $assignedProducts; ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta inline</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nueva ubicación</h3>
                </div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_location'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_location'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="erp-inline-form-shell space-y-4">
                <div class="erp-inline-form-grid">
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Almacén *</span>
                        <select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm">
                            <option value="">Selecciona almacén</option>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="<?php echo (int) $w['id']; ?>"><?php echo s((string) $w['name'] . ' · ' . $w['code']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Código *</span>
                        <input type="text" name="code" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm" placeholder="A-01">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Nombre *</span>
                        <input type="text" name="name" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm" placeholder="Rack principal">
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Zona</span>
                        <input type="text" name="zone_label" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm" placeholder="Pasillo A">
                    </label>
                    <label class="space-y-1 erp-inline-form-full">
                        <span class="label-mono text-[10px] text-secondary">Notas</span>
                        <textarea name="notes" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm" placeholder="Capacidad, uso, observaciones..."></textarea>
                    </label>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                    <button type="submit" class="px-5 h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar ubicación</button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php if ($openPutaway): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Ubicación operativa</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Ubicar stock existente</h3>
                    <p class="text-sm text-secondary mt-2">Mueve unidades desde el saldo sin ubicar del almacén hacia una ubicación física concreta.</p>
                </div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_putaway'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_putaway'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="erp-inline-form-shell space-y-4">
                <div class="erp-inline-form-grid">
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Almacén *</span>
                        <select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm">
                            <option value="">Selecciona almacén</option>
                            <?php foreach ($warehouses as $w): ?>
                                <option value="<?php echo (int) $w['id']; ?>"><?php echo s((string) $w['name'] . ' · ' . $w['code']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Ubicación *</span>
                        <select name="location_id" required data-core-select data-core-select-placeholder="Selecciona ubicación" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm">
                            <option value="">Selecciona ubicación</option>
                            <?php foreach ($rows as $row): ?>
                                <option value="<?php echo (int) $row['id']; ?>"><?php echo s((string) $row['warehouse_code'] . ' · ' . $row['code'] . ' · ' . $row['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1 erp-inline-form-span-2">
                        <span class="label-mono text-[10px] text-secondary">Producto *</span>
                        <select name="product_id" required data-core-select data-core-select-placeholder="Selecciona producto" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm">
                            <option value="">Selecciona producto</option>
                            <?php foreach ($products as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>"><?php echo s((string) $p['name'] . ' · ' . $p['sku']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Cantidad *</span>
                        <input type="number" step="any" min="0" name="quantity" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm" placeholder="5">
                    </label>
                    <label class="space-y-1 erp-inline-form-span-2">
                        <span class="label-mono text-[10px] text-secondary">Notas</span>
                        <textarea name="notes" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm" placeholder="Alta de rack, consolidación o primer putaway"></textarea>
                    </label>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                    <button type="submit" class="px-5 h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Ubicar stock</button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <section class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <div class="xl:col-span-7 erp-grid-card overflow-hidden">
            <div class="px-5 py-5 border-b border-secondary/10">
                <p class="label-mono text-secondary">Mapa físico</p>
                <h3 class="text-xl font-display font-bold text-primary uppercase">Ubicaciones creadas</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="erp-grid-table min-w-[920px]">
                    <thead>
                    <tr>
                        <th>Almacén</th>
                        <th>Código</th>
                        <th>Ubicación</th>
                        <th>Zona</th>
                        <th class="text-right">Productos</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($rows === []): ?>
                        <tr><td colspan="5" class="erp-grid-empty">Todavía no hay ubicaciones creadas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr class="erp-grid-row">
                                <td><p class="font-bold text-primary"><?php echo s((string) $row['warehouse_name']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) $row['warehouse_code']); ?></p></td>
                                <td><span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo s((string) $row['code']); ?></span></td>
                                <td><?php echo s((string) $row['name']); ?></td>
                                <td><?php echo s((string) ($row['zone_label'] ?? '')); ?></td>
                                <td class="text-right text-secondary"><?php echo (int) ($row['assigned_products'] ?? 0); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="xl:col-span-5 erp-grid-card overflow-hidden">
            <div class="px-5 py-5 border-b border-secondary/10">
                <p class="label-mono text-secondary">Saldo por ubicación</p>
                <h3 class="text-xl font-display font-bold text-primary uppercase">Stock ya ubicado</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="erp-grid-table min-w-[760px]">
                    <thead>
                    <tr>
                        <th>Ubicación</th>
                        <th>Producto</th>
                        <th>SKU</th>
                        <th class="text-right">Cantidad</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($locationStock === []): ?>
                        <tr><td colspan="4" class="erp-grid-empty">Todavía no hay stock asignado a ubicaciones.</td></tr>
                    <?php else: ?>
                        <?php foreach ($locationStock as $row): ?>
                            <tr class="erp-grid-row">
                                <td><p class="font-bold text-primary"><?php echo s((string) $row['location_code']); ?></p><p class="text-sm text-secondary mt-1"><?php echo s((string) ($row['location_name'] . (($row['zone_label'] ?? '') !== '' ? ' · ' . $row['zone_label'] : ''))); ?></p></td>
                                <td><?php echo s((string) $row['product_name']); ?></td>
                                <td><span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo s((string) $row['product_sku']); ?></span></td>
                                <td class="text-right font-bold text-primary"><?php echo s(erp_catalog_format_quantity($row['quantity'] ?? 0, (int) ($row['quantity_precision'] ?? 2), (string) ($row['unit_symbol'] ?? ''))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
