<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$module = dirname(__DIR__);

require_once $root . '/helpers.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
if (!function_exists('auth_get_current_user')) {
    function auth_get_current_user(PDO $pdo, bool $allowIncompleteTwofa = false): ?array
    {
        return null;
    }
}
require_once $root . '/src/Modulos/GestorModulos.php';
require_once $module . '/lib.php';
require_once $root . '/db.php';
set_exception_handler(static function (Throwable $exception): void {
    fwrite(STDERR, (string) $exception . PHP_EOL);
    exit(1);
});

erp_catalog_ensure_schema($pdo);
erp_warehouse_ensure_schema($pdo);
$pdo->exec("INSERT OR IGNORE INTO erp_units_of_measure (id, code, name, symbol, quantity_precision) VALUES (1, 'unidad', 'Unidad', 'ud', 0)");
$pdo->exec("INSERT INTO erp_product_categories (id, name, slug) VALUES (1, 'Accesorios', 'accesorios')");
$pdo->exec("INSERT INTO erp_product_brands (id, name, slug) VALUES (1, 'Marca Ejemplo', 'marca-ejemplo')");
$pdo->exec("INSERT INTO erp_products (id, sku, name, slug, description, product_type, is_stock_managed, base_unit_id, category_id, brand_id, price_cost, price_sale)
    VALUES (1, 'SKU-STOCK-001', 'Producto stock prueba', 'producto-stock-prueba', 'Descripción', 'simple', 1, 1, 1, 1, 10, 20)");
$pdo->exec("INSERT INTO erp_warehouses (id, code, name, city) VALUES (1, 'MAD-01', 'Almacén central', 'Madrid')");
$pdo->exec("INSERT INTO erp_stock_balances (warehouse_id, product_id, quantity, updated_at) VALUES (1, 1, 12, '2026-09-25 10:00:00')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$render = static function (bool $canManage, array $query = []) use ($module, $pdo): string {
    $GLOBALS['pdo'] = $pdo;
    $GLOBALS['gestor_modulos'] = new class($canManage) {
        public function __construct(private bool $canManage)
        {
        }

        public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
        {
            return $module === 'erp_logistica_almacenes'
                && $permission === 'erp_log_alm_stock.gestionar'
                && $groupId === 3
                && $this->canManage;
        }
    };
    $gestor_modulos = $GLOBALS['gestor_modulos'];
    $current_group_id = 3;
    $module_action_result = null;
    $_GET = ['view' => 'erp_log_alm_stock'] + $query;

    ob_start();
    try {
        include $module . '/views/stock.php';
        return (string) ob_get_clean();
    } catch (Throwable $exception) {
        ob_end_clean();
        throw $exception;
    }
};

$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn (array $entry): bool => ($entry['id'] ?? '') === 'erp_log_alm_stock'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'gestionar'], 'Stock conserva acceso de lectura y gestión en el manifest.');
$action = array_values(array_filter($manifest['actions'] ?? [], static fn (array $entry): bool => ($entry['id'] ?? '') === 'erp_logistica_almacenes_save_stock'))[0] ?? [];
$assert(($action['view'] ?? '') === 'erp_log_alm_stock'
    && ($action['file'] ?? '') === 'save_stock.php'
    && ($action['permission'] ?? '') === 'erp_log_alm_stock.gestionar'
    && ($action['methods'] ?? []) === ['POST'], 'La acción de stock conserva su ruta, permiso y método.');
$actionSource = (string) file_get_contents($module . '/actions/save_stock.php');
$assert(str_contains($actionSource, "['erp_log_alm_stock.gestionar']")
    && str_contains($actionSource, "['POST']"), 'El guard de servidor de save_stock sigue exigiendo gestionar por POST.');

$readonlyHtml = $render(false, ['open_create' => 'warehouse']);
$readonlyVisibleHtml = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $readonlyHtml) ?? $readonlyHtml;
$assert(str_contains($readonlyHtml, 'Producto stock prueba') && str_contains($readonlyHtml, 'SKU-STOCK-001'), 'El permiso ver mantiene el stock legible.');
$assert(!str_contains($readonlyVisibleHtml, 'Nuevo almacén')
    && !str_contains($readonlyVisibleHtml, 'Ajuste stock')
    && !str_contains($readonlyVisibleHtml, 'name="code"')
    && !str_contains($readonlyVisibleHtml, 'name="quantity_delta"')
    && !str_contains($readonlyVisibleHtml, 'action=erp_logistica_almacenes_save_stock'), 'El permiso ver no expone altas ni ajustes aunque open_create los fuerce.');
$assert(str_contains($readonlyVisibleHtml, 'id="erp-stock-search"'), 'La búsqueda de solo lectura continúa disponible.');

$managerHtml = $render(true, ['open_create' => 'adjustment']);
$managerVisibleHtml = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $managerHtml) ?? $managerHtml;
$assert(str_contains($managerVisibleHtml, 'Nuevo almacén')
    && str_contains($managerVisibleHtml, 'Ajuste stock')
    && str_contains($managerVisibleHtml, 'name="quantity_delta"'), 'El permiso gestionar conserva CTA y formulario de ajuste.');
