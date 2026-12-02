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
    ['1', 'true', 'exit'],
    true
);

$rows = erp_warehouse_fetch_movements($pdo, 'exit');
$warehouses = erp_warehouse_fetch_options($pdo);
$locations = erp_warehouse_fetch_location_options($pdo);
$products = erp_catalog_fetch_product_options($pdo, true);
$baseAdminUrl = 'admin.php?view=erp_log_alm_salidas';
$baseRouteUrl = 'router.php?view=erp_log_alm_salidas';
$heroStyle = "background:linear-gradient(135deg, rgba(127,29,29,.96), rgba(239,68,68,.84)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Salidas';
    $moduleHeroDescription = 'Gestión operativa de Salidas.';
    ob_start();
?>
<button
                    type="button"
                    hx-get="<?php echo s($baseRouteUrl . '&open_create=exit'); ?>"
                    hx-target="#main-content"
                    hx-swap="innerHTML"
                    hx-push-url="<?php echo s($baseAdminUrl . '&open_create=exit'); ?>"
                    class="bg-primary text-white px-5 h-11 rounded-xl font-display font-bold text-sm uppercase tracking-tight shadow-xs"
                >
                    Nueva salida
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

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-exits-view">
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
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Consumos, bajas y retiros manuales controlados, con validación de stock disponible.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Salidas</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($rows); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Almacenes</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($warehouses); ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Salida guiada</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nueva salida</h3>
                    <p class="text-sm text-secondary mt-2 max-w-3xl">La baja se resuelve en una sola lectura: desde dónde sale, qué material consume y por qué queda trazado.</p>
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
                action="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_exit'); ?>"
                hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_exit'); ?>"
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
                                    <h4 class="erp-operation-block__title">Origen de la salida</h4>
                                    <p class="erp-operation-block__copy">Indica el almacén y, si se conoce, la ubicación exacta desde la que debe descontarse el stock.</p>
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

                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Ubicación origen</span>
                                    <select name="source_location_id" data-core-select data-core-select-placeholder="Picking automático" class="w-full rounded-2xl border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary">
                                        <option value="">Picking automático</option>
                                        <?php foreach ($locations as $location): ?>
                                            <option value="<?php echo (int) $location['id']; ?>">
                                                <?php echo s((string) $location['code'] . ' · ' . $location['name']); ?>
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
                                    <h4 class="erp-operation-block__title">Material a descontar</h4>
                                    <p class="erp-operation-block__copy">Selecciona el artículo y la cantidad real que sale. Si no indicas ubicación, el sistema hará picking automático.</p>
                                </div>
                            </div>
                            <div class="erp-operation-line-list">
                                <div class="erp-operation-line-card">
                                    <div class="erp-operation-line-card__head">
                                        <div class="erp-operation-line-card__index">
                                            <span class="erp-operation-line-card__badge">1</span>
                                            <span>Línea de salida</span>
                                        </div>
                                        <span class="erp-operation-line-card__meta">Debe contener producto y cantidad.</span>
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
                                            <span class="label-mono text-[10px] text-secondary">Cantidad *</span>
                                            <input type="number" step="any" min="0" name="quantity" required class="w-full rounded-2xl border border-secondary/15 bg-white px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="3">
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">3</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Motivo del movimiento</h4>
                                    <p class="erp-operation-block__copy">Registra una nota cuando la salida deba poder explicarse después: consumo, merma, baja o retirada.</p>
                                </div>
                            </div>
                            <label class="space-y-1 erp-operation-field-span-12">
                                <span class="label-mono text-[10px] text-secondary">Notas</span>
                                <textarea name="notes" rows="3" class="w-full rounded-[1.25rem] border border-secondary/15 bg-neutral px-4 py-3 text-sm outline-hidden focus:border-tertiary" placeholder="Consumo interno, baja, merma, retirada manual..."></textarea>
                            </label>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Baja de stock</h4>
                            <p class="text-sm text-white/72 mt-2">Antes de confirmar, solo importa validar origen, artículo y cantidad real descontada.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Salidas</p>
                                    <p class="kpi-value"><?php echo count($rows); ?></p>
                                </div>
                                <div class="erp-operation-summary-kpi">
                                    <p class="kpi-label">Productos</p>
                                    <p class="kpi-value"><?php echo count($products); ?></p>
                                </div>
                            </div>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>Verificar el almacén correcto.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Indicar ubicación solo si el retiro debe salir de un punto concreto.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Registrar la cantidad real para no forzar descuadres posteriores.</span></li>
                            </ul>
                        </section>

                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">
                                Si no seleccionas ubicación, el sistema consumirá primero stock sin ubicar y después el disponible en ubicaciones con saldo.
                            </div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="px-5 h-12 rounded-xl bg-primary text-white font-display font-bold text-sm uppercase tracking-tight">Registrar salida</button>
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
        <button type="button" id="erp-exits-filter-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Filtros</button>
        <select id="erp-exits-sort" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">
            <option value="date_desc">Orden: recientes</option>
            <option value="qty_desc">Orden: cantidad alta</option>
            <option value="warehouse_asc">Orden: almacén A-Z</option>
        </select>
        <button type="button" id="erp-exits-columns-toggle" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Columnas</button>
        <button type="button" id="erp-exits-reset" class="bg-neutral px-4 h-10 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Restablecer vista</button>
    <?php
    $tableToolbarContentHtml = trim((string) ob_get_clean());
    $tableToolbarClass = 'mb-3';
    include __DIR__ . '/../../../views/partials/core_table_toolbar.php';
    ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input id="erp-exits-search" type="text" placeholder="Buscar por almacén, producto, SKU..." class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
            <select id="erp-exits-filter-warehouse" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
                <option value="">Almacén: todos</option>
                <?php foreach ($warehouses as $warehouse): ?>
                    <option value="<?php echo s(mb_strtolower((string) $warehouse['name'], 'UTF-8')); ?>">
                        <?php echo s((string) $warehouse['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select id="erp-exits-filter-product" class="bg-neutral px-3 h-10 rounded-md border border-secondary/20">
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
    $tableFiltersId = 'erp-exits-filters-panel';
    $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
    include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <?php foreach (['warehouse' => 'Almacén', 'product' => 'Producto', 'sku' => 'SKU', 'quantity' => 'Cantidad', 'notes' => 'Notas', 'date' => 'Fecha'] as $key => $label): ?>
                <label class="label-mono text-[9px] text-primary inline-flex items-center gap-1">
                    <input type="checkbox" data-erp-exits-col-toggle="<?php echo s($key); ?>" checked>
                    <?php echo s($label); ?>
                </label>
            <?php endforeach; ?>
        </div>
    <?php
    $tableColumnsContentHtml = trim((string) ob_get_clean());
    $tableColumnsId = 'erp-exits-columns-panel';
    $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
    include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[1080px]">
                <thead>
                    <tr>
                        <th data-erp-exits-col="warehouse">Almacén</th>
                        <th data-erp-exits-col="product">Producto</th>
                        <th data-erp-exits-col="sku">SKU</th>
                        <th data-erp-exits-col="quantity" class="text-right">Cantidad</th>
                        <th data-erp-exits-col="notes">Notas</th>
                        <th data-erp-exits-col="date">Fecha</th>
                    </tr>
                </thead>
                <tbody id="erp-exits-body">
                    <?php if ($rows === []): ?>
                        <tr data-erp-exits-empty-row="1">
                            <td colspan="6" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Todavía no hay salidas registradas.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $ts = strtotime((string) ($row['created_at'] ?? '')) ?: 0;
                            $searchIndex = mb_strtolower(
                                trim((string) $row['warehouse_name'] . ' ' . (string) $row['product_name'] . ' ' . (string) $row['product_sku'] . ' ' . (string) $row['notes']),
                                'UTF-8'
                            );
                            ?>
                            <tr
                                class="erp-grid-row"
                                data-erp-exits-row="1"
                                data-search="<?php echo s($searchIndex); ?>"
                                data-warehouse="<?php echo s(mb_strtolower((string) $row['warehouse_name'], 'UTF-8')); ?>"
                                data-product="<?php echo s(mb_strtolower((string) $row['product_name'], 'UTF-8')); ?>"
                                data-qty="<?php echo s((string) abs((float) ($row['quantity_delta'] ?? 0))); ?>"
                                data-date="<?php echo s((string) $ts); ?>"
                            >
                                <td data-erp-exits-col="warehouse">
                                    <p class="font-bold text-primary"><?php echo s((string) $row['warehouse_name']); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) $row['warehouse_code']); ?></p>
                                </td>
                                <td data-erp-exits-col="product"><?php echo s((string) $row['product_name']); ?></td>
                                <td data-erp-exits-col="sku">
                                    <span class="inline-flex px-2 py-1 rounded-md bg-primary/5 text-primary label-mono text-[10px]">
                                        <?php echo s((string) $row['product_sku']); ?>
                                    </span>
                                </td>
                                <td data-erp-exits-col="quantity" class="text-right font-bold text-rose-600">
                                    <?php echo s(erp_catalog_format_quantity(abs((float) ($row['quantity_delta'] ?? 0)), (int) ($row['quantity_precision'] ?? 2), (string) ($row['unit_symbol'] ?? ''))); ?>
                                </td>
                                <td data-erp-exits-col="notes" class="text-sm text-secondary"><?php echo s((string) ($row['notes'] ?? '')); ?></td>
                                <td data-erp-exits-col="date" class="text-sm text-secondary"><?php echo s((string) ($row['created_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
    $tableFooterSummary = 'Mostrando 0 de ' . count($rows) . ' salidas';
    $tableFooterPerPageControl = '<select id="erp-exits-per-page" class="bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option></select>';
    $tableFooterNav = '<button type="button" id="erp-exits-prev" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Anterior</button><span id="erp-exits-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-exits-next" class="erp-grid-page-btn bg-neutral px-3 h-9 rounded-md border border-secondary/20 label-mono text-[10px] text-primary">Siguiente</button>';
    $tableFooterClass = 'mt-3 erp-exits-footer';
    include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-exits-view');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-erp-exits-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-exits-empty-row="1"]');
    const body = root.querySelector('#erp-exits-body');
    const search = root.querySelector('#erp-exits-search');
    const warehouse = root.querySelector('#erp-exits-filter-warehouse');
    const product = root.querySelector('#erp-exits-filter-product');
    const sort = root.querySelector('#erp-exits-sort');
    const perPage = root.querySelector('#erp-exits-per-page');
    const prev = root.querySelector('#erp-exits-prev');
    const next = root.querySelector('#erp-exits-next');
    const summaryWrap = root.querySelector('.erp-exits-footer .label-mono');
    const pageLabel = root.querySelector('#erp-exits-page-label');
    const reset = root.querySelector('#erp-exits-reset');
    const filtersPanel = root.querySelector('#erp-exits-filters-panel');
    const columnsPanel = root.querySelector('#erp-exits-columns-panel');
    const filterToggle = root.querySelector('#erp-exits-filter-toggle');
    const columnsToggle = root.querySelector('#erp-exits-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-exits-col-toggle]'));
    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-exits-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-exits-col="' + key + '"]').forEach((cell) => {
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
        const mode = sort?.value || 'date_desc';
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
        if (summaryWrap) summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' salidas';
        if (pageLabel) pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (warehouse) warehouse.value = '';
        if (product) product.value = '';
        if (sort) sort.value = 'date_desc';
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
