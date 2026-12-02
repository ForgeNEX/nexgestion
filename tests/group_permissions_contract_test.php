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

$createAction = (string) file_get_contents($baseDir . '/actions/grupos/create.php');
$resetAction = (string) file_get_contents($baseDir . '/actions/grupos/reset_permissions.php');
$deleteAction = (string) file_get_contents($baseDir . '/actions/grupos/delete.php');
$updateAction = (string) file_get_contents($baseDir . '/actions/grupos/update.php');
$groupsView = (string) file_get_contents($baseDir . '/views/grupos.php');
$registry = (string) file_get_contents($baseDir . '/src/Modulos/GestorModulos.php');

$assert(str_contains($createAction, 'permission_source_group_id'), 'Crear grupo recibe el origen obligatorio de permisos.');
$assert(str_contains($createAction, 'beginTransaction'), 'La creación y copia de permisos se ejecutan en transacción.');
$assert(str_contains($createAction, 'copiarConfiguracionAccesoGrupo'), 'Crear grupo delega la copia de permisos y accesos al gestor.');
$assert(str_contains($createAction, 'registrarBaselinePermisosGrupo'), 'Crear grupo guarda la instantánea inicial de permisos.');
$assert(str_contains($resetAction, 'restablecerConfiguracionAccesoGrupo'), 'Existe una acción transaccional para restablecer permisos.');
$assert(str_contains($registry, 'actualizarPermisosGrupo') && str_contains($registry, 'restablecerPermisosGrupoPorDominio'), 'El gestor soporta aplicar y restablecer un área completa de permisos.');
$assert(str_contains($createAction, '$sourceName === \'clientes\''), 'El backend excluye Clientes de los orígenes de permisos.');
$assert(str_contains($groupsView, 'name="permission_source_group_id"') && str_contains($groupsView, 'required'), 'El formulario exige seleccionar una base configurable.');
$assert(str_contains($groupsView, 'Personalizado ·'), 'El alta permite elegir grupos personalizados como base de permisos.');
$assert(str_contains($groupsView, 'name="reassign_group_id"'), 'La eliminación permite elegir el grupo de destino de los miembros.');
$assert(str_contains($deleteAction, 'UPDATE users SET group_id'), 'El borrado reasigna los miembros antes de eliminar el grupo.');
$assert(str_contains($deleteAction, "LOWER(name) = 'usuarios'"), 'La reasignación usa Usuarios como destino predeterminado.');
$assert(str_contains($deleteAction, 'beginTransaction') && str_contains($deleteAction, 'commit'), 'La reasignación y eliminación se ejecutan en una transacción.');
$assert(str_contains($updateAction, 'grupo Clientes') && str_contains($groupsView, '$isClientsSystemGroup'), 'Clientes no puede editarse como grupo configurable.');
$assert(str_contains($registry, 'reconciliarGruposLegacyDesdeUsuarios'), 'La sincronización incluye reparación de grupos legacy.');
$assert(str_contains($registry, 'p.group_id IS NULL'), 'La reparación sólo considera grupos sin ninguna fila de permisos.');
$assert(str_contains($registry, "LOWER(name) = 'usuarios'"), 'La reparación usa Usuarios como fuente.');
$assert(str_contains($registry, 'reconciliarGruposLegacyDesdeUsuarios();'), 'La reparación legacy se ejecuta durante la sincronización/update.');
$assert(str_contains($registry, 'repararGrupoUsuariosStockSiEstaDaniado'), 'La sincronización incluye reparación del grupo Usuarios dañado.');
$assert(str_contains($registry, 'esGrupoAdministradorProtegido'), 'El gestor identifica el grupo Administrador como plantilla protegida.');
$assert(str_contains($registry, 'repararGruposAdministradorStock'), 'La sincronización repara el acceso total del Administrador stock.');
$assert(str_contains($registry, 'core_group_permission_baselines'), 'El gestor persiste instantáneas iniciales de permisos.');
$assert(
    strpos($registry, '$this->sincronizarPermisosGrupo($installedManifiestos);') < strpos($registry, '$this->repararGrupoUsuariosStockSiEstaDaniado();'),
    'La reparación de Usuarios ocurre después de completar las filas de permisos.'
);
$assert(
    strpos($registry, '$this->aplicarPlantillaPermisosRecomendadaSiCorresponde();') < strpos($registry, '$this->reconciliarGruposLegacyDesdeUsuarios();')
        && strpos($registry, '$this->reconciliarGruposLegacyDesdeUsuarios();') < strpos($registry, '$this->sincronizarPermisosGrupo($installedManifiestos);'),
    'La reparación legacy ocurre antes de rellenar permisos vacíos por defecto.'
);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    require_once $baseDir . '/config.php';
    require_once $baseDir . '/src/Modulos/GestorModulos.php';
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE module_group_access (module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, can_access INTEGER NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(module_slug, group_id))');
    $pdo->exec('CREATE TABLE module_group_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(module_slug, group_id, permission_key))');
    $pdo->exec("INSERT INTO groups (name) VALUES ('usuarios'), ('nuevo'), ('legacy'), ('custom')");
    $pdo->exec("INSERT INTO module_group_access (module_slug, group_id, can_access) VALUES ('crm_core', 1, 1)");
    $pdo->exec("INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES ('crm_core', 1, 'dashboard.ver', 1), ('crm_core', 1, 'clientes.ver', 0), ('crm_core', 4, 'configuracion_usuarios.editar', 1)");

    $manager = new App\Modulos\GestorModulos($pdo, $baseDir);
    $copy = $manager->copiarConfiguracionAccesoGrupo(1, 2);
    $assert(($copy['ok'] ?? false) === true, 'La copia de grupo stock termina correctamente.');
    $assert((int) $pdo->query("SELECT can_access FROM module_group_access WHERE group_id = 2 AND module_slug = 'crm_core'")->fetchColumn() === 1, 'La copia transfiere el acceso de módulo.');
    $assert((int) $pdo->query("SELECT is_allowed FROM module_group_permissions WHERE group_id = 2 AND permission_key = 'dashboard.ver'")->fetchColumn() === 1, 'La copia transfiere permisos concedidos.');
    $assert((int) $pdo->query("SELECT is_allowed FROM module_group_permissions WHERE group_id = 2 AND permission_key = 'clientes.ver'")->fetchColumn() === 0, 'La copia conserva permisos denegados explícitos.');
    $customCopy = $manager->copiarConfiguracionAccesoGrupo(4, 2);
    $assert(($customCopy['ok'] ?? false) === true, 'La copia acepta un grupo personalizado como origen.');
    $assert((int) $pdo->query("SELECT is_allowed FROM module_group_permissions WHERE group_id = 2 AND permission_key = 'configuracion_usuarios.editar'")->fetchColumn() === 1, 'La copia personalizada transfiere el permiso actual al grupo destino.');

    $reconcile = new ReflectionMethod($manager, 'reconciliarGruposLegacyDesdeUsuarios');
    $reconcile->invoke($manager);
    $assert((int) $pdo->query("SELECT is_allowed FROM module_group_permissions WHERE group_id = 3 AND permission_key = 'dashboard.ver'")->fetchColumn() === 1, 'La reparación completa grupos legacy vacíos desde Usuarios.');

    $repairPdo = new PDO('sqlite::memory:');
    $repairPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $repairPdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
    $repairPdo->exec('CREATE TABLE module_group_access (module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, can_access INTEGER NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(module_slug, group_id))');
    $repairPdo->exec('CREATE TABLE module_group_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(module_slug, group_id, permission_key))');
    $repairPdo->exec("INSERT INTO groups (name) VALUES ('Usuarios')");
    $repairPdo->exec("INSERT INTO module_group_access (module_slug, group_id, can_access) VALUES ('crm_core', 1, 0), ('booking', 1, 1)");
    $repairPdo->exec("INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES ('crm_core', 1, 'dashboard.ver', 0), ('crm_core', 1, 'perfil.ver', 1)");
    $repairManager = new App\Modulos\GestorModulos($repairPdo, $baseDir);
    $repairUsers = new ReflectionMethod($repairManager, 'repararGrupoUsuariosStockSiEstaDaniado');
    $repairUsers->invoke($repairManager);
    $assert((int) $repairPdo->query("SELECT is_allowed FROM module_group_permissions WHERE permission_key = 'dashboard.ver'")->fetchColumn() === 1, 'La reparación recupera Usuarios aunque ya existan filas denegadas.');
    $assert((int) $repairPdo->query("SELECT can_access FROM module_group_access WHERE module_slug = 'crm_core'")->fetchColumn() === 1, 'La reparación recupera el acceso al núcleo para Usuarios.');
    $assert((int) $repairPdo->query("SELECT can_access FROM module_group_access WHERE module_slug = 'booking'")->fetchColumn() === 0, 'La reparación mantiene bloqueados módulos ajenos al núcleo.');

    $repairPdo->exec('CREATE TABLE core_group_permission_baselines (group_id INTEGER PRIMARY KEY, source_group_id INTEGER NULL, source_group_name TEXT NOT NULL, snapshot_json TEXT NOT NULL, baseline_type TEXT NOT NULL, created_at TEXT, updated_at TEXT)');
    $repairPdo->exec("INSERT INTO groups (name) VALUES ('Grupo personalizado'), ('Administrador')");
    $repairPdo->exec("INSERT INTO module_group_access (module_slug, group_id, can_access) VALUES ('crm_core', 2, 1), ('booking', 2, 0)");
    $repairPdo->exec("INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES ('crm_core', 2, 'dashboard.ver', 1), ('crm_core', 2, 'clientes.ver', 0)");
    $baselineResult = $repairManager->registrarBaselinePermisosGrupo(2, 1);
    $assert(($baselineResult['ok'] ?? false) === true, 'Un grupo personalizado conserva la instantánea del origen.');
    $repairPdo->exec("UPDATE module_group_permissions SET is_allowed = 0 WHERE group_id = 2 AND permission_key = 'dashboard.ver'");
    $resetResult = $repairManager->restablecerConfiguracionAccesoGrupo(2);
    $assert(($resetResult['ok'] ?? false) === true, 'Restablecer recupera la configuración inicial del grupo.');
    $assert((int) $repairPdo->query("SELECT is_allowed FROM module_group_permissions WHERE group_id = 2 AND permission_key = 'dashboard.ver'")->fetchColumn() === 1, 'Restablecer no pone los permisos a cero.');
    $adminResult = $repairManager->actualizarPermisoGrupo('crm_core', 3, 'dashboard.ver', false);
    $assert(($adminResult['ok'] ?? true) === false, 'El Administrador stock rechaza modificaciones en backend.');

    if (!function_exists('core_action_require_permission')) {
        function core_action_require_permission(PDO $pdo, string $permission, array $methods = ['POST']): void
        {
        }
    }

    $lifecyclePdo = new PDO('sqlite::memory:');
    $lifecyclePdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $lifecyclePdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, description TEXT)');
    $lifecyclePdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, name TEXT NOT NULL)');
    $lifecyclePdo->exec('CREATE TABLE settings ("key" TEXT PRIMARY KEY, "value" TEXT)');
    $lifecyclePdo->exec("INSERT INTO groups (name, description) VALUES ('Administrador', 'admin'), ('Usuarios', 'base'), ('Clientes', 'sistema'), ('Custom origen', 'custom'), ('Custom destino', 'custom')");
    $lifecyclePdo->exec("INSERT INTO users (group_id, name) VALUES (4, 'Usuario por defecto'), (5, 'Usuario destino')");
    $GLOBALS['pdo'] = $lifecyclePdo;
    $GLOBALS['nexgestion_db_bootstrapped'] = true;
    $_SERVER['REQUEST_METHOD'] = 'POST';

    $_POST = ['id' => '4'];
    $defaultDelete = include $baseDir . '/actions/grupos/delete.php';
    $assert(($defaultDelete['ok'] ?? false) === true, 'El borrado permite eliminar un grupo con miembros.');
    $assert((int) $lifecyclePdo->query("SELECT group_id FROM users WHERE name = 'Usuario por defecto'")->fetchColumn() === 2, 'El destino predeterminado de los miembros es Usuarios.');
    $assert((int) $lifecyclePdo->query('SELECT COUNT(*) FROM groups WHERE id = 4')->fetchColumn() === 0, 'El grupo origen se elimina después de reasignar sus miembros.');

    $_POST = ['id' => '5', 'reassign_group_id' => '1'];
    $explicitDelete = include $baseDir . '/actions/grupos/delete.php';
    $assert(($explicitDelete['ok'] ?? false) === true, 'El borrado acepta un grupo de destino personalizado.');
    $assert((int) $lifecyclePdo->query("SELECT group_id FROM users WHERE name = 'Usuario destino'")->fetchColumn() === 1, 'La reasignación explícita mueve los miembros al grupo elegido.');

    $lifecyclePdo->exec("INSERT INTO groups (name, description) VALUES ('Custom bloqueado', 'custom')");
    $blockedGroupId = (int) $lifecyclePdo->lastInsertId();
    $lifecyclePdo->exec("INSERT INTO users (group_id, name) VALUES ($blockedGroupId, 'Usuario protegido')");
    $_POST = ['id' => (string) $blockedGroupId, 'reassign_group_id' => '3'];
    $blockedDelete = include $baseDir . '/actions/grupos/delete.php';
    $assert(($blockedDelete['ok'] ?? true) === false, 'Clientes no puede ser destino de una reasignación interna.');
    $assert((int) $lifecyclePdo->query("SELECT group_id FROM users WHERE name = 'Usuario protegido'")->fetchColumn() === $blockedGroupId, 'Una reasignación inválida no mueve usuarios ni elimina el grupo.');
}

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
