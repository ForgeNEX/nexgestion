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
$openCreate = in_array($openCreateRaw, ['1', 'true', 'attribute'], true);
$attributes = erp_catalog_fetch_attributes($pdo);
$inputTypeLabels = erp_catalog_attribute_input_type_labels();
$scopeLabels = erp_catalog_attribute_scope_labels();
$baseAdminUrl = 'admin.php?view=erp_log_cat_atributos';
$baseRouteUrl = 'router.php?view=erp_log_cat_atributos';
$heroStyle = "background:linear-gradient(135deg, rgba(53,16,91,.96), rgba(124,58,237,.84)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$variantCount = count(array_filter($attributes, static fn(array $row): bool => (string) ($row['scope'] ?? '') === 'variant'));
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Atributos';
    $moduleHeroDescription = 'Gestión operativa de Atributos.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=attribute'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=attribute'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">Nuevo atributo</button>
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

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-attributes-view">
    <?php if ($actionOk === true): ?><div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p></div><?php elseif ($actionError): ?><div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística · Catálogo</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Diccionario funcional para preparar variantes, fichas enriquecidas y filtros transversales del catálogo.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Atributos</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($attributes); ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">De variante</p><p class="mt-2 text-3xl font-display font-bold"><?php echo $variantCount; ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div><p class="label-mono text-secondary mb-1">Alta guiada</p><h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo atributo</h3><p class="text-sm text-secondary mt-2 max-w-3xl">El alta debe dejar claro qué dato se guarda, cómo se captura y si afecta a producto general o a variantes.</p></div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_attribute'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_attribute'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="space-y-4">
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Definición del atributo</h4>
                                    <p class="erp-operation-block__copy">Primero define el nombre visible; después decide el tipo de dato y si vive a nivel producto o variante.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-12"><span class="label-mono text-[10px] text-secondary">Nombre *</span><input type="text" name="name" required class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Color, Talla, Duración..."></label>
                                <label class="space-y-1 erp-operation-field-span-4"><span class="label-mono text-[10px] text-secondary">Tipo de dato</span><select name="input_type" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm"><?php foreach ($inputTypeLabels as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                                <label class="space-y-1 erp-operation-field-span-4"><span class="label-mono text-[10px] text-secondary">Ámbito</span><select name="scope" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm"><?php foreach ($scopeLabels as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                                <div class="erp-operation-field-span-4 rounded-2xl border border-secondary/10 bg-neutral px-4 py-3 text-sm text-secondary flex items-center">Se reutilizará después en fichas, variantes y filtros del catálogo.</div>
                            </div>
                        </section>
                    </div>
                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Diccionario funcional</h4>
                            <p class="text-sm text-white/72 mt-2">Un atributo bien definido evita rehacer fichas, combinaciones y filtros más adelante.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Atributos</p><p class="kpi-value"><?php echo count($attributes); ?></p></div>
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Variante</p><p class="kpi-value"><?php echo $variantCount; ?></p></div>
                            </div>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Nombrar el atributo como lo entiende negocio.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Elegir el tipo de dato correcto desde el inicio.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Definir bien el ámbito para no mezclar producto y variante.</span></li>
                            </ul>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">Si el atributo cambia entre combinaciones concretas, normalmente debe nacer como atributo de variante. Si describe siempre el producto, debe quedarse a nivel general.</div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Guardar atributo</button>
                                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-attributes-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-attributes-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="name_asc">Orden: nombre A-Z</option>
            <option value="name_desc">Orden: nombre Z-A</option>
            <option value="scope_asc">Orden: ámbito</option>
            <option value="type_asc">Orden: tipo de dato</option>
        </select>
        <button type="button" id="erp-attributes-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-attributes-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input id="erp-attributes-search" type="text" placeholder="Buscar atributo o slug..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-attributes-filter-scope" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Ámbito: todos</option><?php foreach ($scopeLabels as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select>
            <select id="erp-attributes-filter-type" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Tipo: todos</option><?php foreach ($inputTypeLabels as $value => $label): ?><option value="<?php echo s($value); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-attributes-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-attributes-col-toggle="name" checked> Atributo</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-attributes-col-toggle="slug" checked> Slug</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-attributes-col-toggle="input_type" checked> Tipo</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-attributes-col-toggle="scope" checked> Ámbito</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-attributes-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[900px]">
                <thead><tr><th data-erp-attributes-col="name">Atributo</th><th data-erp-attributes-col="slug">Slug</th><th data-erp-attributes-col="input_type">Tipo de dato</th><th data-erp-attributes-col="scope">Ámbito</th></tr></thead>
                <tbody id="erp-attributes-body">
                    <?php if ($attributes === []): ?>
                        <tr data-erp-attributes-empty-row="1"><td colspan="4" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay atributos creados.</p></td></tr>
                    <?php else: foreach ($attributes as $row): ?>
                        <?php $searchIndex = mb_strtolower(trim((string) $row['name'] . ' ' . (string) $row['slug']), 'UTF-8'); ?>
                        <tr class="erp-grid-row" data-erp-attributes-row="1" data-search="<?php echo s($searchIndex); ?>" data-name="<?php echo s(mb_strtolower((string) $row['name'], 'UTF-8')); ?>" data-scope="<?php echo s((string) $row['scope']); ?>" data-type="<?php echo s((string) $row['input_type']); ?>">
                            <td data-erp-attributes-col="name"><p class="font-bold text-primary"><?php echo s((string) $row['name']); ?></p></td>
                            <td data-erp-attributes-col="slug"><span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo s((string) $row['slug']); ?></span></td>
                            <td data-erp-attributes-col="input_type"><?php echo s($inputTypeLabels[(string) ($row['input_type'] ?? '')] ?? (string) ($row['input_type'] ?? '')); ?></td>
                            <td data-erp-attributes-col="scope"><?php echo s($scopeLabels[(string) ($row['scope'] ?? '')] ?? (string) ($row['scope'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($attributes) . ' atributos';
    $tableFooterPerPageControl = '<select id="erp-attributes-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-attributes-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-attributes-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-attributes-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-attributes-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function(){const root=document.getElementById('erp-attributes-view');if(!root)return;const rows=Array.from(root.querySelectorAll('[data-erp-attributes-row="1"]'));const emptyRow=root.querySelector('[data-erp-attributes-empty-row="1"]');const body=root.querySelector('#erp-attributes-body');const search=root.querySelector('#erp-attributes-search');const scope=root.querySelector('#erp-attributes-filter-scope');const type=root.querySelector('#erp-attributes-filter-type');const sort=root.querySelector('#erp-attributes-sort');const perPage=root.querySelector('#erp-attributes-per-page');const prev=root.querySelector('#erp-attributes-prev');const next=root.querySelector('#erp-attributes-next');const summaryWrap=root.querySelector('.erp-attributes-footer .label-mono');const pageLabel=root.querySelector('#erp-attributes-page-label');const reset=root.querySelector('#erp-attributes-reset');const filtersPanel=root.querySelector('#erp-attributes-filters-panel');const columnsPanel=root.querySelector('#erp-attributes-columns-panel');const filterToggle=root.querySelector('#erp-attributes-filter-toggle');const columnsToggle=root.querySelector('#erp-attributes-columns-toggle');const colToggles=Array.from(root.querySelectorAll('[data-erp-attributes-col-toggle]'));let currentPage=1;function updateColumns(){colToggles.forEach((t)=>{const key=t.getAttribute('data-erp-attributes-col-toggle');const hidden=!t.checked;root.querySelectorAll('[data-erp-attributes-col="'+key+'"]').forEach((c)=>c.classList.toggle('erp-grid-hidden-col',hidden));});}function filteredRows(){const q=(search?.value||'').trim().toLowerCase();const s=(scope?.value||'').trim();const ty=(type?.value||'').trim();return rows.filter((r)=>{if(q&&!String(r.dataset.search||'').includes(q))return false;if(s&&String(r.dataset.scope||'')!==s)return false;if(ty&&String(r.dataset.type||'')!==ty)return false;return true;});}function sortRows(items){const mode=sort?.value||'name_asc';items.sort((a,b)=>{if(mode==='name_desc')return String(b.dataset.name||'').localeCompare(String(a.dataset.name||''),'es');if(mode==='scope_asc')return String(a.dataset.scope||'').localeCompare(String(b.dataset.scope||''),'es');if(mode==='type_asc')return String(a.dataset.type||'').localeCompare(String(b.dataset.type||''),'es');return String(a.dataset.name||'').localeCompare(String(b.dataset.name||''),'es');});return items;}function render(){const ordered=sortRows(filteredRows());const pageSize=parseInt(perPage?.value||'25',10);const total=ordered.length;const pages=Math.max(1,Math.ceil(total/pageSize));if(currentPage>pages)currentPage=pages;const start=(currentPage-1)*pageSize;const end=start+pageSize;const visibleSet=new Set(ordered.slice(start,end));rows.forEach((r)=>{r.style.display=visibleSet.has(r)?'':'none';});ordered.forEach((r)=>body.appendChild(r));if(emptyRow)emptyRow.style.display=total===0?'':'none';if(summaryWrap)summaryWrap.textContent='Mostrando '+(total===0?0:start+1)+'-'+Math.min(end,total)+' de '+total+' atributos';if(pageLabel)pageLabel.textContent='Página '+currentPage+'/'+pages;if(prev)prev.disabled=currentPage<=1;if(next)next.disabled=currentPage>=pages;}function resetView(){if(search)search.value='';if(scope)scope.value='';if(type)type.value='';if(sort)sort.value='name_asc';if(perPage)perPage.value='25';colToggles.forEach((t)=>t.checked=true);currentPage=1;updateColumns();render();}[search,scope,type,sort,perPage].forEach((n)=>{if(!n)return;n.addEventListener('input',()=>{currentPage=1;render();});n.addEventListener('change',()=>{currentPage=1;render();});});colToggles.forEach((t)=>t.addEventListener('change',updateColumns));if(prev)prev.addEventListener('click',()=>{currentPage-=1;render();});if(next)next.addEventListener('click',()=>{currentPage+=1;render();});if(reset)reset.addEventListener('click',resetView);if(filterToggle&&filtersPanel)filterToggle.addEventListener('click',()=>filtersPanel.classList.toggle('hidden'));if(columnsToggle&&columnsPanel)columnsToggle.addEventListener('click',()=>columnsPanel.classList.toggle('hidden'));updateColumns();render();})();
</script>
