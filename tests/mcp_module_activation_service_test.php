<?php
declare(strict_types=1);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "mcp_module_activation_service_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$baseDir = dirname(__DIR__);
require_once $baseDir . '/vendor/autoload.php';
require_once $baseDir . '/src/Modulos/GestorModulos.php';
require_once $baseDir . '/src/Modulos/Developer/ModuleWorkspaceGuard.php';
require_once $baseDir . '/src/Modulos/Developer/ModuleValidationService.php';
require_once $baseDir . '/src/Modulos/Developer/ModuleActivationService.php';
require_once $baseDir . '/src/Modulos/Developer/McpPublicContract.php';
require_once $baseDir . '/src/Modulos/Developer/PublicContractCatalog.php';

if (!function_exists('app_env')) {
    function app_env(string $key, mixed $default = null): mixed
    {
        return $GLOBALS['__mcp_activation_env'][$key] ?? $default;
    }
}
$GLOBALS['__mcp_activation_env'] = ['MODULES_CUSTOM_PATH' => 'modules_custom'];

use App\Modulos\Developer\ModuleActivationService;
use App\Modulos\Developer\ModuleValidationService;
use App\Modulos\Developer\ModuleWorkspaceGuard;
use App\Modulos\Developer\PublicContractCatalog;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};
$cleanup = static function (string $directory) use (&$cleanup): void {
    foreach (scandir($directory) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        is_dir($path) && !is_link($path) ? $cleanup($path) : @unlink($path);
    }
    @rmdir($directory);
};

$root = sys_get_temp_dir() . '/nex_mcp_activation_' . bin2hex(random_bytes(6));
$custom = $root . '/modules_custom';
mkdir($root . '/modules', 0775, true);
mkdir($custom . '/mcp_lifecycle/views', 0775, true);
mkdir($custom . '/mcp_lifecycle/actions', 0775, true);
mkdir($custom . '/mcp_lifecycle/db', 0775, true);
file_put_contents($custom . '/mcp_lifecycle/views/panel.php', "<?php\ndeclare(strict_types=1);\n");
file_put_contents($custom . '/mcp_lifecycle/actions/guardar.php', "<?php\ndeclare(strict_types=1);\n\nreturn ['ok' => true, 'message' => 'Guardado.'];\n");
file_put_contents($custom . '/mcp_lifecycle/db/install.mysql.sql', "CREATE TABLE IF NOT EXISTS mcp_lifecycle_rows (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, PRIMARY KEY (id)) ENGINE=InnoDB;\n");
file_put_contents($custom . '/mcp_lifecycle/db/install.sqlite.sql', "CREATE TABLE IF NOT EXISTS mcp_lifecycle_rows (id INTEGER PRIMARY KEY);\n");
file_put_contents($custom . '/mcp_lifecycle/db/uninstall.sqlite.sql', "DROP TABLE IF EXISTS mcp_lifecycle_rows;\n");
$manifest = [
    'slug' => 'mcp_lifecycle',
    'name' => 'MCP Lifecycle',
    'description' => 'Fixture aislado de activación MCP',
    'version' => '1.0.0',
    'views' => [['id' => 'mcp_panel', 'title' => 'Panel', 'file' => 'panel.php', 'menu' => true, 'permissions' => ['ver']]],
    'actions' => [['id' => 'guardar', 'view' => 'mcp_panel', 'file' => 'guardar.php', 'permission' => 'mcp_panel.editar', 'methods' => ['POST']]],
    'install_sql_mysql' => 'db/install.mysql.sql',
    'install_sql_sqlite' => 'db/install.sqlite.sql',
    'uninstall_sql_sqlite' => 'db/uninstall.sqlite.sql',
];
file_put_contents($custom . '/mcp_lifecycle/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, description TEXT)');
$pdo->exec("INSERT INTO groups (name) VALUES ('Administrador')");
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'active')");
$pdo->exec("INSERT INTO users (group_id, status) VALUES (1, 'active')");
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
$pdo->exec('CREATE TABLE modules (slug TEXT PRIMARY KEY, name TEXT NOT NULL, description TEXT, version TEXT NOT NULL DEFAULT \'1.0.0\', is_core INTEGER NOT NULL DEFAULT 0, installed INTEGER NOT NULL DEFAULT 0, enabled INTEGER NOT NULL DEFAULT 0, metadata TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE module_group_access (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, can_access INTEGER NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, group_id))');
$pdo->exec('CREATE TABLE module_group_permissions (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, group_id, permission_key))');
$pdo->exec('CREATE TABLE public_route_aliases (id INTEGER PRIMARY KEY AUTOINCREMENT, module_slug TEXT NOT NULL, endpoint_id TEXT NOT NULL, title TEXT NOT NULL, target_file TEXT NOT NULL, methods TEXT NOT NULL DEFAULT \'GET\', alias_path TEXT NOT NULL UNIQUE, is_enabled INTEGER NOT NULL DEFAULT 1, is_iframe_enabled INTEGER NOT NULL DEFAULT 1, iframe_height INTEGER NOT NULL DEFAULT 820, created_at DATETIME, updated_at DATETIME, UNIQUE (module_slug, endpoint_id))');

