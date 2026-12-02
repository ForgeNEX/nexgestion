<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/helpers.php';
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
});

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDOUT, "recursos_humanos_ajustes_ui_contract_test: SKIPPED (pdo_sqlite no disponible)\n");
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
$GLOBALS['nexgestion_db_driver'] = 'sqlite';
$GLOBALS['current_user'] = ['id' => 7, 'name' => 'Usuario UIX'];
$current_group_id = 7;

$schema = (string) file_get_contents($root . '/modules/recursos_humanos/db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') $pdo->exec($statement);
}

$departmentId = (int) $pdo->query("SELECT id FROM rrhh_departamentos WHERE nombre = 'Administración'")->fetchColumn();
$pdo->prepare("INSERT INTO rrhh_empleados (id, nombre, dni, email, departamento_id, puesto, fecha_alta)
    VALUES (1, 'Empleado Ajustes UIX', 'AJ-UIX-001', 'ajustes-uix@example.test', ?, 'Analista', '2024-01-10')")
    ->execute([$departmentId]);
$pdo->exec("INSERT INTO rrhh_festivos (fecha, nombre) VALUES ('2099-12-25', 'Festivo Ajustes UIX')");

$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};

$manifest = json_decode((string) file_get_contents($root . '/modules/recursos_humanos/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$viewPermissions = [];
foreach ($manifest['views'] ?? [] as $view) {
    if (($view['id'] ?? '') === 'rrhh_ajustes') $viewPermissions = $view['permissions'] ?? [];
}
$assert(in_array('ver', $viewPermissions, true) && in_array('gestionar', $viewPermissions, true), 'rrhh_ajustes conserva lectura y gestión declaradas.');

$expectedActions = [
    'departamento_save' => 'departamento_save.php',
    'departamento_delete' => 'departamento_delete.php',
    'festivo_save' => 'festivo_save.php',
    'festivo_delete' => 'festivo_delete.php',
    'rrhh_settings_save' => 'rrhh_settings_save.php',
];
foreach ($manifest['actions'] ?? [] as $action) {
    $id = (string) ($action['id'] ?? '');
    if (!isset($expectedActions[$id])) continue;
    $assert(($action['view'] ?? '') === 'rrhh_ajustes', "{$id} conserva su vista pública.");
    $assert(($action['file'] ?? '') === $expectedActions[$id], "{$id} conserva su handler.");
    $assert(($action['permission'] ?? '') === 'rrhh_ajustes.gestionar', "{$id} exige el permiso de gestión existente.");
    $assert(($action['methods'] ?? []) === ['POST'], "{$id} conserva POST.");
    $guard = (string) file_get_contents($root . '/modules/recursos_humanos/actions/' . $expectedActions[$id]);
    $assert(str_contains($guard, "['rrhh_ajustes.gestionar']"), "El guard de {$id} coincide con el manifiesto.");
    unset($expectedActions[$id]);
}
$assert($expectedActions === [], 'Todas las acciones mutadoras esperadas siguen declaradas.');

$managerFactory = static fn(array $permissions): object => new class($permissions) {
    public function __construct(private array $permissions) {}
    public function tienePermiso(string $module, string $permission, ?int $groupId = null): bool
    {
        return $module === 'recursos_humanos' && in_array($permission, $this->permissions, true);
    }
};

$render = static function (string $tab, array $permissions) use ($root, $managerFactory, $pdo, $current_group_id): string {
    $gestor_modulos = $managerFactory($permissions);
    $_GET = ['tab' => $tab];
    $_POST = [];
    $module_action_result = null;
    ob_start();
    try {
        include $root . '/modules/recursos_humanos/views/ajustes.php';
        return (string) ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw new RuntimeException("Falló el render {$tab}: {$error->getMessage()}", 0, $error);
    }
};

$readPermissions = ['rrhh_ajustes.ver'];
$managePermissions = ['rrhh_ajustes.ver', 'rrhh_ajustes.gestionar'];
foreach (['departamentos', 'festivos', 'general'] as $tab) {
    $html = $render($tab, $readPermissions);
    $assert(str_contains($html, 'Secciones de ajustes RRHH'), "{$tab} renderiza la navegación al grupo de lectura.");
    $assert(substr_count($html, 'aria-current="page"') === 1, "{$tab} anuncia una única pestaña activa.");
    $assert(!str_contains($html, 'type="submit"'), "{$tab} no presenta envíos al grupo de solo lectura.");
    $assert(!str_contains($html, 'hx-post="router.php?view=rrhh_ajustes&action='), "{$tab} no presenta mutaciones HTMX al grupo de solo lectura.");
}

$departmentsRead = $render('departamentos', $readPermissions);
$assert(str_contains($departmentsRead, 'Administración') && !str_contains($departmentsRead, 'name="responsable_empleado_id"'), 'La lectura conserva datos de departamento y oculta su formulario de escritura.');
$departmentsManage = $render('departamentos', $managePermissions);
$assert(str_contains($departmentsManage, 'action=departamento_save&tab=departamentos') && str_contains($departmentsManage, 'action=departamento_delete&tab=departamentos'), 'La gestión conserva alta, edición y borrado de departamentos.');
$assert(str_contains($departmentsManage, 'name="nombre"') && str_contains($departmentsManage, 'name="responsable_empleado_id"'), 'La gestión conserva los names del formulario de departamento.');
$assert(str_contains($departmentsManage, 'data-core-select-engine="pines"') && str_contains($departmentsManage, 'data-core-select-engine="native"'), 'Los selects montan CoreSelect con motor acorde al tamaño/opciones.');

$holidaysRead = $render('festivos', $readPermissions);
$assert(str_contains($holidaysRead, 'Festivo Ajustes UIX'), 'El grupo de lectura conserva el calendario laboral.');
$holidaysManage = $render('festivos', $managePermissions);
$assert(str_contains($holidaysManage, 'action=festivo_save&tab=festivos') && str_contains($holidaysManage, 'action=festivo_delete&tab=festivos'), 'La gestión conserva alta y borrado de festivos.');
$assert(str_contains($holidaysManage, 'name="fecha"') && str_contains($holidaysManage, 'name="nombre"'), 'La gestión conserva los names del formulario de festivos.');
$assert(str_contains($holidaysManage, 'data-core-datepicker'), 'La fecha usa CoreDatepicker.');

$generalRead = $render('general', $readPermissions);
$assert(str_contains($generalRead, 'name="dias_vacaciones_default"') && str_contains($generalRead, 'disabled'), 'La lectura muestra parámetros generales como campos deshabilitados.');
$generalManage = $render('general', $managePermissions);
$assert(str_contains($generalManage, 'action=rrhh_settings_save&tab=general') && str_contains($generalManage, 'name="alerta_dias_prueba"'), 'La gestión conserva el endpoint y los campos generales.');
$assert(str_contains($generalManage, 'ui-field') && str_contains($generalManage, 'ui-btn'), 'Los campos y acciones usan las primitivas oficiales del core.');

fwrite(STDOUT, "recursos_humanos_ajustes_ui_contract_test: OK\n");
