<?php
declare(strict_types=1);

$moduleRoot = dirname(__DIR__);
$targets = [
    'activos' => 'activos.php',
    'historial' => 'historial.php',
    'pedidos' => 'pedidos.php',
    'config' => 'config.php',
    'pedido_proveedor' => 'pedido_proveedor.php',
];

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo '[PASS] ' . $message . PHP_EOL;
};

foreach ($targets as $name => $file) {
    $source = file_get_contents($moduleRoot . '/views/' . $file);
    if ($source === false) {
        throw new RuntimeException('No se pudo leer ' . $file . '.');
    }
    $expectedLists = $name === 'pedido_proveedor' ? 2 : 1;
    $assert(substr_count($source, 'new ListDefinition(') === $expectedLists, $name . ' declara sus superficies CoreList esperadas.');
    $assert(substr_count($source, "contractVersion: 'v2'") === $expectedLists, $name . ' usa CoreList v2 en todas sus superficies.');
    $assert(substr_count($source, 'core_list_complete.php') === $expectedLists, $name . ' delega cada tabla en el compositor completo.');
    $assert(substr_count($source, "\$coreListRowsMode = 'columns'") === $expectedLists, $name . ' usa columnas declarativas y no filas manuales.');
    $assert(substr_count($source, 'new ListState(') === $expectedLists, $name . ' declara el estado normalizado de cada lista.');
    $assert(substr_count($source, 'new ListResult(') === $expectedLists, $name . ' entrega resultado autorizado a cada lista.');
    $assert(!str_contains($source, '<table') && !str_contains($source, 'data-core-list-contract="v1"'), $name . ' no conserva armazón ni contrato CoreList v1.');
    $assert(substr_count($source, 'ListSearch::') >= $expectedLists, $name . ' declara estrategia de búsqueda o su excepción.');
    $assert(substr_count($source, 'new ListSort(') + substr_count($source, 'ListSort::disabled(') >= $expectedLists, $name . ' declara orden o su excepción.');
    $assert(substr_count($source, 'ListPagination::paged(') + substr_count($source, 'ListPagination::disabled(') >= $expectedLists, $name . ' declara paginación o su excepción.');
}

$activos = (string) file_get_contents($moduleRoot . '/views/activos.php');
$assert(str_contains($activos, "new ListFilter('status'") && str_contains($activos, "new ListFilter('assigned_user_id'"), 'Activos expone filtros de estado y responsable.');
$assert(str_contains($activos, "new ListAction('edit'") && str_contains($activos, "icon: 'pencil'"), 'Activos ofrece edición con acción CoreList accesible.');

$historial = (string) file_get_contents($moduleRoot . '/views/historial.php');
$assert(str_contains($historial, "ListAction::post('delete'") && str_contains($historial, 'hx-confirm'), 'Historial compone el borrado autorizado con POST y confirmación.');

$pedidos = (string) file_get_contents($moduleRoot . '/views/pedidos.php');
$assert(str_contains($pedidos, 'update_part_supply') && str_contains($pedidos, "new ListAction('edit'"), 'Pedidos conserva el seguimiento de piezas y la edición contextual de la orden.');

$config = (string) file_get_contents($moduleRoot . '/views/config.php');
$assert(str_contains($config, "ListAction::post('toggle'") && str_contains($config, 'data-supplier-edit'), 'Proveedores conserva cambio de estado y edición con acciones CoreList.');

$supplierOrder = (string) file_get_contents($moduleRoot . '/views/pedido_proveedor.php');
$assert(substr_count($supplierOrder, 'new ListFilter(') >= 2, 'Pedido proveedor expone filtros de líneas e historial.');

echo "taller_reparaciones_uix_v2_contract_test: OK\n";
