<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_catalog_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'pack'], true);

$packs = erp_catalog_fetch_packs($pdo);
$products = erp_catalog_fetch_product_options($pdo);
$categories = erp_catalog_fetch_categories($pdo);
$brands = erp_catalog_fetch_brands($pdo);
$baseAdminUrl = 'admin.php?view=erp_log_cat_packs';
$baseRouteUrl = 'router.php?view=erp_log_cat_packs';
$heroStyle = "background:linear-gradient(135deg, rgba(58,31,10,.96), rgba(217,119,6,.84)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$packCount = erp_catalog_count_packs($pdo);
$componentRowsTotal = 0;
foreach ($packs as $pack) {
    $componentRowsTotal += (int) ($pack['component_count'] ?? 0);
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Packs';
    $moduleHeroDescription = 'Gestión operativa de Packs.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=pack'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=pack'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">Nuevo pack</button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<?php require __DIR__ . '/../../../views/partials/erp_operation_form_styles.php'; ?>
<style>
    .erp-grid-table { width:100%; border-collapse:collapse; font-size:13px; }
    .erp-grid-table th { padding:14px 18px; text-align:left; font-size:10px; text-transform:uppercase; letter-spacing:.08em; color:#64748b; background:rgba(148,163,184,.10); }
    .erp-grid-table td { padding:16px 18px; border-top:1px solid rgba(148,163,184,.12); vertical-align:middle; }
    .erp-grid-row:hover { background:rgba(148,163,184,.05); }
    .erp-grid-empty { padding:48px 24px; text-align:center; color:#64748b; }
    .erp-grid-hidden-col { display:none; }
    .erp-grid-page-btn[disabled] { opacity:.45; pointer-events:none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-packs-view">
    <?php if ($actionOk === true): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p></div><?php elseif ($actionError): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística · Catálogo</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Composición comercial sobre el producto maestro: un pack es un `erp_product` de tipo `pack` con componentes explícitos reutilizables por ventas, almacén, TPV y envíos.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[320px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Packs</p><p class="mt-2 text-3xl font-display font-bold"><?php echo $packCount; ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Componentes</p><p class="mt-2 text-3xl font-display font-bold"><?php echo $componentRowsTotal; ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta guiada</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo pack</h3>
                    <p class="text-sm text-secondary mt-2">El alta crea el producto `pack` y su composición física/comercial en una sola operación.</p>
                </div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>

            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_pack'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_pack'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="space-y-4">
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Identidad del pack</h4>
                                    <p class="erp-operation-block__copy">Define cómo se reconocerá este pack en catálogo, ventas y almacén.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-4"><span class="label-mono text-[10px] text-secondary">SKU *</span><input type="text" name="sku" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="PACK-0001"></label>
                                <label class="space-y-1 erp-operation-field-span-8"><span class="label-mono text-[10px] text-secondary">Nombre *</span><input type="text" name="name" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Pack bienvenida, Kit instalación..."></label>
                                <label class="space-y-1 erp-operation-field-span-6"><span class="label-mono text-[10px] text-secondary">Categoría</span><input type="text" name="category_name" list="erp-pack-categories" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Combos, Kits..."></label>
                                <label class="space-y-1 erp-operation-field-span-6"><span class="label-mono text-[10px] text-secondary">Marca</span><input type="text" name="brand_name" list="erp-pack-brands" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Marca o partner"></label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">2</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Lectura comercial</h4>
                                    <p class="erp-operation-block__copy">Fija el coste, el PVP y el texto operativo que entenderá negocio al usar este pack.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-6"><span class="label-mono text-[10px] text-secondary">Coste pack</span><input type="number" step="0.01" min="0" name="price_cost" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="0.00"></label>
                                <label class="space-y-1 erp-operation-field-span-6"><span class="label-mono text-[10px] text-secondary">PVP pack</span><input type="number" step="0.01" min="0" name="price_sale" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="0.00"></label>
                                <label class="space-y-1 erp-operation-field-span-12"><span class="label-mono text-[10px] text-secondary">Descripción</span><textarea name="description" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Qué incluye el pack y cómo se vende."></textarea></label>
                                <label class="space-y-1 erp-operation-field-span-12"><span class="label-mono text-[10px] text-secondary">Notas internas</span><textarea name="notes" rows="2" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Reglas internas, montaje, dependencias..."></textarea></label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">3</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Composición del pack</h4>
                                    <p class="erp-operation-block__copy">Añade los productos reales que forman el pack. La primera línea debería cubrir el componente principal.</p>
                                </div>
                            </div>
                            <div class="erp-operation-line-list">
                                <?php for ($i = 0; $i < 4; $i++): ?>
                                    <div class="erp-operation-line-card">
                                        <div class="erp-operation-line-card__head">
                                            <div class="flex items-start gap-3 min-w-0">
                                                <span class="erp-operation-line-card__index"><?php echo $i + 1; ?></span>
                                                <div class="min-w-0">
                                                    <h5 class="erp-operation-block__title !text-base"><?php echo $i === 0 ? 'Línea obligatoria' : 'Línea opcional'; ?></h5>
                                                    <p class="erp-operation-block__copy"><?php echo $i === 0 ? 'Debe contener al menos un producto base con cantidad.' : 'Déjala vacía si no hace falta más composición.'; ?></p>
                                                </div>
                                            </div>
                                            <span class="erp-operation-line-card__badge"><?php echo $i === 0 ? 'base' : 'extra'; ?></span>
                                        </div>
                                        <div class="erp-operation-line-card__grid">
                                            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Producto componente <?php echo $i + 1; ?></span><select name="component_product_id[]" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm"><option value="">Selecciona producto</option><?php foreach ($products as $product): ?><option value="<?php echo (int) ($product['id'] ?? 0); ?>"><?php echo s((string) ($product['name'] ?? '')); ?> · <?php echo s((string) ($product['sku'] ?? '')); ?></option><?php endforeach; ?></select></label>
                                            <label class="space-y-1"><span class="label-mono text-[10px] text-secondary">Cantidad</span><input type="number" name="quantity[]" min="0" step="0.01" value="<?php echo $i === 0 ? '1' : ''; ?>" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="1"></label>
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Packs reutilizables</h4>
                            <p class="text-sm text-white/72 mt-2">Un pack mezcla identidad comercial y composición física. Debe quedar claro qué se vende y qué se descuenta realmente.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Packs</p><p class="kpi-value"><?php echo $packCount; ?></p></div>
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Componentes</p><p class="kpi-value"><?php echo $componentRowsTotal; ?></p></div>
                            </div>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Definir SKU y nombre que negocio pueda reconocer.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Revisar coste y PVP antes de publicar el pack.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Confirmar que la primera línea contiene el componente principal.</span></li>
                            </ul>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">Si varios packs comparten piezas, repite el componente aquí; no dupliques productos maestros solo para representar combinaciones comerciales.</div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar pack</button>
                                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>

            <datalist id="erp-pack-categories"><?php foreach ($categories as $category): ?><option value="<?php echo s((string) $category['name']); ?>"></option><?php endforeach; ?></datalist>
            <datalist id="erp-pack-brands"><?php foreach ($brands as $brand): ?><option value="<?php echo s((string) $brand['name']); ?>"></option><?php endforeach; ?></datalist>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-packs-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-packs-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="name_asc">Orden: nombre A-Z</option>
            <option value="name_desc">Orden: nombre Z-A</option>
            <option value="components_desc">Orden: más componentes</option>
            <option value="pvp_desc">Orden: PVP alto-bajo</option>
        </select>
        <button type="button" id="erp-packs-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-packs-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input id="erp-packs-search" type="text" placeholder="Buscar pack, SKU o componente..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-packs-filter-state" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Estado: todos</option><option value="1">Activos</option><option value="0">Inactivos</option></select>
            <select id="erp-packs-filter-components" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Composición: todas</option><option value="single">1 componente</option><option value="bundle">2+ componentes</option></select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-packs-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-packs-col-toggle="sku" checked> SKU</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-packs-col-toggle="pack" checked> Pack</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-packs-col-toggle="components" checked> Componentes</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-packs-col-toggle="summary" checked> Resumen</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-packs-col-toggle="pvp" checked> PVP</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-packs-col-toggle="state" checked> Estado</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-packs-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1180px]">
                <thead><tr><th data-erp-packs-col="sku">SKU</th><th data-erp-packs-col="pack">Pack</th><th data-erp-packs-col="components" class="text-right">Componentes</th><th data-erp-packs-col="summary">Resumen</th><th data-erp-packs-col="pvp" class="text-right">PVP</th><th data-erp-packs-col="state">Estado</th></tr></thead>
                <tbody id="erp-packs-body">
                    <?php if ($packs === []): ?>
                        <tr data-erp-packs-empty-row="1"><td colspan="6" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay packs creados.</p></td></tr>
                    <?php else: foreach ($packs as $pack): ?>
                        <?php
                        $componentCount = (int) ($pack['component_count'] ?? 0);
                        $items = $pack['items'] ?? [];
                        $summaryParts = [];
                        foreach ($items as $item) {
                            $summaryParts[] = trim((string) ($item['component_name'] ?? '')) . ' x' . rtrim(rtrim(number_format((float) ($item['quantity'] ?? 0), 2, '.', ''), '0'), '.');
                        }
                        $summaryText = implode(' · ', $summaryParts);
                        $searchIndex = mb_strtolower(trim((string) $pack['sku'] . ' ' . (string) $pack['product_name'] . ' ' . $summaryText), 'UTF-8');
                        ?>
                        <tr class="erp-grid-row" data-erp-packs-row="1" data-search="<?php echo s($searchIndex); ?>" data-state="<?php echo (int) ($pack['is_active'] ?? 0); ?>" data-components="<?php echo $componentCount; ?>" data-name="<?php echo s(mb_strtolower((string) ($pack['product_name'] ?? ''), 'UTF-8')); ?>" data-pvp="<?php echo s((string) ((float) ($pack['price_sale'] ?? 0))); ?>">
                            <td data-erp-packs-col="sku"><span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo s((string) ($pack['sku'] ?? '')); ?></span></td>
                            <td data-erp-packs-col="pack"><p class="font-bold text-primary"><?php echo s((string) ($pack['product_name'] ?? '')); ?></p><?php if (!empty($pack['description'])): ?><p class="text-sm text-secondary mt-1 line-clamp-2"><?php echo s((string) $pack['description']); ?></p><?php endif; ?></td>
                            <td data-erp-packs-col="components" class="text-right font-bold text-primary"><?php echo $componentCount; ?></td>
                            <td data-erp-packs-col="summary"><p class="text-sm text-secondary"><?php echo s($summaryText !== '' ? $summaryText : 'Sin componentes.'); ?></p></td>
                            <td data-erp-packs-col="pvp" class="text-right font-bold text-primary"><?php echo number_format((float) ($pack['price_sale'] ?? 0), 2, ',', '.'); ?> €</td>
                            <td data-erp-packs-col="state"><?php echo (int) ($pack['is_active'] ?? 0) === 1 ? '<span class="inline-flex px-2 py-1 rounded-md bg-emerald-500/10 text-emerald-700 label-mono text-[10px]">Activo</span>' : '<span class="inline-flex px-2 py-1 rounded-md bg-slate-500/10 text-slate-700 label-mono text-[10px]">Inactivo</span>'; ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($packs) . ' packs';
    $tableFooterPerPageControl = '<select id="erp-packs-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-packs-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-packs-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-packs-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-packs-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function(){const root=document.getElementById('erp-packs-view');if(!root)return;const rows=Array.from(root.querySelectorAll('[data-erp-packs-row="1"]'));const emptyRow=root.querySelector('[data-erp-packs-empty-row="1"]');const body=root.querySelector('#erp-packs-body');const search=root.querySelector('#erp-packs-search');const state=root.querySelector('#erp-packs-filter-state');const components=root.querySelector('#erp-packs-filter-components');const sort=root.querySelector('#erp-packs-sort');const perPage=root.querySelector('#erp-packs-per-page');const prev=root.querySelector('#erp-packs-prev');const next=root.querySelector('#erp-packs-next');const summaryWrap=root.querySelector('.erp-packs-footer .label-mono');const pageLabel=root.querySelector('#erp-packs-page-label');const reset=root.querySelector('#erp-packs-reset');const filtersPanel=root.querySelector('#erp-packs-filters-panel');const columnsPanel=root.querySelector('#erp-packs-columns-panel');const filterToggle=root.querySelector('#erp-packs-filter-toggle');const columnsToggle=root.querySelector('#erp-packs-columns-toggle');const colToggles=Array.from(root.querySelectorAll('[data-erp-packs-col-toggle]'));let currentPage=1;function updateColumns(){colToggles.forEach((t)=>{const key=t.getAttribute('data-erp-packs-col-toggle');const hidden=!t.checked;root.querySelectorAll('[data-erp-packs-col="'+key+'"]').forEach((c)=>c.classList.toggle('erp-grid-hidden-col',hidden));});}function filteredRows(){const q=(search?.value||'').trim().toLowerCase();const st=(state?.value||'').trim();const comp=(components?.value||'').trim();return rows.filter((r)=>{if(q&&!String(r.dataset.search||'').includes(q))return false;if(st!==''&&String(r.dataset.state||'')!==st)return false;const count=parseInt(r.dataset.components||'0',10);if(comp==='single'&&count!==1)return false;if(comp==='bundle'&&count<2)return false;return true;});}function sortRows(items){const mode=sort?.value||'name_asc';items.sort((a,b)=>{if(mode==='name_desc')return String(b.dataset.name||'').localeCompare(String(a.dataset.name||''),'es');if(mode==='components_desc')return parseInt(b.dataset.components||'0',10)-parseInt(a.dataset.components||'0',10);if(mode==='pvp_desc')return parseFloat(b.dataset.pvp||'0')-parseFloat(a.dataset.pvp||'0');return String(a.dataset.name||'').localeCompare(String(b.dataset.name||''),'es');});return items;}function render(){const ordered=sortRows(filteredRows());const pageSize=parseInt(perPage?.value||'25',10);const total=ordered.length;const pages=Math.max(1,Math.ceil(total/pageSize));if(currentPage>pages)currentPage=pages;const start=(currentPage-1)*pageSize;const end=start+pageSize;const visibleSet=new Set(ordered.slice(start,end));rows.forEach((r)=>{r.style.display=visibleSet.has(r)?'':'none';});ordered.forEach((r)=>body.appendChild(r));if(emptyRow)emptyRow.style.display=total===0?'':'none';if(summaryWrap)summaryWrap.textContent='Mostrando '+(total===0?0:start+1)+'-'+Math.min(end,total)+' de '+total+' packs';if(pageLabel)pageLabel.textContent='Página '+currentPage+'/'+pages;if(prev)prev.disabled=currentPage<=1;if(next)next.disabled=currentPage>=pages;}function resetView(){if(search)search.value='';if(state)state.value='';if(components)components.value='';if(sort)sort.value='name_asc';if(perPage)perPage.value='25';colToggles.forEach((t)=>t.checked=true);currentPage=1;updateColumns();render();}[search,state,components,sort,perPage].forEach((n)=>{if(!n)return;n.addEventListener('input',()=>{currentPage=1;render();});n.addEventListener('change',()=>{currentPage=1;render();});});colToggles.forEach((t)=>t.addEventListener('change',updateColumns));if(prev)prev.addEventListener('click',()=>{currentPage-=1;render();});if(next)next.addEventListener('click',()=>{currentPage+=1;render();});if(reset)reset.addEventListener('click',resetView);if(filterToggle&&filtersPanel)filterToggle.addEventListener('click',()=>filtersPanel.classList.toggle('hidden'));if(columnsToggle&&columnsPanel)columnsToggle.addEventListener('click',()=>columnsPanel.classList.toggle('hidden'));updateColumns();render();})();
</script>
