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

$pdo->exec("INSERT INTO erp_product_categories (id, name, slug) VALUES (1, 'Accesorios', 'accesorios')");
$pdo->exec("INSERT INTO erp_product_brands (id, name, slug) VALUES (1, 'Marca Ejemplo', 'marca-ejemplo')");
$pdo->exec("INSERT INTO erp_products (id, sku, name, slug, description, product_type, is_stock_managed, base_unit_id, category_id, brand_id, price_cost, price_sale)
    VALUES (1, 'SKU-001', 'Producto de prueba', 'producto-de-prueba', 'Descripción de prueba', 'simple', 1, 1, 1, 1, 10, 20)");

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
            return $module === 'erp_logistica_catalogo'
                && $permission === 'erp_log_cat_productos.gestionar'
                && $groupId === 3
                && $this->canManage;
        }
    };
    $gestor_modulos = $GLOBALS['gestor_modulos'];
    $current_group_id = 3;
    $module_action_result = null;
    $_GET = ['view' => 'erp_log_cat_productos'] + $query;

    ob_start();
    try {
        include $module . '/views/productos.php';
        return (string) ob_get_clean();
    } catch (Throwable $exception) {
        ob_end_clean();
        throw $exception;
    }
};

$viewSource = (string) file_get_contents($module . '/views/productos.php');
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = array_values(array_filter($manifest['views'] ?? [], static fn (array $entry): bool => ($entry['id'] ?? '') === 'erp_log_cat_productos'))[0] ?? [];
$assert(($view['permissions'] ?? []) === ['ver', 'gestionar'], 'La vista mantiene lectura y gestión en el manifest.');

$action = array_values(array_filter($manifest['actions'] ?? [], static fn (array $entry): bool => ($entry['id'] ?? '') === 'erp_logistica_catalogo_save_product'))[0] ?? [];
$assert(($action['view'] ?? '') === 'erp_log_cat_productos'
    && ($action['file'] ?? '') === 'save_product.php'
    && ($action['permission'] ?? '') === 'erp_log_cat_productos.gestionar'
    && ($action['methods'] ?? []) === ['POST'], 'La acción de producto conserva su contrato de POST y permiso.');
$actionSource = (string) file_get_contents($module . '/actions/save_product.php');
$assert(str_contains($actionSource, "['erp_log_cat_productos.gestionar']") && str_contains($actionSource, "['POST']"), 'El guard de servidor de save_product sigue exigiendo gestionar.');

$readOnlyHtml = $render(false, ['open_create' => 'product']);
$readOnlyVisibleHtml = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $readOnlyHtml) ?? $readOnlyHtml;
$assert(str_contains($readOnlyHtml, 'Producto de prueba') && str_contains($readOnlyHtml, 'SKU-001'), 'El permiso ver mantiene el catálogo legible.');
$assert(!str_contains($readOnlyVisibleHtml, 'Nuevo producto')
    && !str_contains($readOnlyVisibleHtml, 'name="sku"')
    && !str_contains($readOnlyVisibleHtml, 'action=erp_logistica_catalogo_save_product'), 'El permiso ver no publica alta ni formulario aunque open_create lo solicite.');
$assert(str_contains($readOnlyVisibleHtml, 'id="erp-products-search"'), 'La búsqueda de solo lectura sigue disponible.');

$manageHtml = $render(true, ['open_create' => 'product']);
$manageVisibleHtml = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $manageHtml) ?? $manageHtml;
$assert(str_contains($manageVisibleHtml, '<h2 class="text-3xl font-display font-bold uppercase tracking-tight">Productos</h2>'), 'La cabecera emite el título de producto con marcado íntegro.');
$assert(str_contains($manageVisibleHtml, 'Nuevo producto') && str_contains($manageVisibleHtml, 'name="sku"'), 'El permiso gestionar conserva el acceso al alta.');
$assert(str_contains($manageVisibleHtml, 'Producto de prueba') && str_contains($manageVisibleHtml, 'data-erp-products-col-toggle="sku"'), 'La tabla y el control de visibilidad de columnas se mantienen.');

foreach ([
    'sku', 'name', 'product_type', 'is_stock_managed', 'base_unit_id',
    'category_name', 'brand_name', 'price_cost', 'price_sale', 'description',
] as $fieldName) {
    $assert(str_contains($manageVisibleHtml, 'name="' . $fieldName . '"'), 'Se conserva el campo POST ' . $fieldName . '.');
}
$assert(str_contains($manageVisibleHtml, 'action="router.php?view=erp_log_cat_productos&amp;action=erp_logistica_catalogo_save_product"')
    && str_contains($manageVisibleHtml, 'hx-post="router.php?view=erp_log_cat_productos&amp;action=erp_logistica_catalogo_save_product"')
    && str_contains($manageVisibleHtml, 'method="post"')
    && str_contains($manageVisibleHtml, 'hx-target="#main-content"')
    && str_contains($manageVisibleHtml, 'hx-swap="innerHTML"')
    && str_contains($manageVisibleHtml, 'hx-push-url="admin.php?view=erp_log_cat_productos"')
    && str_contains($manageVisibleHtml, 'hx-sync="#main-content:replace"'), 'El formulario conserva endpoint, destino, swap, URL e id de sincronización HTMX.');
$assert(substr_count($manageVisibleHtml, 'data-core-form-choice="1"') === 8, 'Los ocho toggles de columnas usan CoreChoice.');

preg_match_all('/<(?:input|select|textarea)\b[^>]*>/i', $manageVisibleHtml, $fieldTags);
foreach ($fieldTags[0] as $fieldTag) {
    $assert(str_contains($fieldTag, 'ui-field'), 'Campo renderizado sin ui_field_classes(): ' . $fieldTag);
}
preg_match_all('/<select\b[^>]*>/i', $manageVisibleHtml, $selectTags);
foreach ($selectTags[0] as $selectTag) {
    $assert(str_contains($selectTag, 'data-core-select')
        && str_contains($selectTag, 'data-core-select-engine="native"'), 'Selector sin CoreSelect nativo: ' . $selectTag);
}
preg_match_all('/<button\b[^>]*>/i', $manageVisibleHtml, $buttonTags);
foreach ($buttonTags[0] as $buttonTag) {
    $assert(str_contains($buttonTag, 'ui-btn'), 'Botón renderizado sin ui_button_classes(): ' . $buttonTag);
}
$assert(str_contains($manageVisibleHtml, 'SKU-001')
    && str_contains($manageVisibleHtml, 'bg-[var(--ds-semantic-surface-sunken'), 'El SKU recibe la piel semántica de ui_badge_classes().');
$assert(str_contains($manageVisibleHtml, 'data-core-select-search="false"'), 'Los selects cortos conservan el modo nativo sin búsqueda.');

echo "OK: Productos conserva permisos, contrato HTMX, filtros y primitivas UIX.\n";
