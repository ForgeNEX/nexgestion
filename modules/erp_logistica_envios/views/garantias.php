<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_shipping_ensure_schema($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

$openCreateRaw = strtolower(trim((string) ($_GET['open_create'] ?? '')));
$openCreate = in_array($openCreateRaw, ['1', 'true', 'warranty'], true);
$clientContextId = (int) ($_GET['client_id'] ?? 0);

$shipments = erp_shipping_fetch_shipment_options($pdo);
$orders = erp_sales_fetch_order_options($pdo);
$cases = erp_shipping_fetch_warranty_cases($pdo);
$statusOptions = erp_shipping_warranty_status_options();
$issueOptions = erp_shipping_issue_type_options();
$clientContextName = '';
if ($clientContextId > 0) {
    $orders = array_values(array_filter($orders, static fn(array $order): bool => (int) ($order['client_id'] ?? 0) === $clientContextId));
    $shipments = array_values(array_filter($shipments, static fn(array $shipment): bool => (int) ($shipment['client_id'] ?? 0) === $clientContextId));
    $cases = array_values(array_filter($cases, static fn(array $case): bool => (int) ($case['client_id'] ?? 0) === $clientContextId));
    $clientOptions = erp_sales_fetch_client_options($pdo);
    foreach ($clientOptions as $option) {
        if ((int) ($option['id'] ?? 0) === $clientContextId) {
            $clientContextName = trim((string) ($option['name'] ?? ''));
            break;
        }
    }
}
$contextSuffix = $clientContextId > 0 ? '&client_id=' . $clientContextId : '';
$baseAdminUrl = 'admin.php?view=erp_log_env_garantias' . $contextSuffix;
$baseRouteUrl = 'router.php?view=erp_log_env_garantias' . $contextSuffix;
$heroStyle = "background:linear-gradient(135deg, rgba(61,24,46,.96), rgba(186,77,133,.86)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Garantias';
    $moduleHeroDescription = 'Gestión operativa de Garantias.';
    ob_start();
?>
<button type="button" hx-get="<?php echo s($baseRouteUrl . '&open_create=warranty'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl . '&open_create=warranty'); ?>" class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs hover:brightness-95 transition-all">
                    Nuevo caso
                </button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<style>
    .erp-grid-card { background: #fff; border: 1px solid rgba(148,163,184,.12); border-radius: 20px; }
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148,163,184,.10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148,163,184,.12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148,163,184,.05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-panel { background: #fff; border: 1px solid rgba(148,163,184,.12); border-radius: 20px; }
    .erp-grid-panel[hidden] { display: none !important; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-warranties-view">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p></div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p data-feedback-text="1" class="label-mono text-[10px] text-red-700"><?php echo s((string) $actionError); ?></p></div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">
                    <?php if ($clientContextId > 0): ?>
                        Casos de postventa y garantías del cliente <?php echo s($clientContextName !== '' ? $clientContextName : ('#' . $clientContextId)); ?>.
                    <?php else: ?>
                        La postventa entra como backoffice de casos, no como formulario permanente.
                    <?php endif; ?>
                </p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Casos</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($cases); ?></p></div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Expediciones</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($shipments); ?></p></div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div><p class="label-mono text-secondary mb-1">Postventa</p><h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo caso</h3></div>
                <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cerrar alta</button>
            </div>
            <form method="post" action="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_save_warranty'); ?>" hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_envios_save_warranty'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" hx-sync="#main-content:replace" class="erp-inline-form-shell space-y-4">
                <div class="erp-inline-form-grid">
                    <label class="space-y-1 erp-inline-form-span-2">
                        <span class="label-mono text-[10px] text-secondary">Pedido *</span>
                        <select name="order_id" required data-core-select data-core-select-placeholder="Selecciona pedido" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <option value="">Selecciona pedido</option>
                            <?php foreach ($orders as $order): ?>
                                <option value="<?php echo (int) $order['id']; ?>"><?php echo s((string) $order['order_number'] . ' · ' . ($order['client_name'] ?: 'Cliente')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1 erp-inline-form-span-2">
                        <span class="label-mono text-[10px] text-secondary">Expedición</span>
                        <select name="shipment_id" data-core-select data-core-select-placeholder="Opcional" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <option value="">Sin expedición concreta</option>
                            <?php foreach ($shipments as $shipment): ?>
                                <option value="<?php echo (int) $shipment['id']; ?>"><?php echo s((string) $shipment['shipment_number'] . ' · ' . $shipment['order_number']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Estado</span>
                        <select name="status" data-core-select data-core-select-search="false" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <?php foreach ($statusOptions as $key => $label): ?><option value="<?php echo s($key); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Motivo</span>
                        <select name="issue_type" data-core-select data-core-select-search="false" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                            <?php foreach ($issueOptions as $key => $label): ?><option value="<?php echo s($key); ?>"><?php echo s($label); ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Descripción</span>
                        <textarea name="notes" rows="4" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Qué ocurre, cuándo y con qué impacto"></textarea>
                    </label>
                    <label class="space-y-1">
                        <span class="label-mono text-[10px] text-secondary">Resolución</span>
                        <textarea name="resolution_notes" rows="4" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Opcional"></textarea>
                    </label>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button" hx-get="<?php echo s($baseRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($baseAdminUrl); ?>" class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]">Cancelar</button>
                    <button type="submit" class="px-5 h-11 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Registrar caso</button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-warranties-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-warranties-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="recent">Orden: recientes</option>
            <option value="status">Orden: estado</option>
            <option value="issue">Orden: motivo</option>
        </select>
        <button type="button" id="erp-warranties-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-warranties-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>
    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-warranties-search" type="text" placeholder="Buscar por caso, pedido o cliente..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-warranties-filter-status" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Estado: todos</option><?php foreach ($statusOptions as $key => $label): ?><option value="<?php echo s($key); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select>
            <select id="erp-warranties-filter-issue" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Motivo: todos</option><?php foreach ($issueOptions as $key => $label): ?><option value="<?php echo s($key); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select>
            <?php if ($clientContextId > 0): ?>
                <div class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 flex items-center label-mono text-[10px] text-primary">Cliente: <?php echo s($clientContextName !== '' ? $clientContextName : ('#' . $clientContextId)); ?></div>
            <?php else: ?>
                <select id="erp-warranties-filter-shipment" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Expedición: todas</option><option value="with">Con expedición</option><option value="without">Sin expedición</option></select>
            <?php endif; ?>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-warranties-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-warranties-col-toggle="case" checked> Caso</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-warranties-col-toggle="order" checked> Pedido</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-warranties-col-toggle="client" checked> Cliente</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-warranties-col-toggle="shipment" checked> Expedición</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-warranties-col-toggle="status" checked> Estado</label>
            <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-warranties-col-toggle="issue" checked> Motivo</label>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-warranties-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1020px]">
                <thead><tr><th data-erp-warranties-col="case">Caso</th><th data-erp-warranties-col="order">Pedido</th><th data-erp-warranties-col="client">Cliente</th><th data-erp-warranties-col="shipment">Expedición</th><th data-erp-warranties-col="status">Estado</th><th data-erp-warranties-col="issue">Motivo</th></tr></thead>
                <tbody id="erp-warranties-body">
                    <?php if ($cases === []): ?>
                        <tr data-erp-warranties-empty-row="1"><td colspan="6" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay garantías registradas.</p></td></tr>
                    <?php else: ?>
                        <?php foreach ($cases as $case): ?>
                            <?php
                            $clientName = (string) ($case['client_name'] ?: 'Cliente');
                            $shipmentNumber = (string) ($case['shipment_number'] ?: '-');
                            $issueLabel = (string) ($issueOptions[$case['issue_type']] ?? $case['issue_type']);
                            $searchIndex = mb_strtolower(trim((string) $case['case_number'] . ' ' . (string) $case['order_number'] . ' ' . $clientName . ' ' . $shipmentNumber), 'UTF-8');
                            ?>
                            <tr class="erp-grid-row" data-erp-warranties-row="1" data-search="<?php echo s($searchIndex); ?>" data-status="<?php echo s((string) ($case['status'] ?? 'open')); ?>" data-issue="<?php echo s((string) ($case['issue_type'] ?? 'general')); ?>" data-shipment="<?php echo $shipmentNumber === '-' ? 'without' : 'with'; ?>">
                                <td data-erp-warranties-col="case"><p class="font-bold text-primary"><?php echo s((string) $case['case_number']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) $case['created_at']); ?></p></td>
                                <td data-erp-warranties-col="order" class="text-sm text-secondary"><?php echo s((string) $case['order_number']); ?></td>
                                <td data-erp-warranties-col="client" class="text-sm text-secondary"><?php echo s($clientName); ?></td>
                                <td data-erp-warranties-col="shipment" class="text-sm text-secondary"><?php echo s($shipmentNumber); ?></td>
                                <td data-erp-warranties-col="status"><span class="inline-flex px-2.5 py-1 rounded-full bg-primary/5 text-primary label-mono text-[10px]"><?php echo s(erp_shipping_warranty_status_label((string) $case['status'])); ?></span></td>
                                <td data-erp-warranties-col="issue" class="text-sm text-secondary"><?php echo s($issueLabel); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($cases) . ' casos';
    $tableFooterPerPageControl = '<select id="erp-warranties-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-warranties-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-warranties-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-warranties-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-warranties-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-warranties-view');
    if (!root) return;
    const rows = Array.from(root.querySelectorAll('[data-erp-warranties-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-warranties-empty-row="1"]');
    const body = root.querySelector('#erp-warranties-body');
    const search = root.querySelector('#erp-warranties-search');
    const status = root.querySelector('#erp-warranties-filter-status');
    const issue = root.querySelector('#erp-warranties-filter-issue');
    const shipment = root.querySelector('#erp-warranties-filter-shipment');
    const sort = root.querySelector('#erp-warranties-sort');
    const perPage = root.querySelector('#erp-warranties-per-page');
    const prev = root.querySelector('#erp-warranties-prev');
    const next = root.querySelector('#erp-warranties-next');
    const summaryWrap = root.querySelector('.erp-warranties-footer .label-mono');
    const pageLabel = root.querySelector('#erp-warranties-page-label');
    const reset = root.querySelector('#erp-warranties-reset');
    const filtersPanel = root.querySelector('#erp-warranties-filters-panel');
    const columnsPanel = root.querySelector('#erp-warranties-columns-panel');
    const filterToggle = root.querySelector('#erp-warranties-filter-toggle');
    const columnsToggle = root.querySelector('#erp-warranties-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-warranties-col-toggle]'));
    let currentPage = 1;
    function updateColumns(){ colToggles.forEach((t)=>{ const k=t.getAttribute('data-erp-warranties-col-toggle'); const hidden=!t.checked; root.querySelectorAll('[data-erp-warranties-col="'+k+'"]').forEach((c)=>c.classList.toggle('erp-grid-hidden-col', hidden)); });}
    function filteredRows(){ const q=(search?.value||'').trim().toLowerCase(); const st=(status?.value||'').trim().toLowerCase(); const is=(issue?.value||'').trim().toLowerCase(); const sh=(shipment?.value||'').trim().toLowerCase(); return rows.filter((r)=>{ if(q && !String(r.dataset.search||'').includes(q)) return false; if(st && String(r.dataset.status||'')!==st) return false; if(is && String(r.dataset.issue||'')!==is) return false; if(sh && String(r.dataset.shipment||'')!==sh) return false; return true; });}
    function sortRows(items){ const mode=sort?.value||'recent'; items.sort((a,b)=>{ if(mode==='status') return String(a.dataset.status||'').localeCompare(String(b.dataset.status||''),'es'); if(mode==='issue') return String(a.dataset.issue||'').localeCompare(String(b.dataset.issue||''),'es'); return 0; }); return items; }
    function render(){ const ordered=sortRows(filteredRows()); const pageSize=parseInt(perPage?.value||'25',10); const total=ordered.length; const pages=Math.max(1,Math.ceil(total/pageSize)); if(currentPage>pages) currentPage=pages; const start=(currentPage-1)*pageSize; const end=start+pageSize; const visibleSet=new Set(ordered.slice(start,end)); rows.forEach((r)=>{ r.style.display=visibleSet.has(r)?'':'none'; }); ordered.forEach((r)=>body.appendChild(r)); if(emptyRow) emptyRow.style.display=total===0?'':'none'; if(summaryWrap) summaryWrap.textContent='Mostrando '+(total===0?0:start+1)+'-'+Math.min(end,total)+' de '+total+' casos'; if(pageLabel) pageLabel.textContent='Página '+currentPage+'/'+pages; if(prev) prev.disabled=currentPage<=1; if(next) next.disabled=currentPage>=pages; }
    function resetView(){ if(search) search.value=''; if(status) status.value=''; if(issue) issue.value=''; if(shipment) shipment.value=''; if(sort) sort.value='recent'; if(perPage) perPage.value='25'; colToggles.forEach((t)=>t.checked=true); currentPage=1; updateColumns(); render(); }
    [search,status,issue,shipment,sort,perPage].forEach((n)=>{ if(!n) return; n.addEventListener('input', ()=>{ currentPage=1; render(); }); n.addEventListener('change', ()=>{ currentPage=1; render(); }); });
    colToggles.forEach((t)=>t.addEventListener('change', updateColumns));
    if(prev) prev.addEventListener('click', ()=>{ currentPage-=1; render(); });
    if(next) next.addEventListener('click', ()=>{ currentPage+=1; render(); });
    if(reset) reset.addEventListener('click', resetView);
    if(filterToggle && filtersPanel) filterToggle.addEventListener('click', ()=>filtersPanel.classList.toggle('hidden'));
    if(columnsToggle && columnsPanel) columnsToggle.addEventListener('click', ()=>columnsPanel.classList.toggle('hidden'));
    updateColumns(); render();
})();
</script>
