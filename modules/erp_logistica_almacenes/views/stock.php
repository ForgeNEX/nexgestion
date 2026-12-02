<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../../erp_logistica_catalogo/lib.php';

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
$corePermissionsAvailable = class_exists('\\App\\Modulos\\GestorModulos') && function_exists('auth_get_current_user');
$permissionManager = $gestor_modulos ?? null;
$canManageStock = !$corePermissionsAvailable;
if ($corePermissionsAvailable) {
    $canManageStock = is_object($permissionManager)
        && method_exists($permissionManager, 'tienePermiso')
        && $permissionManager->tienePermiso(
            'erp_logistica_almacenes',
            'erp_log_alm_stock.gestionar',
            $current_group_id ?? null
        );
}
$openCreateMode = $canManageStock && in_array($openCreateRaw, ['warehouse', 'adjustment'], true)
    ? $openCreateRaw
    : '';

$warehouses = [];
$products = [];
$stockRows = [];

try {
    $warehouses = erp_warehouse_fetch_options($pdo);
    $products = erp_catalog_fetch_product_options($pdo, true);
    $stockRows = erp_warehouse_fetch_stock($pdo);
} catch (Throwable $e) {
    $actionError = 'Error al cargar stock y almacenes.';
}

$heroStyle = "background:linear-gradient(135deg, rgba(36,56,23,.96), rgba(85,157,89,.88)), radial-gradient(circle at top right, rgba(255,255,255,.16), transparent 34%);";
$baseAdminUrl = 'admin.php?view=erp_log_alm_stock';
$baseRouteUrl = 'router.php?view=erp_log_alm_stock';
$positiveBalances = 0;
foreach ($stockRows as $row) {
    if ((float) ($row['quantity'] ?? 0) > 0) {
        $positiveBalances++;
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Stock';
    $moduleHeroDescription = 'Gestión operativa de Stock.';
    ob_start();
?>
<?php if ($canManageStock): ?>
<button type="button"
                            hx-get="<?php echo s($baseRouteUrl . '&open_create=warehouse'); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl . '&open_create=warehouse'); ?>"
                            class="<?php echo s(ui_button_classes('primary', 'md')); ?>">
                        Nuevo almacén
                    </button>
<button type="button"
                            hx-get="<?php echo s($baseRouteUrl . '&open_create=adjustment'); ?>"
                            hx-target="#main-content"
                            hx-swap="innerHTML"
                            hx-push-url="<?php echo s($baseAdminUrl . '&open_create=adjustment'); ?>"
                            class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">
                        Ajuste stock
                    </button>
<?php endif; ?>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<style>
    .erp-grid-card { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148, 163, 184, .10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148, 163, 184, .12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148, 163, 184, .05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-panel { background: #fff; border: 1px solid rgba(148, 163, 184, .12); border-radius: 20px; }
    .erp-grid-panel[hidden] { display: none !important; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-stock-view">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?>" class="<?php echo s(ui_badge_skin_classes('success', 'soft')); ?> rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px]"><?php echo s((string) ($actionMessage ?: 'Operación ejecutada correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="<?php echo s(ui_badge_skin_classes('danger', 'soft')); ?> rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px]"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <section class="rounded-[1.5rem] border border-secondary/10 p-6 md:p-7 text-white overflow-hidden" style="<?php echo s($heroStyle); ?>">
        <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-5">
            <div>
                <p class="label-mono text-white/70 mb-2">ERP Logística</p>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Vista operativa de saldos y almacenes, con formularios de estructura y ajuste bajo demanda.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <div class="flex gap-2">
                    
                    
                </div>
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Almacenes</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($warehouses); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Saldos +</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $positiveBalances; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreateMode !== ''): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1"><?php echo $openCreateMode === 'warehouse' ? 'Estructura' : 'Movimiento'; ?></p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase"><?php echo $openCreateMode === 'warehouse' ? 'Nuevo almacén' : 'Ajuste de stock'; ?></h3>
                    <p class="text-sm text-secondary mt-2"><?php echo $openCreateMode === 'warehouse' ? 'Alta de centros logísticos sin invadir la vista de saldos.' : 'Correcciones y entradas/salidas puntuales solo cuando se necesitan.'; ?></p>
                </div>
                <button type="button"
                        hx-get="<?php echo s($baseRouteUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl); ?>"
                        class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">
                    Cerrar panel
                </button>
            </div>

            <?php if ($openCreateMode === 'warehouse'): ?>
                <form method="post"
                      action="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_stock'); ?>"
                      hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_stock'); ?>"
                      hx-target="#main-content"
                      hx-swap="innerHTML"
                      hx-push-url="<?php echo s($baseAdminUrl); ?>"
                      hx-sync="#main-content:replace"
                      class="erp-inline-form-shell space-y-4">
                    <input type="hidden" name="mode" value="warehouse">
                    <div class="erp-inline-form-grid">
                        <div class="ui-field-block">
                            <label for="erp-stock-warehouse-code" class="<?php echo s(ui_field_label_classes()); ?>">Código *</label>
                            <input id="erp-stock-warehouse-code" type="text" name="code" required class="<?php echo s(ui_field_classes('text')); ?>" placeholder="MAD-01">
                        </div>
                        <div class="ui-field-block">
                            <label for="erp-stock-warehouse-name" class="<?php echo s(ui_field_label_classes()); ?>">Nombre *</label>
                            <input id="erp-stock-warehouse-name" type="text" name="name" required class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Almacén central">
                        </div>
                        <div class="ui-field-block">
                            <label for="erp-stock-warehouse-city" class="<?php echo s(ui_field_label_classes()); ?>">Ciudad</label>
                            <input id="erp-stock-warehouse-city" type="text" name="city" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Sevilla">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <button type="button"
                                hx-get="<?php echo s($baseRouteUrl); ?>"
                                hx-target="#main-content"
                                hx-swap="innerHTML"
                                hx-push-url="<?php echo s($baseAdminUrl); ?>"
                                class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">
                            Cancelar
                        </button>
                        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">
                            Guardar almacén
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <form method="post"
                      action="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_stock'); ?>"
                      hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_almacenes_save_stock'); ?>"
                      hx-target="#main-content"
                      hx-swap="innerHTML"
                      hx-push-url="<?php echo s($baseAdminUrl); ?>"
                      hx-sync="#main-content:replace"
                      class="erp-inline-form-shell space-y-4">
                    <input type="hidden" name="mode" value="adjustment">
                    <div class="erp-inline-form-grid">
                        <div class="ui-field-block">
                            <label for="erp-stock-adjustment-warehouse" class="<?php echo s(ui_field_label_classes()); ?>">Almacén *</label>
                            <select id="erp-stock-adjustment-warehouse" name="warehouse_id" required data-core-select data-core-select-search="false" data-core-select-engine="native" data-core-select-placeholder="Selecciona almacén" class="<?php echo s(ui_field_classes('select')); ?>">
                                <option value="">Selecciona almacén</option>
                                <?php foreach ($warehouses as $warehouse): ?>
                                    <option value="<?php echo (int) $warehouse['id']; ?>"><?php echo s((string) $warehouse['name'] . ' · ' . $warehouse['code']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ui-field-block erp-inline-form-span-2">
                            <label for="erp-stock-adjustment-product" class="<?php echo s(ui_field_label_classes()); ?>">Producto *</label>
                            <select id="erp-stock-adjustment-product" name="product_id" required data-core-select data-core-select-search="false" data-core-select-engine="native" data-core-select-placeholder="Selecciona producto" class="<?php echo s(ui_field_classes('select')); ?>">
                                <option value="">Selecciona producto</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?php echo (int) $product['id']; ?>"><?php echo s((string) $product['name'] . ' · ' . $product['sku']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ui-field-block">
                            <label for="erp-stock-adjustment-quantity" class="<?php echo s(ui_field_label_classes()); ?>">Cantidad (+/-) *</label>
                            <input id="erp-stock-adjustment-quantity" type="number" step="any" name="quantity_delta" required class="<?php echo s(ui_field_classes('text')); ?>" placeholder="-3 o 15">
                        </div>
                        <div class="ui-field-block erp-inline-form-full">
                            <label for="erp-stock-adjustment-notes" class="<?php echo s(ui_field_label_classes()); ?>">Notas</label>
                            <textarea id="erp-stock-adjustment-notes" name="notes" rows="3" class="<?php echo s(ui_field_classes('textarea')); ?>" placeholder="Inventario inicial, corrección o incidencia"></textarea>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <button type="button"
                                hx-get="<?php echo s($baseRouteUrl); ?>"
                                hx-target="#main-content"
                                hx-swap="innerHTML"
                                hx-push-url="<?php echo s($baseAdminUrl); ?>"
                                class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">
                            Cancelar
                        </button>
                        <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">
                            Aplicar ajuste
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-stock-filter-toggle" aria-controls="erp-stock-filters-panel" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Filtros</button>
        <select id="erp-stock-sort" aria-label="Ordenar stock" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>">
            <option value="updated_desc">Orden: recientes</option>
            <option value="quantity_desc">Orden: cantidad alta-baja</option>
            <option value="quantity_asc">Orden: cantidad baja-alta</option>
            <option value="warehouse_asc">Orden: almacén A-Z</option>
            <option value="product_asc">Orden: producto A-Z</option>
        </select>
        <button type="button" id="erp-stock-columns-toggle" aria-controls="erp-stock-columns-panel" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Columnas</button>
        <button type="button" id="erp-stock-reset" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-stock-search" type="text" aria-label="Buscar stock" placeholder="Buscar por almacén, producto o SKU..." class="<?php echo s(ui_field_classes('text', 'sm')); ?>">
            <select id="erp-stock-filter-warehouse" aria-label="Filtrar por almacén" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Almacén: todos</option>
                <?php foreach ($warehouses as $warehouse): ?>
                    <option value="<?php echo s(mb_strtolower((string) $warehouse['name'], 'UTF-8')); ?>"><?php echo s((string) $warehouse['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-stock-filter-sign" aria-label="Filtrar por saldo" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Saldo: todos</option>
                <option value="positive">Positivo</option>
                <option value="zero">Cero</option>
                <option value="negative">Negativo</option>
            </select>
            <select id="erp-stock-filter-product" aria-label="Filtrar por producto" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Producto: todos</option>
                <?php foreach ($products as $product): ?>
                    <option value="<?php echo s(mb_strtolower((string) $product['name'], 'UTF-8')); ?>"><?php echo s((string) $product['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-stock-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <?php foreach (['warehouse' => 'Almacén', 'product' => 'Producto', 'sku' => 'SKU', 'quantity' => 'Cantidad', 'updated' => 'Actualizado'] as $columnKey => $columnLabel): ?>
                <?php
                $coreFormChoice = [
                    'type' => 'checkbox',
                    'value' => '1',
                    'label' => $columnLabel,
                    'checked' => true,
                    'attributes' => ['data-erp-stock-col-toggle' => $columnKey],
                ];
                include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                unset($coreFormChoice);
                ?>
            <?php endforeach; ?>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'erp-stock-columns-panel';
        $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
        include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[980px]">
                <thead>
                    <tr>
                        <th data-erp-stock-col="warehouse">Almacén</th>
                        <th data-erp-stock-col="product">Producto</th>
                        <th data-erp-stock-col="sku">SKU</th>
                        <th data-erp-stock-col="quantity" class="text-right">Cantidad</th>
                        <th data-erp-stock-col="updated">Actualizado</th>
                    </tr>
                </thead>
                <tbody id="erp-stock-body">
                    <?php if ($stockRows === []): ?>
                        <tr data-erp-stock-empty-row="1">
                            <td colspan="5" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Aún no hay saldos registrados. Crea un almacén y aplica el primer ajuste.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($stockRows as $row): ?>
                            <?php
                            $quantity = (float) ($row['quantity'] ?? 0);
                            $sign = $quantity > 0 ? 'positive' : ($quantity < 0 ? 'negative' : 'zero');
                            $warehouseName = (string) ($row['warehouse_name'] ?? '');
                            $productName = (string) ($row['product_name'] ?? '');
                            $sku = (string) ($row['product_sku'] ?? '');
                            $searchIndex = mb_strtolower(trim($warehouseName . ' ' . $productName . ' ' . $sku . ' ' . (string) ($row['warehouse_code'] ?? '')), 'UTF-8');
                            $updatedAt = (string) ($row['updated_at'] ?? '');
                            $updatedSort = strtotime($updatedAt) ?: 0;
                            ?>
                            <tr class="erp-grid-row"
                                data-erp-stock-row="1"
                                data-search="<?php echo s($searchIndex); ?>"
                                data-warehouse="<?php echo s(mb_strtolower($warehouseName, 'UTF-8')); ?>"
                                data-product="<?php echo s(mb_strtolower($productName, 'UTF-8')); ?>"
                                data-sign="<?php echo s($sign); ?>"
                                data-quantity="<?php echo s((string) $quantity); ?>"
                                data-updated="<?php echo s((string) $updatedSort); ?>">
                                <td data-erp-stock-col="warehouse">
                                    <p class="font-bold text-primary"><?php echo s($warehouseName); ?></p>
                                    <p class="label-mono text-[10px] text-secondary mt-1"><?php echo s((string) ($row['warehouse_code'] ?? '')); ?></p>
                                </td>
                                <td data-erp-stock-col="product" class="text-sm text-secondary"><?php echo s($productName); ?></td>
                                <td data-erp-stock-col="sku">
                                    <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?>"><?php echo s($sku); ?></span>
                                </td>
                                <td data-erp-stock-col="quantity" class="text-right font-bold <?php echo $quantity < 0 ? 'text-[var(--ds-semantic-status-danger,#B42318)]' : 'text-primary'; ?>"><?php echo s(erp_catalog_format_quantity($quantity, (int) ($row['quantity_precision'] ?? 2), (string) ($row['unit_symbol'] ?? ''))); ?></td>
                                <td data-erp-stock-col="updated" class="text-sm text-secondary"><?php echo s($updatedAt); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
        $tableFooterSummary = 'Mostrando 0 de ' . count($stockRows) . ' saldos';
        $tableFooterPerPageControl = '<select id="erp-stock-per-page" aria-label="Saldos por página" data-core-select data-core-select-search="false" data-core-select-engine="native" class="' . s(ui_field_classes('select', 'sm', 'auto')) . '"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select>';
        $pageButtonClass = s(ui_button_classes('secondary', 'sm'));
        $tableFooterNav = '<button type="button" id="erp-stock-prev" class="erp-grid-page-btn ' . $pageButtonClass . '">Anterior</button><span id="erp-stock-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-stock-next" class="erp-grid-page-btn ' . $pageButtonClass . '">Siguiente</button>';
        $tableFooterClass = 'mt-3 erp-stock-footer';
        include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-stock-view');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-erp-stock-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-stock-empty-row="1"]');
    const body = root.querySelector('#erp-stock-body');
    const search = root.querySelector('#erp-stock-search');
    const warehouse = root.querySelector('#erp-stock-filter-warehouse');
    const sign = root.querySelector('#erp-stock-filter-sign');
    const product = root.querySelector('#erp-stock-filter-product');
    const sort = root.querySelector('#erp-stock-sort');
    const perPage = root.querySelector('#erp-stock-per-page');
    const prev = root.querySelector('#erp-stock-prev');
    const next = root.querySelector('#erp-stock-next');
    const summaryWrap = root.querySelector('.erp-stock-footer .label-mono');
    const pageLabel = root.querySelector('#erp-stock-page-label');
    const reset = root.querySelector('#erp-stock-reset');
    const filtersPanel = root.querySelector('#erp-stock-filters-panel');
    const columnsPanel = root.querySelector('#erp-stock-columns-panel');
    const filterToggle = root.querySelector('#erp-stock-filter-toggle');
    const columnsToggle = root.querySelector('#erp-stock-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-stock-col-toggle]'));

    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-stock-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-stock-col="' + key + '"]').forEach((cell) => {
                cell.classList.toggle('erp-grid-hidden-col', hidden);
            });
        });
    }

    function filteredRows() {
        const searchValue = (search?.value || '').trim().toLowerCase();
        const warehouseValue = (warehouse?.value || '').trim().toLowerCase();
        const signValue = (sign?.value || '').trim();
        const productValue = (product?.value || '').trim().toLowerCase();

        return rows.filter((row) => {
            if (searchValue && !String(row.dataset.search || '').includes(searchValue)) return false;
            if (warehouseValue && String(row.dataset.warehouse || '') !== warehouseValue) return false;
            if (signValue && String(row.dataset.sign || '') !== signValue) return false;
            if (productValue && String(row.dataset.product || '') !== productValue) return false;
            return true;
        });
    }

    function sortRows(items) {
        const mode = sort?.value || 'updated_desc';
        items.sort((a, b) => {
            if (mode === 'quantity_desc') return parseFloat(b.dataset.quantity || '0') - parseFloat(a.dataset.quantity || '0');
            if (mode === 'quantity_asc') return parseFloat(a.dataset.quantity || '0') - parseFloat(b.dataset.quantity || '0');
            if (mode === 'warehouse_asc') return String(a.dataset.warehouse || '').localeCompare(String(b.dataset.warehouse || ''), 'es');
            if (mode === 'product_asc') return String(a.dataset.product || '').localeCompare(String(b.dataset.product || ''), 'es');
            return parseInt(b.dataset.updated || '0', 10) - parseInt(a.dataset.updated || '0', 10);
        });
        return items;
    }

    function render() {
        if (!body) return;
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
        if (summaryWrap) summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' saldos';
        if (pageLabel) pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (warehouse) warehouse.value = '';
        if (sign) sign.value = '';
        if (product) product.value = '';
        if (sort) sort.value = 'updated_desc';
        if (perPage) perPage.value = '25';
        colToggles.forEach((toggle) => { toggle.checked = true; });
        currentPage = 1;
        updateColumns();
        render();
    }

    [search, warehouse, sign, product, sort, perPage].forEach((node) => {
        if (!node) return;
        node.addEventListener('input', () => { currentPage = 1; render(); });
        node.addEventListener('change', () => { currentPage = 1; render(); });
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
