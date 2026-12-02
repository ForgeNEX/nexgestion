<?php
declare(strict_types=1);

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$registryPath = $baseDir . '/src/Modulos/GestorModulos.php';
$groupsViewPath = $baseDir . '/views/grupos.php';
$usersViewPath = $baseDir . '/views/usuarios.php';
$profileActionPath = $baseDir . '/actions/usuarios/profile.php';
$registry = (string) file_get_contents($registryPath);
$groupsView = (string) file_get_contents($groupsViewPath);
$usersView = (string) file_get_contents($usersViewPath);
$profileAction = (string) file_get_contents($profileActionPath);

$assert(str_contains($registry, 'obtenerIdsGruposAdministrativos'), 'El gestor expone una única fuente para detectar grupos administrativos.');
$assert(str_contains($registry, 'ADMINISTRATIVE_PERMISSION_KEYS'), 'La definición de permisos administrativos está centralizada.');
$assert(str_contains($groupsView, 'Administrativo'), 'La vista de grupos contempla el badge administrativo.');
$assert(str_contains($usersView, 'Administrativo'), 'La vista de usuarios contempla el badge administrativo.');
$assert(str_contains($groupsView, 'obtenerIdsGruposAdministrativos'), 'La vista de grupos reutiliza la detección centralizada.');
$assert(str_contains($usersView, 'obtenerIdsGruposAdministrativos'), 'La vista de usuarios reutiliza la detección centralizada.');
$assert(str_contains($profileAction, 'u.group_id') && str_contains($profileAction, "'group_id'"), 'El perfil de usuario conserva el grupo para representar el badge.');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    require_once $baseDir . '/config.php';
    require_once $baseDir . '/src/Modulos/GestorModulos.php';

    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE module_group_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL)');
    $pdo->exec("INSERT INTO groups (name) VALUES ('usuarios'), ('control personalizado'), ('consulta'), ('Administrador'), ('Clientes')");
    $pdo->exec("INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES ('crm_core', 2, 'configuracion_usuarios.editar', 1), ('crm_core', 3, 'configuracion_usuarios.ver', 1), ('crm_core', 4, 'dashboard.ver', 0), ('crm_core', 5, 'configuracion_temas.gestionar', 1)");

    $manager = new App\Modulos\GestorModulos($pdo, $baseDir);
    $administrativeIds = $manager->obtenerIdsGruposAdministrativos([1, 2, 3, 4, 5]);
    sort($administrativeIds);

    $assert($administrativeIds === [2, 4], 'Detecta permisos de control y grupos admin integrados, pero no permisos de consulta ni Clientes.');
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
