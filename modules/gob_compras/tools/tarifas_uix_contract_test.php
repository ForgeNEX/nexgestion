<?php
declare(strict_types=1);

$root = dirname(__DIR__, 3);
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "tarifas_uix_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$GLOBALS['current_user'] = ['id' => 1, 'group_id' => 7, 'name' => 'Compras UIX'];
$current_group_id = 7;

require_once $root . '/helpers.php';
require_once $root . '/modules/gob_compras/lib.php';
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
});

$schema = (string) file_get_contents($root . '/modules/gob_compras/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}
$pdo->exec("INSERT INTO gob_proveedores (id, nombre) VALUES (1, 'Proveedor UIX')");
$pdo->exec("INSERT INTO gob_materiales (id, codigo, nombre, categoria, unidad) VALUES (1, 'MAT-UIX', 'Material UIX', 'general', 'ud')");
$pdo->exec("INSERT INTO gob_tarifas (id, material_id, proveedor_id, precio, unidad, preferido) VALUES (1, 1, 1, 12.5, 'ud', 1)");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$manifest = json_decode((string) file_get_contents($root . '/modules/gob_compras/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$expectedActions = [
    'gobk_mat_save' => ['gobk_mat_save.php', 'gobk_tarifas.editar'],
    'gobk_tarifa_import' => ['gobk_tarifa_import.php', 'gobk_tarifas.editar'],
    'gobk_tarifa_bulk' => ['gobk_tarifa_bulk.php', 'gobk_tarifas.bulk'],
    'gobk_mat_delete' => ['gobk_mat_delete.php', 'gobk_tarifas.eliminar'],
    'gobk_tarifa_save' => ['gobk_tarifa_save.php', 'gobk_tarifas.editar'],
    'gobk_tarifa_delete' => ['gobk_tarifa_delete.php', 'gobk_tarifas.eliminar'],
    'gobk_tarifa_export' => ['gobk_tarifa_export.php', 'gobk_tarifas.exportar'],
];
foreach ($manifest['actions'] ?? [] as $action) {
    $id = (string) ($action['id'] ?? '');
    if (!isset($expectedActions[$id])) continue;
    [$file, $permission] = $expectedActions[$id];
    $assert(($action['view'] ?? '') === 'gobk_tarifas', "{$id} conserva la vista declarada.");
    $assert(($action['file'] ?? '') === $file, "{$id} conserva su handler.");
    $assert(($action['permission'] ?? '') === $permission, "{$id} conserva su permiso efectivo.");
    $methods = $id === 'gobk_tarifa_export' ? ['GET', 'POST'] : ['POST'];
    $assert(($action['methods'] ?? []) === $methods, "{$id} conserva sus métodos HTTP.");
    $guard = (string) file_get_contents($root . '/modules/gob_compras/actions/' . $file);
    $assert(str_contains($guard, "['{$permission}']"), "El guard de {$id} coincide con el manifiesto.");
    unset($expectedActions[$id]);
}
$assert($expectedActions === [], 'Todas las acciones relevantes siguen declaradas.');

$managerFactory = static fn(array $permissions): object => new class($permissions) {
    public function __construct(private array $permissions) {}
    public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
    {
        return $module === 'gob_compras' && $groupId === 7 && in_array($permission, $this->permissions, true);
    }
};
$render = static function (string $tab, array $permissions) use ($root, $managerFactory, $pdo, $current_group_id): string {
    $gestor_modulos = $managerFactory($permissions);
    $_GET = ['view' => 'gobk_tarifas', 'tab' => $tab];
    $_POST = [];
    $module_action_result = null;
    ob_start();
    try {
        include $root . '/modules/gob_compras/views/tarifas.php';
        return (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw new RuntimeException("Falló el render {$tab}: {$error->getMessage()}", 0, $error);
    }
};

$read = $render('tarifas', ['gobk_tarifas.ver']);
$assert(str_contains($read, 'Material UIX'), 'Lectura conserva la tabla de tarifas.');
$assert(!str_contains($read, 'id="gobk-tar-modal"') && !str_contains($read, 'id="gobk-mat-modal"'), 'Lectura no renderiza modales mutadores.');
$assert(!str_contains($read, 'id="gobk-guide-importar"') && !str_contains($read, 'id="gobk-guide-nueva-tarifa"'), 'Lectura no muestra alta ni importación.');
$assert(!str_contains($read, 'id="gob-bulk-bar"') && !preg_match('/\sdata-gob-check-all(?:\s|>)/', $read), 'Lectura no presenta controles de edición masiva.');
$assert(!str_contains($read, 'action=gobk_tarifa_export'), 'Lectura no presenta exportación sin permiso.');
$assert(str_contains($read, 'hx-target="#gobk-tar-region"') && str_contains($read, 'hx-swap="outerHTML"'), 'La comparación conserva su contrato HTMX.');

$edit = $render('tarifas', ['gobk_tarifas.ver', 'gobk_tarifas.editar']);
$assert(str_contains($edit, 'id="gobk-tar-modal"') && str_contains($edit, 'id="gobk-mat-modal"'), 'Edición renderiza los dos formularios existentes.');
$assert(str_contains($edit, 'id="gobk-guide-importar"') && str_contains($edit, 'id="gobk-guide-nueva-tarifa"'), 'Edición presenta importación y alta.');
$assert(str_contains($edit, 'data-core-select-engine="pines"') && str_contains($edit, 'data-core-select-search="false"'), 'Los selects usan CoreSelect con motor apropiado.');
$assert(str_contains($edit, ui_field_classes('file', 'sm')) && str_contains($edit, ui_button_classes('primary', 'sm')), 'Los campos y acciones emplean las clases de las primitivas del core.');
$assert(str_contains($edit, 'action=gobk_tarifa_save') && str_contains($edit, 'action=gobk_mat_save'), 'Los formularios conservan sus endpoints.');
$assert(str_contains($edit, 'name="material_id"') && str_contains($edit, 'name="proveedor_id"') && str_contains($edit, 'name="contenido"'), 'Los formularios conservan los names/payloads.');

$delete = $render('materiales', ['gobk_tarifas.ver', 'gobk_tarifas.eliminar']);
$assert(str_contains($delete, 'onclick="gobkMatDelete('), 'Eliminar muestra borrado de material cuando está autorizado.');
$assert(!str_contains($delete, 'onclick=\'gobkMatEdit(') && !str_contains($delete, 'onclick=\'gobkTarEdit('), 'Eliminar no muestra controles de edición.');
$assert(!str_contains($delete, 'id="gobk-mat-modal"'), 'Eliminar no renderiza formularios que exigen editar.');
$deleteTarifa = $render('tarifas', ['gobk_tarifas.ver', 'gobk_tarifas.eliminar']);
$assert(str_contains($deleteTarifa, 'onclick="gobkTarDelete('), 'Eliminar muestra borrado de tarifa cuando está autorizado.');

$bulk = $render('tarifas', ['gobk_tarifas.ver', 'gobk_tarifas.bulk']);
$assert(str_contains($bulk, 'id="gob-bulk-bar"') && preg_match('/\sdata-gob-check-all(?:\s|>)/', $bulk), 'Bulk muestra selección y barra masiva.');
$assert(str_contains($bulk, ui_button_classes('primary', 'sm')), 'El botón bulk se genera desde la primitiva oficial.');
$assert(!str_contains($bulk, 'id="gobk-tar-modal"'), 'Bulk no habilita operaciones de edición individual.');

$export = $render('tarifas', ['gobk_tarifas.ver', 'gobk_tarifas.exportar']);
$assert(str_contains($export, 'action=gobk_tarifa_export'), 'Exportar muestra el menú cuando existe el permiso.');
$assert(!str_contains($export, 'id="gobk-tar-modal"'), 'Exportar no habilita edición.');

fwrite(STDOUT, "tarifas_uix_contract_test: OK\n");
