<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceGuard.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleWorkspaceService.php';

use App\Modulos\Developer\ModuleWorkspaceGuard;
use App\Modulos\Developer\ModuleWorkspaceService;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};
$root = sys_get_temp_dir() . '/nex_mcp_workspace_' . bin2hex(random_bytes(6));
$custom = $root . '/modules_custom';
mkdir($custom, 0775, true);
$guard = new ModuleWorkspaceGuard($custom);
$service = new ModuleWorkspaceService($guard, dirname(__DIR__) . '/modules/_plantilla');

$scaffold = $service->scaffold('demo_mcp', 'Demo MCP');
$manifest = $custom . '/demo_mcp/manifest.json';
$assert(is_file($manifest) && in_array('views/servicios.php', $scaffold['files'], true), 'El scaffold copia la plantilla canónica dentro del único namespace del módulo.');
$assert(array_diff(['lib.php', 'actions/_guard.php', 'actions/create_servicio.php', 'actions/update_servicio.php', 'views/servicios.php', 'db/install.mysql.sql', 'db/install.sqlite.sql'], $scaffold['files']) === [], 'El scaffold entrega el CRUD de referencia con guard, acciones, vista y scripts por driver.');
$manifestContents = (string) file_get_contents($manifest);
$assert(str_contains($manifestContents, '"slug": "demo_mcp"') && !str_contains($manifestContents, '"slug": "_plantilla"'), 'El scaffold adapta la identidad de la plantilla al slug asignado.');
$scaffoldedSources = '';
foreach ($scaffold['files'] as $file) {
    $contents = file_get_contents($custom . '/demo_mcp/' . $file);
    $scaffoldedSources .= is_string($contents) ? $contents : '';
}
$assert(!str_contains($scaffoldedSources, '_plantilla') && !str_contains($scaffoldedSources, 'plantilla_') && !str_contains($scaffoldedSources, 'plt_'), 'El scaffold adapta identidad, IDs, prefijo PHP y tablas; no conserva símbolos de la plantilla.');
$manifestDefinition = json_decode($manifestContents, true);
$assert(($manifestDefinition['views'][0]['menu'] ?? true) === false && isset($manifestDefinition['mounts'][0]), 'El scaffold deja su navegación primaria en sidebar.main sin duplicarla como vista de menú.');
$libWrite = $service->write('demo_mcp', 'lib.php', "<?php\ndeclare(strict_types=1);\n");
$assert($libWrite['path'] === 'lib.php' && is_file($custom . '/demo_mcp/lib.php'), 'La capa de datos canónica lib.php se puede adaptar sin abrir otros archivos raíz.');
$write = $service->write('demo_mcp', 'views/nuevo.php', "<?php\ndeclare(strict_types=1);\n");
$assert($write['path'] === 'views/nuevo.php' && is_file($custom . '/demo_mcp/views/nuevo.php'), 'La escritura permitida queda dentro del árbol del módulo.');
$modules = $service->list();
$description = $service->describe('demo_mcp');
$read = $service->read('demo_mcp', 'views/nuevo.php');
$assert($modules === ['demo_mcp'] && ($description['manifest']['slug'] ?? null) === 'demo_mcp', 'La lectura lista únicamente módulos custom y entrega el manifiesto sin rutas del host.');
$assert(($read['path'] ?? null) === 'views/nuevo.php' && ($read['content'] ?? null) === "<?php\ndeclare(strict_types=1);\n", 'La lectura devuelve un archivo permitido con su contenido y revisión.');

foreach (['../config.php', '/tmp/out.php', 'views/../../config.php', 'private/secret.php', 'views/payload.exe'] as $hostile) {
    try {
        $service->write('demo_mcp', $hostile, 'x');
        $assert(false, 'La guardia rechazó una ruta hostil: ' . $hostile);
    } catch (RuntimeException) {
        $assert(true, 'La guardia rechaza ' . $hostile . '.');
    }
}

foreach (['../config.php', '/tmp/out.php', 'views/../../config.php', 'private/secret.php'] as $hostile) {
    try {
        $service->read('demo_mcp', $hostile);
        $assert(false, 'La lectura permitió una ruta hostil: ' . $hostile);
    } catch (RuntimeException) {
        $assert(true, 'La lectura rechaza ' . $hostile . '.');
    }
}

try {
    $service->write('demo_mcp', 'views/nuevo.php', 'cambio', str_repeat('0', 64));
    $assert(false, 'La escritura rechaza una revisión obsoleta.');
} catch (RuntimeException) {
    $assert(true, 'La escritura protege revisiones concurrentes.');
}

