<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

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
$openCreate = in_array($openCreateRaw, ['1', 'true', 'product'], true);
$corePermissionsAvailable = class_exists('\\App\\Modulos\\GestorModulos') && function_exists('auth_get_current_user');
$permissionManager = $gestor_modulos ?? null;
$canManageProducts = !$corePermissionsAvailable;
if ($corePermissionsAvailable) {
    $canManageProducts = is_object($permissionManager)
        && method_exists($permissionManager, 'tienePermiso')
        && $permissionManager->tienePermiso(
            'erp_logistica_catalogo',
            'erp_log_cat_productos.gestionar',
            $current_group_id ?? null
        );
}
$openCreate = $canManageProducts && $openCreate;

$products = [];
$categories = [];
$brands = [];
$types = [];
$units = [];
$typeLabels = [];

try {
    $products = erp_catalog_fetch_products($pdo);
    $categories = erp_catalog_fetch_categories($pdo);
    $brands = erp_catalog_fetch_brands($pdo);
    $types = erp_catalog_fetch_types($pdo);
    $units = erp_catalog_fetch_units($pdo, true);
    $typeLabels = erp_catalog_type_labels($pdo);
} catch (Throwable $e) {
    $actionError = 'Error al cargar el catálogo.';
}

$heroStyle = "background:linear-gradient(135deg, rgba(12,27,51,.96), rgba(29,118,168,.88)), radial-gradient(circle at top right, rgba(255,255,255,.18), transparent 36%);";
$activeProducts = erp_catalog_count_active_products($pdo);
$baseAdminUrl = 'admin.php?view=erp_log_cat_productos';
$baseRouteUrl = 'router.php?view=erp_log_cat_productos';
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Catálogo maestro';
    $moduleHeroDescription = 'Gestión operativa de Productos.';
    ob_start();
?>
<?php if ($canManageProducts): ?>
<button type="button"
                        hx-get="<?php echo s($baseRouteUrl . '&open_create=product'); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl . '&open_create=product'); ?>"
                        class="<?php echo s(ui_button_classes('primary', 'md')); ?>">
                    Nuevo producto
                </button>
<?php endif; ?>
<?php
    $moduleHeroActionsHtml = (string) ob_get_clean();
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>