$guard = new ModuleWorkspaceGuard($custom);
$service = new ModuleActivationService($pdo, $guard, new ModuleValidationService($guard, $baseDir . '/scripts/validate_module_manifests.php'), $root, $root . '/modules');
$enabled = $service->toggle('mcp_lifecycle', true, 1);
$state = $pdo->query("SELECT installed, enabled FROM modules WHERE slug = 'mcp_lifecycle'")->fetch(PDO::FETCH_ASSOC) ?: [];
$assert(($enabled['installed'] ?? false) && ($enabled['enabled'] ?? false) && (int) ($state['installed'] ?? 0) === 1 && (int) ($state['enabled'] ?? 0) === 1, 'toggle_module instala y activa el módulo custom mediante GestorModulos.');
$disabled = $service->toggle('mcp_lifecycle', false, 1);
$state = $pdo->query("SELECT installed, enabled FROM modules WHERE slug = 'mcp_lifecycle'")->fetch(PDO::FETCH_ASSOC) ?: [];
$assert(($disabled['installed'] ?? false) && !($disabled['enabled'] ?? true) && (int) ($state['installed'] ?? 0) === 1 && (int) ($state['enabled'] ?? 1) === 0, 'toggle_module desactiva sin desinstalar ni purgar el módulo.');
file_put_contents($custom . '/mcp_lifecycle/manifest.json', '{');
try {
    $service->toggle('mcp_lifecycle', true, 1);
    $assert(false, 'Un manifest inválido no puede reactivar el módulo.');
} catch (RuntimeException) {
    $state = $pdo->query("SELECT installed, enabled FROM modules WHERE slug = 'mcp_lifecycle'")->fetch(PDO::FETCH_ASSOC) ?: [];
    $assert((int) ($state['installed'] ?? 0) === 1 && (int) ($state['enabled'] ?? 1) === 0, 'Un manifest inválido no altera el estado ya desactivado.');
}

// El ejemplo que recibe un agente por MCP debe recorrer el instalador real,
// no ser sólo un fragmento documental que parezca válido.
$example = (new PublicContractCatalog())->find('module.example.basic')['definition'] ?? [];
$exampleManifest = $example['manifest'] ?? null;
$exampleFiles = $example['files'] ?? null;
$assert(is_array($exampleManifest) && is_array($exampleFiles), 'El ejemplo público básico expone manifiesto y archivos para el fixture de instalación.');
if (is_array($exampleManifest) && is_array($exampleFiles)) {
    $exampleSlug = (string) ($exampleManifest['slug'] ?? '');
    $examplePath = $custom . DIRECTORY_SEPARATOR . $exampleSlug;
    foreach ($exampleFiles as $relativePath => $contents) {
        $target = $examplePath . DIRECTORY_SEPARATOR . $relativePath;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }
        file_put_contents($target, (string) $contents);
    }
    file_put_contents($examplePath . '/manifest.json', json_encode($exampleManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    $installedExample = $service->toggle($exampleSlug, true, 1);
    $exampleViewId = (string) ($exampleManifest['views'][0]['id'] ?? '');
    $exampleActionId = (string) ($exampleManifest['actions'][0]['id'] ?? '');
    $manager = new \App\Modulos\GestorModulos($pdo, $root);
    $view = $manager->obtenerVista($exampleViewId, 1);
    $canOpenView = $manager->tienePermisoVista($exampleViewId, 1);
    $action = $manager->obtenerAccionModulo($exampleViewId, $exampleActionId, 1);
    $sidebarMount = null;
    foreach ($manager->obtenerMontajes('sidebar.main', 1) as $mount) {
        if (($mount['slug'] ?? '') === $exampleSlug) {
            $sidebarMount = $mount;
            break;
        }
    }
    $sidebarMarkup = is_array($sidebarMount) && is_file((string) ($sidebarMount['path'] ?? ''))
        ? (string) file_get_contents((string) $sidebarMount['path'])
        : '';
    preg_match_all('/(?:href|hx-get)="[^"?]*\\?view=([a-z0-9_]+)/', $sidebarMarkup, $targets);
    $sidebarTargets = array_values(array_unique(array_map('strval', $targets[1] ?? [])));

    $assert(($installedExample['installed'] ?? false) && ($installedExample['enabled'] ?? false), 'El ejemplo público básico se instala y activa mediante el flujo canónico.');
    $assert(($view['enabled'] ?? false) && ($view['allowed'] ?? false) && $canOpenView && is_file((string) ($view['path'] ?? '')), 'La vista declarada por el ejemplo queda disponible para el grupo autorizado.');
    $assert(($action['methods'] ?? []) === ['POST'] && is_file((string) ($action['path'] ?? '')), 'La acción POST declarada por el ejemplo queda resoluble tras instalarlo.');
    $assert($sidebarTargets === [$exampleViewId], 'El href y el hx-get del sidebar canónico apuntan exclusivamente a una vista declarada del ejemplo.');
}

$cleanup($root);
if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_module_activation_service_test: OK\n";