$original = (string) file_get_contents($custom . '/demo_mcp/views/nuevo.php');
$originalHash = hash('sha256', $original);
$batch = $service->applyChanges('demo_mcp', [
    ['op' => 'update', 'path' => 'views/nuevo.php', 'content' => "<?php\ndeclare(strict_types=1);\n// lote\n", 'expected_sha256' => $originalHash],
    ['op' => 'create', 'path' => 'views/lote.php', 'content' => "<?php\ndeclare(strict_types=1);\n"],
    ['op' => 'move', 'from' => 'views/lote.php', 'path' => 'views/lote_movido.php', 'expected_sha256' => hash('sha256', "<?php\ndeclare(strict_types=1);\n")],
], true);
$assert(($batch['dry_run'] ?? false) && ($batch['changed'] ?? true) === false && !is_file($custom . '/demo_mcp/views/lote_movido.php') && (string) file_get_contents($custom . '/demo_mcp/views/nuevo.php') === $original, 'El dry_run calcula el lote sin modificar el workspace.');

$applied = $service->applyChanges('demo_mcp', [
    ['op' => 'update', 'path' => 'views/nuevo.php', 'content' => "<?php\ndeclare(strict_types=1);\n// lote\n", 'expected_sha256' => $originalHash],
    ['op' => 'create', 'path' => 'views/lote.php', 'content' => "<?php\ndeclare(strict_types=1);\n"],
    ['op' => 'move', 'from' => 'views/lote.php', 'path' => 'views/lote_movido.php', 'expected_sha256' => hash('sha256', "<?php\ndeclare(strict_types=1);\n")],
], false);
$assert(($applied['changed'] ?? false) && is_file($custom . '/demo_mcp/views/lote_movido.php') && !is_file($custom . '/demo_mcp/views/lote.php') && str_contains((string) file_get_contents($custom . '/demo_mcp/views/nuevo.php'), '// lote'), 'El lote publica create, update y move como una única revisión del workspace.');

$afterBatch = (string) file_get_contents($custom . '/demo_mcp/views/nuevo.php');
try {
    $service->applyChanges('demo_mcp', [
        ['op' => 'update', 'path' => 'views/nuevo.php', 'content' => 'no debe publicarse', 'expected_sha256' => str_repeat('0', 64)],
        ['op' => 'delete', 'path' => 'views/lote_movido.php', 'expected_sha256' => hash_file('sha256', $custom . '/demo_mcp/views/lote_movido.php')],
    ], false);
    $assert(false, 'El lote rechaza una revisión obsoleta.');
} catch (RuntimeException) {
    $assert((string) file_get_contents($custom . '/demo_mcp/views/nuevo.php') === $afterBatch && is_file($custom . '/demo_mcp/views/lote_movido.php'), 'Un lote fallido no deja cambios parciales en el workspace.');
}

try {
    $service->applyChanges('demo_mcp', [['op' => 'create', 'path' => 'views/schema.php', 'content' => '<?php', 'unexpected' => true]], true);
    $assert(false, 'El lote acepta campos no publicados.');
} catch (RuntimeException) {
    $assert(!is_file($custom . '/demo_mcp/views/schema.php'), 'El lote rechaza una operación que no coincide con el schema público.');
}

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE modules (slug TEXT PRIMARY KEY, installed INTEGER NOT NULL DEFAULT 0, is_core INTEGER NOT NULL DEFAULT 0)');
    $deleted = $service->deleteDraft($pdo, 'demo_mcp');
    $assert(($deleted['deleted'] ?? false) && !is_dir($custom . '/demo_mcp'), 'deleteDraft borra un borrador que no está instalado.');
    $service->scaffold('locked_mcp', 'Locked MCP');
    $pdo->exec("INSERT INTO modules (slug, installed, is_core) VALUES ('locked_mcp', 1, 0)");
    try {
        $service->deleteDraft($pdo, 'locked_mcp');
        $assert(false, 'deleteDraft no borra un módulo instalado.');
    } catch (RuntimeException) {
        $assert(is_dir($custom . '/locked_mcp'), 'Un borrador instalado conserva su workspace ante deleteDraft.');
    }
}

$cleanup = static function (string $directory) use (&$cleanup): void {
    foreach (scandir($directory) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        is_dir($path) && !is_link($path) ? $cleanup($path) : @unlink($path);
    }
    @rmdir($directory);
};
$cleanup($root);

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_module_workspace_test: OK\n";
