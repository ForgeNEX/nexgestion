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

$openCreate = in_array(
    strtolower(trim((string) ($_GET['open_create'] ?? ''))),
    ['1', 'true', 'count'],
    true
);

$stockRows = erp_warehouse_fetch_stock($pdo);
$warehouses = erp_warehouse_fetch_options($pdo);
$products = erp_catalog_fetch_product_options($pdo, true);
$inventoryMoves = erp_warehouse_fetch_movements($pdo, 'inventory_count');
$baseAdminUrl = 'admin.php?view=erp_log_alm_inventario';
$baseRouteUrl = 'router.php?view=erp_log_alm_inventario';
$heroStyle = "background:linear-gradient(135deg, rgba(15,23,42,.96), rgba(14,165,233,.84)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Inventario';
    $moduleHeroDescription = 'Gestión operativa de Inventario.';
    ob_start();
?>
<button
                    type="button"
                    hx-get="<?php echo s($baseRouteUrl . '&open_create=count'); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="<?php echo s($baseAdminUrl . '&open_create=count'); ?>"
                    class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs"
                >
                    Nuevo conteo
                </button>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<?php require __DIR__ . '/../../../views/partials/erp_operation_form_styles.php'; ?>
<style>
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148,163,184,.10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148,163,184,.12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148,163,184,.05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-inventory-view">
    <?php if ($actionOk === true): ?>
        <div
            data-action-feedback="1"
            data-feedback-type="success"
            data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>"
            class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"
        >
            <p data-feedback-text="1" class="label-mono text-[10px] text-emerald-700">
                <?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>
            </p>
        </div>
    <?php elseif ($actionError): ?>
        <div
            data-action-feedback="1"
            data-feedback-type="error"
            data-feedback-message="<?php echo s((string) $actionError); ?>"
            class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"
        >
            <p data-feedback-text="1" class="label-mono text-[10px] text-red-700">
                <?php echo s((string) $actionError); ?>
            </p>
        </div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística · Almacenes</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Conteo físico y regularización sobre los saldos reales del ERP, sin salir del circuito de movimientos.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Saldos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($stockRows); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Conteos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($inventoryMoves); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Conteo guiado</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo conteo físico</h3>
                    <p class="text-sm text-secondary mt-2 max-w-3xl">El flujo se reduce a tres decisiones: qué almacén se cuenta, qué producto se revisa y cuál es la cantidad física real.</p>
                </div>
                <button
                    type="button"
                    hx-get="<?php echo s($baseRouteUrl); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="<?php echo s($baseAdminUrl); ?>"
                    class="inline-flex items-center justify-center px-4 h-10 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]"
                >
                    Cerrar alta
                </button>
            </div>

            <form
                method="post"
                action="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_inventory'); ?>"
                hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_inventory'); ?>"
                hx-target="#main-content"
                hx-swap="innerHTML"
                hx-push-url="<?php echo s($baseAdminUrl); ?>"
                hx-sync="#main-content:replace"
                class="space-y-4"
            >
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Ámbito del conteo</h4>
                                    <p class="erp-operation-block__copy">Define primero dónde se está contando. Esto acota el ajuste al almacén correcto.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Almacén *</span>
                                    <select name="warehouse_id" required data-core-select data-core-select-placeholder="Selecciona almacén" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <option value="">Selecciona almacén</option>
                                        <?php foreach ($warehouses as $warehouse): ?>
                                            <option value="<?php echo (int) $warehouse['id']; ?>">
                                                <?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">2</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Resultado del conteo</h4>
                                    <p class="erp-operation-block__copy">Selecciona el producto revisado y registra la cantidad física exacta observada en ese momento.</p>
                                </div>
                            </div>
                            <div class="erp-operation-line-list">
                                <div class="erp-operation-line-card">
                                    <div class="erp-operation-line-card__head">
                                        <div class="erp-operation-line-card__index">
                                            <span class="erp-operation-line-card__badge">1</span>
                                            <span>Línea de inventario</span>
                                        </div>
                                        <span class="erp-operation-line-card__meta">Debe contener producto y conteo físico.</span>
                                    </div>
                                    <div class="erp-operation-line-card__grid">
                                        <label class="space-y-1">
                                            <span class="label-mono text-[10px] text-secondary">Producto *</span>
                                            <select name="product_id" required data-core-select data-core-select-placeholder="Selecciona producto" class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                                <option value="">Selecciona producto</option>
                                                <?php foreach ($products as $product): ?>
                                                    <option value="<?php echo (int) $product['id']; ?>">
                                                        <?php echo s((string) $product['name'] . ' · ' . $product['sku']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>

                                        <label class="space-y-1">
                                            <span class="label-mono text-[10px] text-secondary">Conteo físico *</span>
                                            <input type="number" step="any" min="0" name="counted_quantity" required class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="0">
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">3</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Motivo o contexto</h4>
                                    <p class="erp-operation-block__copy">Añade una nota solo si el ajuste debe poder justificarse más tarde: conteo cíclico, revisión anual o incidencia.</p>
                                </div>
                            </div>
                            <label class="space-y-1 erp-operation-field-span-12">
                                <span class="label-mono text-[10px] text-secondary">Notas</span>
                                <textarea name="notes" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Conteo cíclico, revisión anual, incidencia, ajuste por descuadre..."></textarea>
                            </label>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Regularización física</h4>
                            <p class="text-sm text-white/72 mt-2">La única prioridad es reflejar lo que realmente hay, no lo que el sistema esperaba encontrar.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Saldos</p>
                                    <p class="kpi-value"><?php echo count($stockRows); ?></p>
                                </div>
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Conteos</p>
                                    <p class="kpi-value"><?php echo count($inventoryMoves); ?></p>
                                </div>
                            </div>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Seleccionar el almacén exacto que se está revisando.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Registrar el conteo físico real, aunque no coincida con el ERP.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Añadir nota solo si el ajuste requiere trazabilidad adicional.</span></li>
                            </ul>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">
                                Un conteo no confirma el saldo anterior: lo corrige. Si hay diferencia, lo importante es capturar la realidad física sin reinterpretarla.
                            </div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Registrar conteo</button>
                                <button
                                    type="button"
                                    hx-get="<?php echo s($baseRouteUrl); ?>"
                                    hx-target="#main-content"
                                    hx-swap="innerHTML"
                                    hx-push-url="<?php echo s($baseAdminUrl); ?>"
                                    class="px-4 h-11 rounded-xl border border-secondary/15 bg-neutral text-primary label-mono text-[10px]"
                                >
                                    Cancelar
                                </button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-inventory-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-inventory-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="updated_desc">Orden: recientes</option>
            <option value="qty_desc">Orden: cantidad alta</option>
            <option value="warehouse_asc">Orden: almacén A-Z</option>
        </select>
        <button type="button" id="erp-inventory-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-inventory-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php
    $tableToolbarContentHtml = trim((string) ob_get_clean());
    $tableToolbarClass = 'mb-3';
    include __DIR__ . '/../../../views/partials/core_table_toolbar.php';
    ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input id="erp-inventory-search" type="text" placeholder="Buscar por almacén, producto, SKU..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-inventory-filter-warehouse" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Almacén: todos</option>
                <?php foreach ($warehouses as $warehouse): ?>
                    <option value="<?php echo s(mb_strtolower((string) $warehouse['name'], 'UTF-8')); ?>">
                        <?php echo s((string) $warehouse['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select id="erp-inventory-filter-product" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Producto: todos</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?php echo s(mb_strtolower((string) $product['name'], 'UTF-8')); ?>">
                        <?php echo s((string) $product['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php
    $tableFiltersContentHtml = trim((string) ob_get_clean());
    $tableFiltersId = 'erp-inventory-filters-panel';
    $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
    include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <?php foreach (['warehouse' => 'Almacén', 'product' => 'Producto', 'sku' => 'SKU', 'quantity' => 'Saldo', 'updated' => 'Actualizado'] as $key => $label): ?>
                <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1">
                    <input type="checkbox" data-erp-inventory-col-toggle="<?php echo s($key); ?>" checked>
                    <?php echo s($label); ?>
                </label>
            <?php endforeach; ?>
        </div>
    <?php
    $tableColumnsContentHtml = trim((string) ob_get_clean());
    $tableColumnsId = 'erp-inventory-columns-panel';
    $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
    include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[980px]">
                <thead>
                    <tr>
                        <th data-erp-inventory-col="warehouse">Almacén</th>
                        <th data-erp-inventory-col="product">Producto</th>
                        <th data-erp-inventory-col="sku">SKU</th>
                        <th data-erp-inventory-col="quantity" class="text-right">Saldo</th>
                        <th data-erp-inventory-col="updated">Actualizado</th>
                    </tr>
                </thead>
                <tbody id="erp-inventory-body">
                    <?php if ($stockRows === []): ?>
                        <tr data-erp-inventory-empty-row="1">
                            <td colspan="5" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Todavía no hay saldos para inventariar.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($stockRows as $row): ?>
                            <?php
                            $searchIndex = mb_strtolower(trim((string) $row['warehouse_name'] . ' ' . (string) $row['product_name'] . ' ' . (string) $row['product_sku']), 'UTF-8');
                            $ts = strtotime((string) ($row['updated_at'] ?? '')) ?: 0;
                            ?>
                            <tr
                                class="erp-grid-row"
                                data-erp-inventory-row="1"
                                data-search="<?php echo s($searchIndex); ?>"
                                data-warehouse="<?php echo s(mb_strtolower((string) $row['warehouse_name'], 'UTF-8')); ?>"
                                data-product="<?php echo s(mb_strtolower((string) $row['product_name'], 'UTF-8')); ?>"
                                data-qty="<?php echo s((string) ((float) ($row['quantity'] ?? 0))); ?>"
                                data-date="<?php echo s((string) $ts); ?>"
                            >
                                <td data-erp-inventory-col="warehouse">
                                    <p class="font-bold text-primary"><?php echo s((string) $row['warehouse_name']); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) $row['warehouse_code']); ?></p>
                                </td>
                                <td data-erp-inventory-col="product"><?php echo s((string) $row['product_name']); ?></td>
                                <td data-erp-inventory-col="sku">
                                    <span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]">
                                        <?php echo s((string) $row['product_sku']); ?>
                                    </span>
                                </td>
                                <td data-erp-inventory-col="quantity" class="text-right font-bold text-primary">
                                    <?php echo s(erp_catalog_format_quantity($row['quantity'] ?? 0, (int) ($row['quantity_precision'] ?? 2), (string) ($row['unit_symbol'] ?? ''))); ?>
                                </td>
                                <td data-erp-inventory-col="updated" class="text-sm text-secondary"><?php echo s((string) ($row['updated_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($stockRows) . ' líneas inventariables';
    $tableFooterPerPageControl = '<select id="erp-inventory-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-inventory-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-inventory-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-inventory-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-inventory-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-inventory-view');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-erp-inventory-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-inventory-empty-row="1"]');
    const body = root.querySelector('#erp-inventory-body');
    const search = root.querySelector('#erp-inventory-search');
    const warehouse = root.querySelector('#erp-inventory-filter-warehouse');
    const product = root.querySelector('#erp-inventory-filter-product');
    const sort = root.querySelector('#erp-inventory-sort');
    const perPage = root.querySelector('#erp-inventory-per-page');
    const prev = root.querySelector('#erp-inventory-prev');
    const next = root.querySelector('#erp-inventory-next');
    const summaryWrap = root.querySelector('.erp-inventory-footer .label-mono');
    const pageLabel = root.querySelector('#erp-inventory-page-label');
    const reset = root.querySelector('#erp-inventory-reset');
    const filtersPanel = root.querySelector('#erp-inventory-filters-panel');
    const columnsPanel = root.querySelector('#erp-inventory-columns-panel');
    const filterToggle = root.querySelector('#erp-inventory-filter-toggle');
    const columnsToggle = root.querySelector('#erp-inventory-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-inventory-col-toggle]'));
    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-inventory-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-inventory-col="' + key + '"]').forEach((cell) => {
                cell.classList.toggle('erp-grid-hidden-col', hidden);
            });
        });
    }

    function filteredRows() {
        const q = (search?.value || '').trim().toLowerCase();
        const wh = (warehouse?.value || '').trim().toLowerCase();
        const pr = (product?.value || '').trim().toLowerCase();

        return rows.filter((row) => {
            if (q && !String(row.dataset.search || '').includes(q)) return false;
            if (wh && String(row.dataset.warehouse || '') !== wh) return false;
            if (pr && String(row.dataset.product || '') !== pr) return false;
            return true;
        });
    }

    function sortRows(items) {
        const mode = sort?.value || 'updated_desc';
        items.sort((a, b) => {
            if (mode === 'qty_desc') return parseFloat(b.dataset.qty || '0') - parseFloat(a.dataset.qty || '0');
            if (mode === 'warehouse_asc') return String(a.dataset.warehouse || '').localeCompare(String(b.dataset.warehouse || ''), 'es');
            return parseInt(b.dataset.date || '0', 10) - parseInt(a.dataset.date || '0', 10);
        });
        return items;
    }

    function render() {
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
        if (summaryWrap) summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' líneas inventariables';
        if (pageLabel) pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (warehouse) warehouse.value = '';
        if (product) product.value = '';
        if (sort) sort.value = 'updated_desc';
        if (perPage) perPage.value = '25';
        colToggles.forEach((toggle) => {
            toggle.checked = true;
        });
        currentPage = 1;
        updateColumns();
        render();
    }

    [search, warehouse, product, sort, perPage].forEach((node) => {
        if (!node) return;
        node.addEventListener('input', () => {
            currentPage = 1;
            render();
        });
        node.addEventListener('change', () => {
            currentPage = 1;
            render();
        });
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
