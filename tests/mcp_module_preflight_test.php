<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceGuard.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceService.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleInstallPreflightService.php';

use App\Modulos\Developer\ModuleInstallPreflightService;
use App\Modulos\Developer\ModuleWorkspaceGuard;
use App\Modulos\Developer\ModuleWorkspaceService;

$root = sys_get_temp_dir() . '/nex_mcp_preflight_' . bin2hex(random_bytes(6));
mkdir($root . '/modules_custom', 0775, true);
$workspace = new ModuleWorkspaceService(new ModuleWorkspaceGuard($root . '/modules_custom'), dirname(__DIR__) . '/modules/_plantilla');
$workspace->scaffold('preflight_mcp', 'Preflight MCP');
$guard = new ModuleWorkspaceGuard($root . '/modules_custom');
$service = new ModuleInstallPreflightService($guard);
$marker = $root . '/php-was-executed';
file_put_contents($guard->resolveWritableFile('preflight_mcp', 'tools/preflight_trap.php'), "<?php file_put_contents('" . addslashes($marker) . "', 'executed');");
$result = $service->preflight('preflight_mcp');
$failures = [];
$assert = static function (bool $value, string $message) use (&$failures): void { if (!$value) $failures[] = $message; };
$assert(($result['installable'] ?? false) === true, 'El preflight SQLite acepta y revierte los scripts del scaffold sin ejecutar PHP.');
$assert(($result['checks']['sqlite']['status'] ?? '') === 'passed' && ($result['checks']['mysql']['status'] ?? '') === 'not_available', 'El preflight separa SQLite ejecutable de MySQL no disponible.');
$assert(!file_exists($marker), 'El preflight no ejecuta PHP del módulo aunque el workspace contenga un archivo hostil.');
$mysqlPath = $guard->resolveWritableFile('preflight_mcp', 'db/install.mysql.sql');
$mysql = (string) file_get_contents($mysqlPath);
file_put_contents($mysqlPath, 'CREATE TABLE modelo_mysql_distinto (id INT PRIMARY KEY);');
$mismatch = $service->preflight('preflight_mcp');
$assert(($mismatch['installable'] ?? true) === false && ($mismatch['checks']['logical_model']['status'] ?? '') === 'failed', 'El preflight bloquea modelos lógicos MySQL/SQLite divergentes.');
file_put_contents($mysqlPath, $mysql);
$sourcePath = $guard->resolveWritableFile('preflight_mcp', 'tools/missing_column.php');
file_put_contents($sourcePath, "<?php \$pdo->query('SELECT columna_inexistente FROM preflight_mcp_servicios');");
$missingColumn = $service->preflight('preflight_mcp');
$assert(($missingColumn['installable'] ?? true) === false && ($missingColumn['checks']['code_contract']['status'] ?? '') === 'failed', 'El preflight bloquea código que consume una columna no creada por los scripts.');
unlink($sourcePath);
$migrationDirectory = dirname($guard->resolveWritableFile('preflight_mcp', 'db/migrations/sqlite/20260914_preflight.sql'));
if (!is_dir($migrationDirectory)) mkdir($migrationDirectory, 0775, true);
$migrationPath = $migrationDirectory . '/20260914_preflight.sql';
file_put_contents($migrationPath, 'CREATE TABLE migracion_rota (');
$invalidMigration = $service->preflight('preflight_mcp');
$assert(($invalidMigration['installable'] ?? true) === false && ($invalidMigration['checks']['sqlite']['status'] ?? '') === 'failed', 'El preflight ejecuta migraciones SQLite declaradas antes de permitir la instalación manual.');
unlink($migrationPath);
rmdir($migrationDirectory);
rmdir(dirname($migrationDirectory));
$workspace->write('preflight_mcp', 'db/install.sqlite.sql', 'CREATE TABLE roto (');
$invalid = $service->preflight('preflight_mcp');
$assert(($invalid['installable'] ?? true) === false && ($invalid['checks']['sqlite']['status'] ?? '') === 'failed', 'El preflight bloquea SQL SQLite inválido antes de la instalación manual.');
$cleanup = static function (string $directory) use (&$cleanup): void { foreach (scandir($directory) ?: [] as $entry) { if ($entry === '.' || $entry === '..') continue; $path = $directory . DIRECTORY_SEPARATOR . $entry; is_dir($path) && !is_link($path) ? $cleanup($path) : @unlink($path); } @rmdir($directory); };
$cleanup($root);
if ($failures !== []) { fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL); exit(1); }
echo "mcp_module_preflight_test: OK\n";