foreach (['warehouse_id', 'product_id', 'quantity_delta', 'notes'] as $fieldName) {
    $assert(str_contains($managerVisibleHtml, 'name="' . $fieldName . '"'), 'Se conserva el campo POST ' . $fieldName . '.');
}
$assert(str_contains($managerVisibleHtml, 'name="mode" value="adjustment"'), 'Se conserva el modo POST de ajuste.');
$assert(str_contains($managerVisibleHtml, 'action="router.php?view=erp_log_alm_stock&amp;action=erp_logistica_almacenes_save_stock"')
    && str_contains($managerVisibleHtml, 'hx-post="router.php?view=erp_log_alm_stock&amp;action=erp_logistica_almacenes_save_stock"')
    && str_contains($managerVisibleHtml, 'method="post"')
    && str_contains($managerVisibleHtml, 'hx-target="#main-content"')
    && str_contains($managerVisibleHtml, 'hx-swap="innerHTML"')
    && str_contains($managerVisibleHtml, 'hx-push-url="admin.php?view=erp_log_alm_stock"')
    && str_contains($managerVisibleHtml, 'hx-sync="#main-content:replace"'), 'El formulario conserva endpoint, payload method y semántica HTMX.');

foreach ([
    'erp-stock-filter-toggle', 'erp-stock-sort', 'erp-stock-columns-toggle', 'erp-stock-reset',
    'erp-stock-search', 'erp-stock-filter-warehouse', 'erp-stock-filter-sign',
    'erp-stock-filter-product', 'erp-stock-per-page', 'erp-stock-prev', 'erp-stock-next',
] as $controlId) {
    $assert(str_contains($managerVisibleHtml, 'id="' . $controlId . '"'), 'Se conserva el control/listener ' . $controlId . '.');
}
$assert(substr_count($managerVisibleHtml, 'data-core-form-choice="1"') === 5, 'Las cinco elecciones de columnas usan CoreChoice.');
foreach (['warehouse', 'product', 'sku', 'quantity', 'updated'] as $columnKey) {
    $assert(str_contains($managerVisibleHtml, 'data-erp-stock-col-toggle="' . $columnKey . '"'), 'Se conserva el control de columna ' . $columnKey . '.');
}
foreach ([
    'erp-stock-adjustment-warehouse' => 'Almacén *',
    'erp-stock-adjustment-product' => 'Producto *',
    'erp-stock-adjustment-quantity' => 'Cantidad (+/-) *',
    'erp-stock-adjustment-notes' => 'Notas',
] as $fieldId => $label) {
    $assert(str_contains($managerVisibleHtml, 'for="' . $fieldId . '" class="ui-field-label')
        && str_contains($managerVisibleHtml, 'id="' . $fieldId . '"'), 'La etiqueta ' . $label . ' conserva su asociación CoreForm.');
}

preg_match_all('/<(?:input|select|textarea)\b[^>]*>/i', $managerVisibleHtml, $fieldTags);
foreach ($fieldTags[0] as $fieldTag) {
    if (preg_match('/\btype="hidden"/i', $fieldTag) === 1) {
        continue;
    }
    if (preg_match('/\btype="checkbox"/i', $fieldTag) === 1) {
        $assert(str_contains($fieldTag, 'ui-field--choice'), 'Checkbox sin CoreChoice: ' . $fieldTag);
        continue;
    }
    $assert(str_contains($fieldTag, 'ui-field'), 'Campo sin ui_field_classes(): ' . $fieldTag);
}
preg_match_all('/<select\b[^>]*>/i', $managerVisibleHtml, $selectTags);
foreach ($selectTags[0] as $selectTag) {
    $assert(str_contains($selectTag, 'data-core-select')
        && str_contains($selectTag, 'data-core-select-engine="native"'), 'Selector corto sin CoreSelect nativo: ' . $selectTag);
}
preg_match_all('/<button\b[^>]*>/i', $managerVisibleHtml, $buttonTags);
foreach ($buttonTags[0] as $buttonTag) {
    $assert(str_contains($buttonTag, 'ui-btn'), 'Botón renderizado sin ui_button_classes(): ' . $buttonTag);
}
$assert(str_contains($managerVisibleHtml, 'SKU-STOCK-001')
    && str_contains($managerVisibleHtml, ui_badge_classes('neutral', 'soft', 'sm')), 'El SKU usa la primitive de insignia.');
$assert(!str_contains($managerVisibleHtml, 'bg-emerald-500/10')
    && !str_contains($managerVisibleHtml, 'bg-red-500/10')
    && !str_contains($managerVisibleHtml, 'text-red-600'), 'Feedback y saldos no conservan colores directos fuera de tokens.');

$warehouseFormHtml = $render(true, ['open_create' => 'warehouse']);
foreach (['code', 'name', 'city'] as $fieldName) {
    $assert(str_contains($warehouseFormHtml, 'name="' . $fieldName . '"'), 'Se conserva el campo de almacén ' . $fieldName . '.');
}
$assert(str_contains($warehouseFormHtml, 'name="mode" value="warehouse"'), 'Se conserva el modo POST de almacén.');
foreach ([
    'erp-stock-warehouse-code' => 'Código *',
    'erp-stock-warehouse-name' => 'Nombre *',
    'erp-stock-warehouse-city' => 'Ciudad',
] as $fieldId => $label) {
    $assert(str_contains($warehouseFormHtml, 'for="' . $fieldId . '" class="ui-field-label')
        && str_contains($warehouseFormHtml, 'id="' . $fieldId . '"'), 'La etiqueta ' . $label . ' conserva su asociación CoreForm.');
}

echo "OK: Stock conserva permiso, POST, HTMX, filtros, columnas y primitivas UIX.\n";