<?php require __DIR__ . '/../../../views/partials/erp_operation_form_styles.php'; ?>
<style>
    .erp-grid-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .erp-grid-table th { padding: 14px 18px; text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .08em; color: #64748b; background: rgba(148, 163, 184, .10); }
    .erp-grid-table td { padding: 16px 18px; border-top: 1px solid rgba(148, 163, 184, .12); vertical-align: middle; }
    .erp-grid-row:hover { background: rgba(148, 163, 184, .05); }
    .erp-grid-empty { padding: 48px 24px; text-align: center; color: #64748b; }
    .erp-grid-panel[hidden] { display: none !important; }
    .erp-grid-page-btn[disabled] { opacity: .45; pointer-events: none; }
    .erp-grid-hidden-col { display: none; }
</style>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" id="erp-products-view">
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
                <p class="label-mono text-white/70 mb-2">ERP Logística</p>
                <h2 class="text-3xl font-display font-bold uppercase tracking-tight">Productos</h2>
                <p class="text-sm text-white/80 mt-3 max-w-3xl">Base de producto compartida para ventas, almacenes, TPV y envíos.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                
                <div class="grid grid-cols-2 gap-3 min-w-[280px]">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Productos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo count($products); ?></p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3">
                        <p class="label-mono text-white/60">Activos</p>
                        <p class="mt-2 text-3xl font-display font-bold"><?php echo $activeProducts; ?></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <?php if ($openCreate): ?>
        <section class="erp-grid-panel p-5 md:p-6">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 mb-5">
                <div>
                    <p class="label-mono text-secondary mb-1">Alta guiada</p>
                    <h3 class="text-xl font-display font-bold text-primary uppercase">Nuevo producto</h3>
                    <p class="text-sm text-secondary mt-2">El alta vive bajo demanda para no ensuciar la vista de cartera, pero ahora queda ordenada por decisiones operativas claras.</p>
                </div>
                <button type="button"
                        hx-get="<?php echo s($baseRouteUrl); ?>"
                        hx-target="#main-content"
                        hx-swap="innerHTML"
                        hx-push-url="<?php echo s($baseAdminUrl); ?>"
                        class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">
                    Cerrar alta
                </button>
            </div>

            <form method="post"
                  action="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_product'); ?>"
                  hx-post="<?php echo s($baseRouteUrl . '&action=erp_logistica_catalogo_save_product'); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($baseAdminUrl); ?>"
                  hx-sync="#main-content:replace"
                  class="space-y-4">
                <div class="erp-operation-composer">
                    <div class="erp-operation-main">
                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">1</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Identidad maestra</h4>
                                    <p class="erp-operation-block__copy">Define cómo se reconocerá el producto en todo el ERP: catálogo, ventas, almacén, TPV y envíos.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-4">
                                    <span class="label-mono text-[10px] text-secondary">SKU *</span>
                                    <input type="text" name="sku" required class="<?php echo s(ui_field_classes('text')); ?>" placeholder="SKU-0001">
                                </label>
                                <label class="space-y-1 erp-operation-field-span-8">
                                    <span class="label-mono text-[10px] text-secondary">Nombre *</span>
                                    <input type="text" name="name" required class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Nombre comercial">
                                </label>
                                <label class="space-y-1 erp-operation-field-span-4">
                                    <span class="label-mono text-[10px] text-secondary">Tipo</span>
                                    <select name="product_type" data-core-select data-core-select-search="false" data-core-select-engine="native" data-core-select-placeholder="Tipo de producto" class="<?php echo s(ui_field_classes('select')); ?>">
                                        <?php foreach ($types as $type): ?>
                                            <option value="<?php echo s((string) $type['slug']); ?>"><?php echo s((string) $type['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-4">
                                    <span class="label-mono text-[10px] text-secondary">Política de inventario *</span>
                                    <select name="is_stock_managed" required data-core-select data-core-select-search="false" data-core-select-engine="native" data-core-select-placeholder="Política de inventario" class="<?php echo s(ui_field_classes('select')); ?>">
                                        <option value="1" selected>Inventariable — gestiona stock y reservas</option>
                                        <option value="0">No inventariable — sin movimientos físicos</option>
                                    </select>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-4">
                                    <span class="label-mono text-[10px] text-secondary">Unidad base *</span>
                                    <select name="base_unit_id" required data-core-select data-core-select-search="false" data-core-select-engine="native" data-core-select-placeholder="Unidad base" class="<?php echo s(ui_field_classes('select')); ?>">
                                        <?php foreach ($units as $unit): ?>
                                            <?php $unitPrecision = (int) ($unit['quantity_precision'] ?? 2); ?>
                                            <option value="<?php echo (int) ($unit['id'] ?? 0); ?>" data-quantity-precision="<?php echo $unitPrecision; ?>" <?php echo (int) ($unit['id'] ?? 0) === 1 ? 'selected' : ''; ?>><?php echo s((string) ($unit['name'] ?? '') . ' · ' . (string) ($unit['symbol'] ?? '') . ' · ' . $unitPrecision . ' decimales'); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="text-[11px] text-secondary">La precisión se aplica a las cantidades del producto y queda fijada en sus documentos.</span>
                                </label>
                                <label class="space-y-1 erp-operation-field-span-4">
                                    <span class="label-mono text-[10px] text-secondary">Categoría</span>
                                    <input type="text" name="category_name" list="erp-catalog-categories" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Electrónica, Recambios...">
                                </label>
                                <label class="space-y-1 erp-operation-field-span-4">
                                    <span class="label-mono text-[10px] text-secondary">Marca</span>
                                    <input type="text" name="brand_name" list="erp-catalog-brands" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="Marca o proveedor">
                                </label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">2</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Lectura económica</h4>
                                    <p class="erp-operation-block__copy">Carga solo lo necesario para que el producto nazca utilizable en ventas y revisión comercial.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">Coste</span>
                                    <input type="number" step="0.01" min="0" name="price_cost" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="0.00">
                                </label>
                                <label class="space-y-1 erp-operation-field-span-6">
                                    <span class="label-mono text-[10px] text-secondary">PVP</span>
                                    <input type="number" step="0.01" min="0" name="price_sale" class="<?php echo s(ui_field_classes('text')); ?>" placeholder="0.00">
                                </label>
                            </div>
                        </section>

                        <section class="erp-operation-block">
                            <div class="erp-operation-block__header">
                                <span class="erp-operation-step">3</span>
                                <div>
                                    <h4 class="erp-operation-block__title">Contexto operativo</h4>
                                    <p class="erp-operation-block__copy">Añade solo el texto que ayude a entender el uso, composición o advertencias del producto.</p>
                                </div>
                            </div>
                            <div class="erp-operation-fields">
                                <label class="space-y-1 erp-operation-field-span-12">
                                    <span class="label-mono text-[10px] text-secondary">Descripción</span>
                                    <textarea name="description" rows="4" class="<?php echo s(ui_field_classes('textarea')); ?>" placeholder="Contexto operativo, composición o uso comercial"></textarea>
                                </label>
                            </div>
                        </section>
                    </div>

                    <aside class="erp-operation-sidebar">
                        <section class="erp-operation-sidebar-card">
                            <p class="label-mono text-white/65 mb-2">Resumen operativo</p>
                            <h4 class="text-xl font-display font-bold uppercase tracking-tight">Producto maestro</h4>
                            <p class="text-sm text-white/72 mt-2">Esta alta define la ficha madre del ERP. Si nace mal aquí, arrastra errores al resto de módulos.</p>
                            <div class="erp-operation-summary-grid mt-4">
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Productos</p><p class="kpi-value"><?php echo count($products); ?></p></div>
                                <div class="erp-operation-summary-kpi"><p class="kpi-label">Activos</p><p class="kpi-value"><?php echo $activeProducts; ?></p></div>
                            </div>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Checklist</p>
                            <ul class="erp-operation-checklist">
                                <li><span class="erp-operation-check">1</span><span>SKU único y nombre entendible para negocio.</span></li>
                                <li><span class="erp-operation-check">2</span><span>Tipo correcto para no mezclar producto, pack o servicio.</span></li>
                                <li><span class="erp-operation-check">3</span><span>Coste/PVP solo si ya están validados.</span></li>
                            </ul>
                        </section>
                        <section class="erp-operation-sidebar-card erp-operation-sidebar-card--soft">
                            <p class="label-mono text-secondary mb-2">Ayuda visual</p>
                            <div class="erp-operation-help text-sm text-secondary">Si la información económica o comercial aún no es firme, es mejor crear la ficha correcta y completar precios después que inventar datos para salir del paso.</div>
                            <div class="erp-operation-actions mt-4">
                                <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">
                                    Guardar producto
                                </button>
                                <button type="button"
                                        hx-get="<?php echo s($baseRouteUrl); ?>"
                                        hx-target="#main-content"
                                        hx-swap="innerHTML"
                                        hx-push-url="<?php echo s($baseAdminUrl); ?>"
                                        class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">
                                    Cancelar
                                </button>
                            </div>
                        </section>
                    </aside>
                </div>
            </form>

            <datalist id="erp-catalog-categories">
                <?php foreach ($categories as $category): ?>
                    <option value="<?php echo s((string) $category['name']); ?>"></option>
                <?php endforeach; ?>
            </datalist>
            <datalist id="erp-catalog-brands">
                <?php foreach ($brands as $brand): ?>
                    <option value="<?php echo s((string) $brand['name']); ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </section>
    <?php endif; ?>

    <?php ob_start(); ?>
        <button type="button" id="erp-products-filter-toggle" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Filtros</button>
        <select id="erp-products-sort" aria-label="Ordenar productos" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md', 'auto')); ?>">
            <option value="name_asc">Orden: nombre A-Z</option>
            <option value="name_desc">Orden: nombre Z-A</option>
            <option value="sku_asc">Orden: SKU A-Z</option>
            <option value="pvp_desc">Orden: PVP alto-bajo</option>
            <option value="pvp_asc">Orden: PVP bajo-alto</option>
        </select>
        <button type="button" id="erp-products-columns-toggle" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Columnas</button>
        <button type="button" id="erp-products-reset" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Restablecer vista</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarClass = 'mb-3'; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input id="erp-products-search" type="text" aria-label="Buscar productos" placeholder="Buscar por SKU, nombre, categoría..." class="<?php echo s(ui_field_classes('text')); ?>">
            <select id="erp-products-filter-type" aria-label="Filtrar por tipo" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Tipo: todos</option>
                <?php foreach ($types as $type): ?>
                    <option value="<?php echo s((string) $type['slug']); ?>"><?php echo s((string) $type['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-products-filter-category" aria-label="Filtrar por categoría" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Categoría: todas</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?php echo s(mb_strtolower((string) $category['name'], 'UTF-8')); ?>"><?php echo s((string) $category['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="erp-products-filter-brand" aria-label="Filtrar por marca" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Marca: todas</option>
                <?php foreach ($brands as $brand): ?>
                    <option value="<?php echo s(mb_strtolower((string) $brand['name'], 'UTF-8')); ?>"><?php echo s((string) $brand['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableFiltersId = 'erp-products-filters-panel';
        $tableFiltersClass = 'hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
        include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
    ?>

    <?php ob_start(); ?>
        <div class="flex flex-wrap items-center gap-3">
            <?php foreach ([
                'sku' => 'SKU',
                'product' => 'Producto',
                'type' => 'Tipo',
                'inventory' => 'Inventario',
                'unit' => 'Unidad',
                'category' => 'Categoría',
                'brand' => 'Marca',
                'pvp' => 'PVP',
            ] as $columnKey => $columnLabel): ?>
                <?php
                $coreFormChoice = [
                    'type' => 'checkbox',
                    'value' => '1',
                    'label' => $columnLabel,
                    'checked' => true,
                    'attributes' => ['data-erp-products-col-toggle' => $columnKey],
                ];
                include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                unset($coreFormChoice);
                ?>
            <?php endforeach; ?>
        </div>
    <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
    <?php
        $tableColumnsId = 'erp-products-columns-panel';
        $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-md p-3';
        include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
    ?>

    <section class="erp-grid-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="erp-grid-table min-w-[980px]">
                <thead>
                    <tr>
                        <th data-erp-products-col="sku">SKU</th>
                        <th data-erp-products-col="product">Producto</th>
                        <th data-erp-products-col="type">Tipo</th>
                        <th data-erp-products-col="inventory">Inventario</th>
                        <th data-erp-products-col="unit">Unidad</th>
                        <th data-erp-products-col="category">Categoría</th>
                        <th data-erp-products-col="brand">Marca</th>
                        <th data-erp-products-col="pvp" class="text-right">PVP</th>
                    </tr>
                </thead>
                <tbody id="erp-products-body">
                    <?php if ($products === []): ?>
                        <tr data-erp-products-empty-row="1">
                            <td colspan="8" class="erp-grid-empty">
                                <p class="label-mono text-[10px] text-secondary">Todavía no hay productos creados.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($products as $product): ?>
                            <?php
                            $searchIndex = mb_strtolower(trim(
                                (string) ($product['sku'] ?? '') . ' ' .
                                (string) ($product['name'] ?? '') . ' ' .
                                (string) ($product['description'] ?? '') . ' ' .
                                (string) ($product['category_name'] ?? '') . ' ' .
                                (string) ($product['brand_name'] ?? '') . ' ' .
                                (string) ($product['unit_code'] ?? '') . ' ' .
                                (string) ($product['unit_name'] ?? '')
                            ), 'UTF-8');
                            $typeKey = mb_strtolower((string) ($product['product_type'] ?? ''), 'UTF-8');
                            $categoryKey = mb_strtolower((string) ($product['category_name'] ?? ''), 'UTF-8');
                            $brandKey = mb_strtolower((string) ($product['brand_name'] ?? ''), 'UTF-8');
                            $priceSale = (float) ($product['price_sale'] ?? 0);
                            ?>
                            <tr class="erp-grid-row"
                                data-erp-products-row="1"
                                data-search="<?php echo s($searchIndex); ?>"
                                data-type="<?php echo s($typeKey); ?>"
                                data-category="<?php echo s($categoryKey); ?>"
                                data-brand="<?php echo s($brandKey); ?>"
                                data-name="<?php echo s(mb_strtolower((string) ($product['name'] ?? ''), 'UTF-8')); ?>"
                                data-sku="<?php echo s(mb_strtolower((string) ($product['sku'] ?? ''), 'UTF-8')); ?>"
                                data-pvp="<?php echo s((string) $priceSale); ?>">
                                <td data-erp-products-col="sku">
                                    <span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'sm')); ?> label-mono"><?php echo s((string) $product['sku']); ?></span>
                                </td>
                                <td data-erp-products-col="product">
                                    <p class="font-bold text-primary"><?php echo s((string) $product['name']); ?></p>
                                    <?php if (!empty($product['description'])): ?>
                                        <p class="text-sm text-secondary mt-1 line-clamp-2"><?php echo s((string) $product['description']); ?></p>
                                    <?php endif; ?>
                                </td>
                                <td data-erp-products-col="type" class="text-sm text-secondary"><?php echo s((string) ($typeLabels[(string) $product['product_type']] ?? ucfirst((string) $product['product_type']))); ?></td>
                                <td data-erp-products-col="inventory" class="text-sm text-secondary"><?php echo (int) ($product['is_stock_managed'] ?? 1) === 1 ? 'Inventariable' : 'No inventariable'; ?></td>
                                <td data-erp-products-col="unit" class="text-sm text-secondary">
                                    <?php echo s((string) (($product['unit_name'] ?? '') !== '' ? $product['unit_name'] : 'Unidad')); ?>
                                    <span class="block text-[10px] text-secondary"><?php echo s((string) (($product['unit_symbol'] ?? '') !== '' ? $product['unit_symbol'] : 'ud')); ?> · <?php echo (int) ($product['quantity_precision'] ?? 2); ?> decimales</span>
                                </td>
                                <td data-erp-products-col="category" class="text-sm text-secondary"><?php echo s((string) ($product['category_name'] ?? '')); ?></td>
                                <td data-erp-products-col="brand" class="text-sm text-secondary"><?php echo s((string) ($product['brand_name'] ?? '')); ?></td>
                                <td data-erp-products-col="pvp" class="text-right font-bold text-primary"><?php echo number_format($priceSale, 2, ',', '.'); ?> €</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php
        $tableFooterSummary = 'Mostrando 0 de ' . count($products) . ' productos';
        $tableFooterPerPageControl = '<select id="erp-products-per-page" aria-label="Productos por página" data-core-select data-core-select-search="false" data-core-select-engine="native" class="' . s(ui_field_classes('select', 'sm', 'auto')) . '"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select>';
        $pageButtonClass = s(ui_button_classes('secondary', 'sm'));
        $tableFooterNav = '<button type="button" id="erp-products-prev" class="erp-grid-page-btn ' . $pageButtonClass . '">Anterior</button><span id="erp-products-page-label" class="label-mono text-[10px] text-secondary">Página 1/1</span><button type="button" id="erp-products-next" class="erp-grid-page-btn ' . $pageButtonClass . '">Siguiente</button>';
        $tableFooterClass = 'mt-3 erp-products-footer';
        include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
</div>

<script>
(function () {
    const root = document.getElementById('erp-products-view');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-erp-products-row="1"]'));
    const emptyRow = root.querySelector('[data-erp-products-empty-row="1"]');
    const body = root.querySelector('#erp-products-body');
    const search = root.querySelector('#erp-products-search');
    const type = root.querySelector('#erp-products-filter-type');
    const category = root.querySelector('#erp-products-filter-category');
    const brand = root.querySelector('#erp-products-filter-brand');
    const sort = root.querySelector('#erp-products-sort');
    const perPage = root.querySelector('#erp-products-per-page');
    const prev = root.querySelector('#erp-products-prev');
    const next = root.querySelector('#erp-products-next');
    const summaryWrap = root.querySelector('.erp-products-footer .label-mono');
    const pageLabel = root.querySelector('#erp-products-page-label');
    const reset = root.querySelector('#erp-products-reset');
    const filtersPanel = root.querySelector('#erp-products-filters-panel');
    const columnsPanel = root.querySelector('#erp-products-columns-panel');
    const filterToggle = root.querySelector('#erp-products-filter-toggle');
    const columnsToggle = root.querySelector('#erp-products-columns-toggle');
    const colToggles = Array.from(root.querySelectorAll('[data-erp-products-col-toggle]'));

    let currentPage = 1;

    function updateColumns() {
        colToggles.forEach((toggle) => {
            const key = toggle.getAttribute('data-erp-products-col-toggle');
            const hidden = !toggle.checked;
            root.querySelectorAll('[data-erp-products-col="' + key + '"]').forEach((cell) => {
                cell.classList.toggle('erp-grid-hidden-col', hidden);
            });
        });
    }

    function filteredRows() {
        const searchValue = (search?.value || '').trim().toLowerCase();
        const typeValue = (type?.value || '').trim().toLowerCase();
        const categoryValue = (category?.value || '').trim().toLowerCase();
        const brandValue = (brand?.value || '').trim().toLowerCase();

        return rows.filter((row) => {
            if (searchValue && !String(row.dataset.search || '').includes(searchValue)) return false;
            if (typeValue && String(row.dataset.type || '') !== typeValue) return false;
            if (categoryValue && String(row.dataset.category || '') !== categoryValue) return false;
            if (brandValue && String(row.dataset.brand || '') !== brandValue) return false;
            return true;
        });
    }

    function sortRows(items) {
        const mode = sort?.value || 'name_asc';
        items.sort((a, b) => {
            if (mode === 'name_desc') return String(b.dataset.name || '').localeCompare(String(a.dataset.name || ''), 'es');
            if (mode === 'sku_asc') return String(a.dataset.sku || '').localeCompare(String(b.dataset.sku || ''), 'es');
            if (mode === 'pvp_desc') return parseFloat(b.dataset.pvp || '0') - parseFloat(a.dataset.pvp || '0');
            if (mode === 'pvp_asc') return parseFloat(a.dataset.pvp || '0') - parseFloat(b.dataset.pvp || '0');
            return String(a.dataset.name || '').localeCompare(String(b.dataset.name || ''), 'es');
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

        if (emptyRow) {
            emptyRow.style.display = total === 0 ? '' : 'none';
        }
        if (summaryWrap) {
            summaryWrap.textContent = 'Mostrando ' + (total === 0 ? 0 : start + 1) + '-' + Math.min(end, total) + ' de ' + total + ' productos';
        }
        if (pageLabel) {
            pageLabel.textContent = 'Página ' + currentPage + '/' + pages;
        }
        if (prev) prev.disabled = currentPage <= 1;
        if (next) next.disabled = currentPage >= pages;
    }

    function resetView() {
        if (search) search.value = '';
        if (type) type.value = '';
        if (category) category.value = '';
        if (brand) brand.value = '';
        if (sort) sort.value = 'name_asc';
        if (perPage) perPage.value = '25';
        colToggles.forEach((toggle) => { toggle.checked = true; });
        currentPage = 1;
        updateColumns();
        render();
    }

    [search, type, category, brand, sort, perPage].forEach((node) => {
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
