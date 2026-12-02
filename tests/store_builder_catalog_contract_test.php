<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$module = $root . '/modules/store_builder';
$manifest = json_decode((string) file_get_contents($module . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$view = (string) file_get_contents($module . '/views/catalog.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$catalogView = null;
foreach ($manifest['views'] ?? [] as $candidate) {
    if (($candidate['id'] ?? '') === 'store_builder_catalog') {
        $catalogView = $candidate;
        break;
    }
}
$assert(is_array($catalogView), 'Falta la vista store_builder_catalog.');
$assert(in_array('ver', $catalogView['permissions'] ?? [], true), 'El catálogo debe conservar lectura.');
$assert(in_array('gestionar', $catalogView['permissions'] ?? [], true), 'El catálogo debe declarar gestionar.');

$writeActions = ['save_product', 'delete_product', 'save_category', 'delete_category', 'save_settings'];
$readActions = ['list_products', 'list_categories', 'list_settings'];
$actionsById = [];
foreach ($manifest['actions'] ?? [] as $action) {
    $actionsById[(string) ($action['id'] ?? '')] = $action;
}
foreach ($writeActions as $id) {
    $action = $actionsById[$id] ?? null;
    $assert(is_array($action), "Falta la acción {$id} en manifest.json.");
    $assert(($action['permission'] ?? '') === 'store_builder_catalog.gestionar', "{$id} debe requerir gestionar en el manifest.");
    $assert(($action['methods'] ?? []) === ['POST'], "{$id} debe mantener POST.");
    $handler = (string) ($action['file'] ?? '');
    $source = (string) file_get_contents($module . '/actions/' . $handler);
    $assert(str_contains($source, "['store_builder_catalog.gestionar']"), "El guard de {$id} no coincide con el manifest.");
}
foreach ($readActions as $id) {
    $action = $actionsById[$id] ?? null;
    $assert(is_array($action), "Falta la acción de lectura {$id}.");
    $assert(($action['permission'] ?? '') === 'store_builder_catalog.ver', "{$id} debe conservar el permiso ver.");
    $assert(($action['methods'] ?? []) === ['GET'], "{$id} debe mantener GET.");
}

$assert(str_contains($view, "tienePermiso('store_builder', 'store_builder_catalog.gestionar'"), 'La vista debe consultar el permiso real de gestión.');
$assert(substr_count($view, '<?php if ($canManageCatalog): ?>') >= 4, 'Los controles y modales de mutación deben ocultarse en modo ver.');
$assert(str_contains($view, 'ui_field_classes(') && str_contains($view, 'data-core-select'), 'La vista debe consumir CoreForm y CoreSelect.');
$assert(str_contains($view, 'ui_button_classes(') && str_contains($view, 'ui_badge_classes('), 'La vista debe consumir CoreButton y CoreBadge.');
$assert(str_contains($view, 'ui_selectable_classes(') && str_contains($view, 'ui_selected_attribute('), 'Las tabs deben consumir CoreSelectable.');
$assert(str_contains($view, 'data-core-pines-modal-root="1"') && str_contains($view, 'window.CorePines.openModal(dialog)'), 'Los modales deben componerse con CorePines.');

foreach (['list_products', 'list_categories', 'list_settings', ...$writeActions] as $action) {
    $assert(str_contains($view, 'action=' . $action . '&ajax=1'), "Se alteró o falta la ruta AJAX {$action}.");
}

echo "OK store_builder catalog permissions and UIX contract\n";
