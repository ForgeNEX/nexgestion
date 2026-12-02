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
$openCreate = in_array($openCreateRaw, ['1', 'true', 'brand'], true);
$brands = erp_catalog_fetch_brands($pdo);
$baseAdminUrl = 'admin.php?view=erp_log_cat_marcas';
$baseRouteUrl = 'router.php?view=erp_log_cat_marcas';
$heroStyle = "background:linear-gradient(135deg, rgba(67,37,12,.96), rgba(205,136,49,.86)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$usedCount = count(array_filter($brands, static fn(array $row): bool => (int) ($row['linked_count'] ?? 0) > 0));
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Marcas';
    $moduleHeroDescription = 'Gestión operativa de Marcas.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=brand'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=brand'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">Nueva marca</button>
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

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-brands-view">
    <?php if ($actionOk === true): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p></div><?php elseif ($actionError): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística · Catálogo</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Maestro de fabricantes, proveedores o líneas comerciales reutilizado por catálogo, ventas y reporting.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Marcas</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($brands); ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">En uso</p><p class="mt-2 text-3xl font-display font-bold"><?php echo $usedCount; ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta guiada</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nueva marca</h3>
                    <p class="text-sm text-secondary mt-2 max-w-3xl">La creación queda reducida a una sola decisión útil: cómo se llamará la marca en todo el ecosistema de catálogo y reporting.</p>
                </div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_brand'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_brand'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="space-y-4">
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Identidad comercial</h4>
                                    <p class="erp-operation-block__copy">Usa el nombre tal y como debe verse después en productos, tarifas, filtros y reporting.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-12">
                                    <span class="label-mono text-[10px] text-secondary">Nombre *</span>
                                    <input type="text" name="name" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Samsung, Bosch, ForgeNEX...">
                                </label>
                            </div>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Maestro de marca</h4>
                            <p class="text-sm text-white/72 mt-2">Esta alta es corta, pero afecta a producto, búsqueda y reporting. Conviene nombrar bien desde el inicio.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Marcas</p>
                                    <p class="kpi-value"><?php echo count($brands); ?></p>
                                </div>
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">En uso</p>
                                    <p class="kpi-value"><?php echo $usedCount; ?></p>
                                </div>
                            </div>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Escribir el nombre definitivo de la marca.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Evitar duplicados con variantes de mayúsculas o abreviaturas.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Guardar solo cuando la denominación vaya a reutilizarse en catálogo real.</span></li>
                            </ul>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">
                                Si una marca ya existe con otro formato, es mejor corregir la existente que crear otra casi igual y fragmentar el catálogo.
                            </div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar marca</button>
                                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-brands-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-brands-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="name_asc">Orden: nombre A-Z</option><option value="name_desc">Orden: nombre Z-A</option><option value="linked_desc">Orden: más usadas</option><option value="linked_asc">Orden: menos usadas</option></select>
        <button type="button" id="erp-brands-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-brands-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input id="erp-brands-search" type="text" placeholder="Buscar marca o slug..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-brands-filter-usage" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Uso: todas</option><option value="used">Con productos</option><option value="unused">Sin productos</option></select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-brands-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-brands-col-toggle="name" checked> Nombre</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-brands-col-toggle="slug" checked> Slug</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-brands-col-toggle="linked" checked> Productos</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-brands-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[820px]">
                <thead><tr><th data-erp-brands-col="name">Marca</th><th data-erp-brands-col="slug">Slug</th><th data-erp-brands-col="linked" class="text-right">Productos</th></tr></thead>
                <tbody id="erp-brands-body">
                    <?php if ($brands === []): ?><tr data-erp-brands-empty-row="1"><td colspan="3" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay marcas creadas.</p></td></tr>
                    <?php else: foreach ($brands as $row): $searchIndex = mb_strtolower(trim((string) $row['name'] . ' ' . (string) $row['slug']), 'UTF-8'); ?>
                        <tr class="erp-grid-row" data-erp-brands-row="1" data-search="<?php echo s($searchIndex); ?>" data-linked="<?php echo (int) ($row['linked_count'] ?? 0); ?>" data-name="<?php echo s(mb_strtolower((string) $row['name'], 'UTF-8')); ?>">
                            <td data-erp-brands-col="name"><p class="font-bold text-primary"><?php echo s((string) $row['name']); ?></p></td>
                            <td data-erp-brands-col="slug"><span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo s((string) $row['slug']); ?></span></td>
                            <td data-erp-brands-col="linked" class="text-right font-bold text-primary"><?php echo (int) ($row['linked_count'] ?? 0); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($brands) . ' marcas';
    $tableFooterPerPageControl = '<select id="erp-brands-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-brands-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-brands-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-brands-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-brands-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function(){const root=document.getElementById('erp-brands-view');if(!root)return;const rows=Array.from(root.querySelectorAll('[data-erp-brands-row="1"]'));const emptyRow=root.querySelector('[data-erp-brands-empty-row="1"]');const body=root.querySelector('#erp-brands-body');const search=root.querySelector('#erp-brands-search');const usage=root.querySelector('#erp-brands-filter-usage');const sort=root.querySelector('#erp-brands-sort');const perPage=root.querySelector('#erp-brands-per-page');const prev=root.querySelector('#erp-brands-prev');const next=root.querySelector('#erp-brands-next');const summaryWrap=root.querySelector('.erp-brands-footer .label-mono');const pageLabel=root.querySelector('#erp-brands-page-label');const reset=root.querySelector('#erp-brands-reset');const filtersPanel=root.querySelector('#erp-brands-filters-panel');const columnsPanel=root.querySelector('#erp-brands-columns-panel');const filterToggle=root.querySelector('#erp-brands-filter-toggle');const columnsToggle=root.querySelector('#erp-brands-columns-toggle');const colToggles=Array.from(root.querySelectorAll('[data-erp-brands-col-toggle]'));let currentPage=1;function updateColumns(){colToggles.forEach((t)=>{const key=t.getAttribute('data-erp-brands-col-toggle');const hidden=!t.checked;root.querySelectorAll('[data-erp-brands-col="'+key+'"]').forEach((c)=>c.classList.toggle('erp-grid-hidden-col',hidden));});}function filteredRows(){const q=(search?.value||'').trim().toLowerCase();const u=(usage?.value||'').trim();return rows.filter((r)=>{if(q&&!String(r.dataset.search||'').includes(q))return false;if(u==='used'&&parseInt(r.dataset.linked||'0',10)<=0)return false;if(u==='unused'&&parseInt(r.dataset.linked||'0',10)>0)return false;return true;});}function sortRows(items){const mode=sort?.value||'name_asc';items.sort((a,b)=>{if(mode==='name_desc')return String(b.dataset.name||'').localeCompare(String(a.dataset.name||''),'es');if(mode==='linked_desc')return parseInt(b.dataset.linked||'0',10)-parseInt(a.dataset.linked||'0',10);if(mode==='linked_asc')return parseInt(a.dataset.linked||'0',10)-parseInt(b.dataset.linked||'0',10);return String(a.dataset.name||'').localeCompare(String(b.dataset.name||''),'es');});return items;}function render(){const ordered=sortRows(filteredRows());const pageSize=parseInt(perPage?.value||'25',10);const total=ordered.length;const pages=Math.max(1,Math.ceil(total/pageSize));if(currentPage>pages)currentPage=pages;const start=(currentPage-1)*pageSize;const end=start+pageSize;const visibleSet=new Set(ordered.slice(start,end));rows.forEach((r)=>{r.style.display=visibleSet.has(r)?'':'none';});ordered.forEach((r)=>body.appendChild(r));if(emptyRow)emptyRow.style.display=total===0?'':'none';if(summaryWrap)summaryWrap.textContent='Mostrando '+(total===0?0:start+1)+'-'+Math.min(end,total)+' de '+total+' marcas';if(pageLabel)pageLabel.textContent='Página '+currentPage+'/'+pages;if(prev)prev.disabled=currentPage<=1;if(next)next.disabled=currentPage>=pages;}function resetView(){if(search)search.value='';if(usage)usage.value='';if(sort)sort.value='name_asc';if(perPage)perPage.value='25';colToggles.forEach((t)=>t.checked=true);currentPage=1;updateColumns();render();}[search,usage,sort,perPage].forEach((n)=>{if(!n)return;n.addEventListener('input',()=>{currentPage=1;render();});n.addEventListener('change',()=>{currentPage=1;render();});});colToggles.forEach((t)=>t.addEventListener('change',updateColumns));if(prev)prev.addEventListener('click',()=>{currentPage-=1;render();});if(next)next.addEventListener('click',()=>{currentPage+=1;render();});if(reset)reset.addEventListener('click',resetView);if(filterToggle&&filtersPanel)filterToggle.addEventListener('click',()=>filtersPanel.classList.toggle('hidden'));if(columnsToggle&&columnsPanel)columnsToggle.addEventListener('click',()=>columnsPanel.classList.toggle('hidden'));updateColumns();render();})();
</script>
