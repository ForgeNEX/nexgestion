<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/tareas.php');
$router = (string) file_get_contents($root . '/router.php');
$service = (string) file_get_contents($root . '/src/Application/Service/TaskService.php');
$action = (string) file_get_contents($root . '/actions/tareas/bulk_update_status.php');
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(str_contains($view, 'data-core-list-bulk-select-all') && str_contains($view, 'data-core-list-bulk-select'), 'Tareas usa los selectores declarativos de selección de CoreList.');
$assert(str_contains($view, 'data-core-list-bulk-bar') && str_contains($view, 'data-core-list-bulk-count'), 'Tareas delega contador y visibilidad de la barra a CoreList.');
$assert(str_contains($view, 'data-core-list-bulk-total') && !str_contains($view, 'data-core-list-bulk-select-filtered'), 'Tareas limita la acción a la página visible con paginación por cursor.');
$assert(str_contains($view, "new ListColumn('seleccion'") && preg_match("/new ListColumn\('seleccion',[\s\S]*?false\)/", $view) === 1, 'La columna de selección es parte declarada y no configurable de CoreList.');
$assert(str_contains($router, "'bulk_update_status' => 'tareas.editar'"), 'El router protege la actualización masiva con tareas.editar.');
$assert(str_contains($action, '->updateStatusBulk('), 'El adaptador HTTP delega la mutación en TaskService.');
$assert(str_contains($service, 'function updateStatusBulk') && str_contains($service, 'tareas_requerir_miembro_operativo'), 'El servicio vuelve a autorizar cada tarea seleccionada.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
