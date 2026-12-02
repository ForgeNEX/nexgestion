<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

erp_warehouse_ensure_schema($pdo);

$movements = erp_warehouse_fetch_movements($pdo);
$warehouses = erp_warehouse_fetch_options($pdo);
$products = erp_catalog_fetch_product_options($pdo, true);
$heroStyle = "background:linear-gradient(135deg, rgba(18,47,82,.96), rgba(37,99,235,.84)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";

function erpWarehouseMovementBadge(string $type): array {
    return match ($type) {
        'entry' => ['Entrada', 'bg-emerald-500/10 text-emerald-700'],
        'exit' => ['Salida', 'bg-rose-500/10 text-rose-700'],
        'transfer_in' => ['Transferencia +', 'bg-sky-500/10 text-sky-700'],
        'transfer_out' => ['Transferencia -', 'bg-amber-500/10 text-amber-700'],
        default => ['Ajuste', 'bg-slate-500/10 text-slate-700'],
    };
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Movimientos';
    $moduleHeroDescription = 'Gestión operativa de Movimientos.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<style>
    .erp-grid-card { background:#fff; border:1px solid rgba(148,163,184,.12); border-radius:20px; }
    .erp-grid-table { width:100%; border-collapse:collapse; font-size:13px; }
    .erp-grid-table th { padding:14px 18px; text-align:left; font-size:10px; text-transform:uppercase; letter-spacing:.08em; color:#64748b; background:rgba(148,163,184,.10); }
    .erp-grid-table td { padding:16px 18px; border-top:1px solid rgba(148,163,184,.12); vertical-align:middle; }
    .erp-grid-row:hover { background:rgba(148,163,184,.05); }
    .erp-grid-empty { padding:48px 24px; text-align:center; color:#64748b; }
    .erp-grid-hidden-col { display:none; }
    .erp-grid-page-btn[disabled] { opacity:.45; pointer-events:none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-movements-view">
    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística · Almacenes</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Bitácora unificada de ajustes, entradas, salidas y transferencias sobre el stock real del ERP.</p>
            </div>
            <div class="grid grid-cols-2 gap-3 min-w-[320px]">
                <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Movimientos</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($movements); ?></p></div>
                <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3"><p class="label-mono text-white/60">Almacenes</p><p class="mt-2 text-3xl font-display font-bold"><?php echo count($warehouses); ?></p></div>
            </div>
        </div>
    </section>

    <?php ob_start(); ?>
        <button type="button" id="erp-movements-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-movements-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="date_desc">Orden: recientes</option><option value="date_asc">Orden: antiguos</option><option value="qty_desc">Orden: cantidad alta</option><option value="warehouse_asc">Orden: almacén A-Z</option></select>
        <button type="button" id="erp-movements-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-movements-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>
    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-movements-search" type="text" placeholder="Buscar por almacén, producto, SKU o nota..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-movements-filter-type" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Tipo: todos</option><option value="adjustment">Ajuste</option><option value="entry">Entrada</option><option value="exit">Salida</option><option value="transfer_in">Transferencia +</option><option value="transfer_out">Transferencia -</option></select>
            <select id="erp-movements-filter-warehouse" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Almacén: todos</option><?php foreach ($warehouses as $w): ?><option value="<?php echo s(mb_strtolower((string)$w['name'],'UTF-8')); ?>"><?php echo s((string)$w['name']); ?></option><?php endforeach; ?></select>
            <select id="erp-movements-filter-product" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20"><option value="">Producto: todos</option><?php foreach ($products as $p): ?><option value="<?php echo s(mb_strtolower((string)$p['name'],'UTF-8')); ?>"><?php echo s((string)$p['name']); ?></option><?php endforeach; ?></select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); $tableFiltersId = 'erp-movements-filters-panel'; $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3'; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>
    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <?php foreach (['type'=>'Tipo','warehouse'=>'Almacén','product'=>'Producto','sku'=>'SKU','quantity'=>'Cantidad','notes'=>'Notas','date'=>'Fecha'] as $key => $label): ?>
                <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1"><input type="checkbox" data-erp-movements-col-toggle="<?php echo s($key); ?>" checked> <?php echo s($label); ?></label>
            <?php endforeach; ?>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); $tableColumnsId = 'erp-movements-columns-panel'; $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3'; include __DIR__ . '/../../../views/partials/core_table_columns_panel.php'; ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1180px]">
                <thead><tr><th data-erp-movements-col="type">Tipo</th><th data-erp-movements-col="warehouse">Almacén</th><th data-erp-movements-col="product">Producto</th><th data-erp-movements-col="sku">SKU</th><th data-erp-movements-col="quantity" class="text-right">Cantidad</th><th data-erp-movements-col="notes">Notas</th><th data-erp-movements-col="date">Fecha</th></tr></thead>
                <tbody id="erp-movements-body">
                    <?php if ($movements === []): ?><tr data-erp-movements-empty-row="1"><td colspan="7" class="erp-grid-empty"><p class="label-mono text-[10px] text-secondary">Todavía no hay movimientos registrados.</p></td></tr><?php else: foreach ($movements as $row): $badge=erpWarehouseMovementBadge((string)($row['movement_type']??'')); $ts=strtotime((string)($row['created_at']??''))?:0; $searchIndex=mb_strtolower(trim((string)$row['warehouse_name'].' '.(string)$row['product_name'].' '.(string)$row['product_sku'].' '.(string)$row['notes']),'UTF-8'); ?>
                        <tr class="erp-grid-row" data-erp-movements-row="1" data-search="<?php echo s($searchIndex); ?>" data-type="<?php echo s((string)$row['movement_type']); ?>" data-warehouse="<?php echo s(mb_strtolower((string)$row['warehouse_name'],'UTF-8')); ?>" data-product="<?php echo s(mb_strtolower((string)$row['product_name'],'UTF-8')); ?>" data-qty="<?php echo s((string)((float)($row['quantity_delta']??0))); ?>" data-date="<?php echo s((string)$ts); ?>">
                            <td data-erp-movements-col="type"><span class="inline-flex px-2 py-1 rounded-md label-mono text-[10px] <?php echo s($badge[1]); ?>"><?php echo s($badge[0]); ?></span></td>
                            <td data-erp-movements-col="warehouse"><p class="font-bold text-primary"><?php echo s((string)$row['warehouse_name']); ?></p><p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string)$row['warehouse_code']); ?></p></td>
                            <td data-erp-movements-col="product"><?php echo s((string)$row['product_name']); ?></td>
                            <td data-erp-movements-col="sku"><span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]"><?php echo s((string)$row['product_sku']); ?></span></td>
                            <td data-erp-movements-col="quantity" class="text-right font-bold <?php echo ((float)($row['quantity_delta']??0))<0?'text-rose-600':'text-emerald-700'; ?>"><?php echo s(erp_catalog_format_quantity($row['quantity_delta'] ?? 0, (int) ($row['quantity_precision'] ?? 2), (string) ($row['unit_symbol'] ?? ''))); ?></td>
                            <td data-erp-movements-col="notes" class="text-sm text-secondary"><?php echo s((string)($row['notes']??'')); ?></td>
                            <td data-erp-movements-col="date" class="text-sm text-secondary"><?php echo s((string)($row['created_at']??'')); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($movements) . ' movimientos';
    $tableFooterPerPageControl = '<select id="erp-movements-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select>';
    $tableFooterNav = '<button type="button" id="erp-movements-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-movements-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-movements-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-movements-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>
<script>
(function(){const root=document.getElementById('erp-movements-view');if(!root)return;const rows=Array.from(root.querySelectorAll('[data-erp-movements-row="1"]'));const emptyRow=root.querySelector('[data-erp-movements-empty-row="1"]');const body=root.querySelector('#erp-movements-body');const search=root.querySelector('#erp-movements-search');const type=root.querySelector('#erp-movements-filter-type');const warehouse=root.querySelector('#erp-movements-filter-warehouse');const product=root.querySelector('#erp-movements-filter-product');const sort=root.querySelector('#erp-movements-sort');const perPage=root.querySelector('#erp-movements-per-page');const prev=root.querySelector('#erp-movements-prev');const next=root.querySelector('#erp-movements-next');const summaryWrap=root.querySelector('.erp-movements-footer .label-mono');const pageLabel=root.querySelector('#erp-movements-page-label');const reset=root.querySelector('#erp-movements-reset');const filtersPanel=root.querySelector('#erp-movements-filters-panel');const columnsPanel=root.querySelector('#erp-movements-columns-panel');const filterToggle=root.querySelector('#erp-movements-filter-toggle');const columnsToggle=root.querySelector('#erp-movements-columns-toggle');const colToggles=Array.from(root.querySelectorAll('[data-erp-movements-col-toggle]'));let currentPage=1;function updateColumns(){colToggles.forEach((t)=>{const key=t.getAttribute('data-erp-movements-col-toggle');const hidden=!t.checked;root.querySelectorAll('[data-erp-movements-col="'+key+'"]').forEach((c)=>c.classList.toggle('erp-grid-hidden-col',hidden));});}function filteredRows(){const q=(search?.value||'').trim().toLowerCase();const ty=(type?.value||'').trim();const wh=(warehouse?.value||'').trim().toLowerCase();const pr=(product?.value||'').trim().toLowerCase();return rows.filter((r)=>{if(q&&!String(r.dataset.search||'').includes(q))return false;if(ty&&String(r.dataset.type||'')!==ty)return false;if(wh&&String(r.dataset.warehouse||'')!==wh)return false;if(pr&&String(r.dataset.product||'')!==pr)return false;return true;});}function sortRows(items){const mode=sort?.value||'date_desc';items.sort((a,b)=>{if(mode==='date_asc')return parseInt(a.dataset.date||'0',10)-parseInt(b.dataset.date||'0',10);if(mode==='qty_desc')return Math.abs(parseFloat(b.dataset.qty||'0'))-Math.abs(parseFloat(a.dataset.qty||'0'));if(mode==='warehouse_asc')return String(a.dataset.warehouse||'').localeCompare(String(b.dataset.warehouse||''),'es');return parseInt(b.dataset.date||'0',10)-parseInt(a.dataset.date||'0',10);});return items;}function render(){const ordered=sortRows(filteredRows());const pageSize=parseInt(perPage?.value||'25',10);const total=ordered.length;const pages=Math.max(1,Math.ceil(total/pageSize));if(currentPage>pages)currentPage=pages;const start=(currentPage-1)*pageSize;const end=start+pageSize;const visibleSet=new Set(ordered.slice(start,end));rows.forEach((r)=>{r.style.display=visibleSet.has(r)?'':'none';});ordered.forEach((r)=>body.appendChild(r));if(emptyRow)emptyRow.style.display=total===0?'':'none';if(summaryWrap)summaryWrap.textContent='Mostrando '+(total===0?0:start+1)+'-'+Math.min(end,total)+' de '+total+' movimientos';if(pageLabel)pageLabel.textContent='Página '+currentPage+'/'+pages;if(prev)prev.disabled=currentPage<=1;if(next)next.disabled=currentPage>=pages;}function resetView(){if(search)search.value='';if(type)type.value='';if(warehouse)warehouse.value='';if(product)product.value='';if(sort)sort.value='date_desc';if(perPage)perPage.value='25';colToggles.forEach((t)=>t.checked=true);currentPage=1;updateColumns();render();}[search,type,warehouse,product,sort,perPage].forEach((n)=>{if(!n)return;n.addEventListener('input',()=>{currentPage=1;render();});n.addEventListener('change',()=>{currentPage=1;render();});});colToggles.forEach((t)=>t.addEventListener('change',updateColumns));if(prev)prev.addEventListener('click',()=>{currentPage-=1;render();});if(next)next.addEventListener('click',()=>{currentPage+=1;render();});if(reset)reset.addEventListener('click',resetView);if(filterToggle&&filtersPanel)filterToggle.addEventListener('click',()=>filtersPanel.classList.toggle('hidden'));if(columnsToggle&&columnsPanel)columnsToggle.addEventListener('click',()=>columnsPanel.classList.toggle('hidden'));updateColumns();render();})();
</script>
