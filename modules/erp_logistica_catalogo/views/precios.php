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
$openCreate = in_array($openCreateRaw, ['1', 'true', 'price'], true);
$prices = erp_catalog_fetch_prices($pdo);
$products = erp_catalog_fetch_product_options($pdo);
$baseAdminUrl = 'admin.php?view=erp_log_cat_precios';
$baseRouteUrl = 'router.php?view=erp_log_cat_precios';
$heroStyle = "background:linear-gradient(135deg, rgba(109,40,217,.96), rgba(236,72,153,.82)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$customPriceCount = erp_catalog_count_custom_prices($pdo);
$basePriceCount = count($products);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Gestión de precios';
    $moduleHeroDescription = 'Gestión operativa de Gestion Precios.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=price'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=price'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">Nueva tarifa</button>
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

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-prices-view">
    <?php if ($actionOk === true): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p></div><?php elseif ($actionError): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística · Catálogo</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Capas comerciales sobre el producto maestro: PVP base en producto y tarifas adicionales para tramos, promociones o canal.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[320px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Base producto</p><p class="mt-2 text-3xl font-display font-bold"><?php echo $basePriceCount; ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Tarifas extra</p><p class="mt-2 text-3xl font-display font-bold"><?php echo $customPriceCount; ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div><p class="label-mono text-secondary mb-1">Alta guiada</p><h3 class="text-xl font-display font-bold text-primary uppercase">Nueva tarifa</h3><p class="text-sm text-secondary mt-2">El PVP base sigue viviendo en `Productos`. Aquí solo se definen capas comerciales adicionales por tramo, promo o canal.</p></div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_price'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_price'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="space-y-4">
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Producto base</h4>
                                    <p class="erp-operation-block__copy">Primero elige el producto sobre el que se añadirá esta capa de precio.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-12"><span class="label-mono text-[10px] text-secondary">Producto *</span><select name="product_id" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm"><option value="">Selecciona producto</option><?php foreach ($products as $product): ?><option value="<?php echo (int) ($product['id'] ?? 0); ?>"><?php echo s((string) ($product['name'] ?? '')); ?> · <?php echo s((string) ($product['sku'] ?? '')); ?></option><?php endforeach; ?></select></label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">2</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Definición comercial</h4>
                                    <p class="erp-operation-block__copy">Nombra la tarifa y fija el importe que aplicará sobre este producto.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-6"><span class="label-mono text-[10px] text-secondary">Tarifa *</span><input type="text" name="price_name" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="B2B, Promo verano, Mayoreo..."></label>
                                <label class="space-y-1 erp-operation-field-span-6"><span class="label-mono text-[10px] text-secondary">Importe *</span><input type="number" step="0.01" min="0" name="amount" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="0.00"></label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">3</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Condiciones de aplicación</h4>
                                    <p class="erp-operation-block__copy">Ajusta moneda, cantidad mínima y estado activo solo si realmente forman parte de la regla comercial.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-4"><span class="label-mono text-[10px] text-secondary">Moneda</span><input type="text" name="currency_code" value="EUR" maxlength="8" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary"></label>
                                <label class="space-y-1 erp-operation-field-span-4"><span class="label-mono text-[10px] text-secondary">Cantidad mínima</span><input type="number" min="1" step="1" name="min_quantity" value="1" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary"></label>
                                <label class="space-y-1 erp-operation-field-span-4 flex items-end"><span class="inline-flex items-center gap-2 h-11 px-4 rounded-2xl border border-secondary/15 bg-neutral text-sm text-primary"><input type="checkbox" name="is_active" value="1" checked> Tarifa activa</span></label>
                            </div>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Capas de precio</h4>
                            <p class="text-sm text-white/72 mt-2">Aquí no se corrige el PVP base; solo se crean reglas comerciales adicionales para un producto ya existente.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Base producto</p><p class="kpi-value"><?php echo $basePriceCount; ?></p></div>
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Tarifas extra</p><p class="kpi-value"><?php echo $customPriceCount; ?></p></div>
                            </div>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Elegir el producto correcto.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Nombrar la tarifa como la reconocerá negocio.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Revisar importe y cantidad mínima antes de activar.</span></li>
                            </ul>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">Si el precio debe sustituir al normal de todo el producto, seguramente no debería nacer aquí sino corregirse en el PVP base del producto maestro.</div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar tarifa</button>
                                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-prices-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-prices-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="product_asc">Orden: producto A-Z</option>
            <option value="amount_desc">Orden: importe mayor</option>
            <option value="amount_asc">Orden: importe menor</option>
            <option value="source_asc">Orden: origen</option>
        </select>
        <button type="button" id="erp-prices-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-prices-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-prices-search" type="text" placeholder="Buscar producto, SKU o tarifa..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-prices-filter-source" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Origen: todos</option><option value="base">Base producto</option><option value="custom">Tarifa extra</option></select>
            <select id="erp-prices-filter-state" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Estado: todos</option><option value="1">Activas</option><option value="0">Inactivas</option></select>
            <select id="erp-prices-filter-product" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Producto: todos</option><?php foreach ($products as $product): ?><option value="<?php echo (int) ($product['id'] ?? 0); ?>"><?php echo s((string) ($product['name'] ?? '')); ?></option><?php endforeach; ?></select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-prices-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-prices-col-toggle="product" checked> Producto</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-prices-col-toggle="price_name" checked> Tarifa</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-prices-col-toggle="source" checked> Origen</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-prices-col-toggle="amount" checked> Importe</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-prices-col-toggle="min_quantity" checked> Min. qty</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-prices-col-toggle="state" checked> Estado</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-prices-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1080px]">
                <thead><tr><th data-erp-prices-col="product">Producto</th><th data-erp-prices-col="price_name">Tarifa</th><th data-erp-prices-col="source">Origen</th><th data-erp-prices-col="amount" class="text-right">Importe</th><th data-erp-prices-col="min_quantity" class="text-right">Min. qty</th><th data-erp-prices-col="state">Estado</th></tr></thead>
                <tbody id="erp-prices-body">
                    <?php if ($prices === []): ?>
                        <tr data-erp-prices-empty-row="1"><td colspan="6" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay precios disponibles.</p></td></tr>
                    <?php else: foreach ($prices as $row): ?>
                        <?php
                        $sourceType = (string) ($row['source_type'] ?? 'custom');
                        $productId = (int) ($row['product_id'] ?? 0);
                        $searchIndex = mb_strtolower(trim((string) $row['product_name'] . ' ' . (string) $row['sku'] . ' ' . (string) $row['price_name']), 'UTF-8');
                        $amount = (float) ($row['amount'] ?? 0);
                        $isActive = (int) ($row['is_active'] ?? 0);
                        ?>
                        <tr class="erp-grid-row" data-erp-prices-row="1" data-search="<?php echo s($searchIndex); ?>" data-product="<?php echo $productId; ?>" data-source="<?php echo s($sourceType); ?>" data-state="<?php echo $isActive; ?>" data-product-name="<?php echo s(mb_strtolower((string) $row['product_name'], 'UTF-8')); ?>" data-amount="<?php echo s(number_format($amount, 2, '.', '')); ?>">
                            <td data-erp-prices-col="product"><p class="font-bold text-primary"><?php echo s((string) $row['product_name']); ?></p><p class="text-xs text-secondary mt-1"><?php echo s((string) $row['sku']); ?></p></td>
                            <td data-erp-prices-col="price_name"><span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo s((string) $row['price_name']); ?></span></td>
                            <td data-erp-prices-col="source"><?php echo $sourceType === 'base' ? '<span class="inline-flex px-2 py-1 rounded-md bg-emerald-500/10 text-emerald-700 label-mono text-[10px]">Base producto</span>' : '<span class="inline-flex px-2 py-1 rounded-md bg-amber-500/10 text-amber-700 label-mono text-[10px]">Tarifa extra</span>'; ?></td>
                            <td data-erp-prices-col="amount" class="text-right font-bold text-primary"><?php echo number_format($amount, 2, ',', '.'); ?> <?php echo s((string) ($row['currency_code'] ?? 'EUR')); ?></td>
                            <td data-erp-prices-col="min_quantity" class="text-right"><?php echo (int) ($row['min_quantity'] ?? 1); ?></td>
                            <td data-erp-prices-col="state"><?php echo $isActive === 1 ? '<span class="inline-flex px-2 py-1 rounded-md bg-emerald-500/10 text-emerald-700 label-mono text-[10px]">Activa</span>' : '<span class="inline-flex px-2 py-1 rounded-md bg-slate-500/10 text-slate-700 label-mono text-[10px]">Inactiva</span>'; ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($prices) . ' precios';
    $tableFooterPerPageControl = '<select id="erp-prices-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-prices-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-prices-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-prices-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-prices-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function(){const root=document.getElementById('erp-prices-view');if(!root)return;const rows=Array.from(root.querySelectorAll('[data-erp-prices-row="1"]'));const emptyRow=root.querySelector('[data-erp-prices-empty-row="1"]');const body=root.querySelector('#erp-prices-body');const search=root.querySelector('#erp-prices-search');const source=root.querySelector('#erp-prices-filter-source');const state=root.querySelector('#erp-prices-filter-state');const product=root.querySelector('#erp-prices-filter-product');const sort=root.querySelector('#erp-prices-sort');const perPage=root.querySelector('#erp-prices-per-page');const prev=root.querySelector('#erp-prices-prev');const next=root.querySelector('#erp-prices-next');const summaryWrap=root.querySelector('.erp-prices-footer .label-mono');const pageLabel=root.querySelector('#erp-prices-page-label');const reset=root.querySelector('#erp-prices-reset');const filtersPanel=root.querySelector('#erp-prices-filters-panel');const columnsPanel=root.querySelector('#erp-prices-columns-panel');const filterToggle=root.querySelector('#erp-prices-filter-toggle');const columnsToggle=root.querySelector('#erp-prices-columns-toggle');const colToggles=Array.from(root.querySelectorAll('[data-erp-prices-col-toggle]'));let currentPage=1;function updateColumns(){colToggles.forEach((t)=>{const key=t.getAttribute('data-erp-prices-col-toggle');const hidden=!t.checked;root.querySelectorAll('[data-erp-prices-col="'+key+'"]').forEach((c)=>c.classList.toggle('erp-grid-hidden-col',hidden));});}function filteredRows(){const q=(search?.value||'').trim().toLowerCase();const so=(source?.value||'').trim();const st=(state?.value||'').trim();const pr=(product?.value||'').trim();return rows.filter((r)=>{if(q&&!String(r.dataset.search||'').includes(q))return false;if(so&&String(r.dataset.source||'')!==so)return false;if(st!==''&&String(r.dataset.state||'')!==st)return false;if(pr&&String(r.dataset.product||'')!==pr)return false;return true;});}function sortRows(items){const mode=sort?.value||'product_asc';items.sort((a,b)=>{if(mode==='amount_desc')return parseFloat(b.dataset.amount||'0')-parseFloat(a.dataset.amount||'0');if(mode==='amount_asc')return parseFloat(a.dataset.amount||'0')-parseFloat(b.dataset.amount||'0');if(mode==='source_asc')return String(a.dataset.source||'').localeCompare(String(b.dataset.source||''),'es');return String(a.dataset.productName||'').localeCompare(String(b.dataset.productName||''),'es');});return items;}function render(){const ordered=sortRows(filteredRows());const pageSize=parseInt(perPage?.value||'25',10);const total=ordered.length;const pages=Math.max(1,Math.ceil(total/pageSize));if(currentPage>pages)currentPage=pages;const start=(currentPage-1)*pageSize;const end=start+pageSize;const visibleSet=new Set(ordered.slice(start,end));rows.forEach((r)=>{r.style.display=visibleSet.has(r)?'':'none';});ordered.forEach((r)=>body.appendChild(r));if(emptyRow)emptyRow.style.display=total===0?'':'none';if(summaryWrap)summaryWrap.textContent='Mostrando '+(total===0?0:start+1)+'-'+Math.min(end,total)+' de '+total+' precios';if(pageLabel)pageLabel.textContent='Página '+currentPage+'/'+pages;if(prev)prev.disabled=currentPage<=1;if(next)next.disabled=currentPage>=pages;}function resetView(){if(search)search.value='';if(source)source.value='';if(state)state.value='';if(product)product.value='';if(sort)sort.value='product_asc';if(perPage)perPage.value='25';colToggles.forEach((t)=>t.checked=true);currentPage=1;updateColumns();render();}[search,source,state,product,sort,perPage].forEach((n)=>{if(!n)return;n.addEventListener('input',()=>{currentPage=1;render();});n.addEventListener('change',()=>{currentPage=1;render();});});colToggles.forEach((t)=>t.addEventListener('change',updateColumns));if(prev)prev.addEventListener('click',()=>{currentPage-=1;render();});if(next)next.addEventListener('click',()=>{currentPage+=1;render();});if(reset)reset.addEventListener('click',resetView);if(filterToggle&&filtersPanel)filterToggle.addEventListener('click',()=>filtersPanel.classList.toggle('hidden'));if(columnsToggle&&columnsPanel)columnsToggle.addEventListener('click',()=>columnsPanel.classList.toggle('hidden'));updateColumns();render();})();
</script>
