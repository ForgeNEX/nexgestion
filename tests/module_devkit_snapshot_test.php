<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModulePlatformContextProvider.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModulePackageSignatureService.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleRecipeResolver.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/ModuleDevkitSnapshotService.php';
require_once dirname(__DIR__) . '/api/resources/McpDeveloperResource.php';

use App\Modulos\Developer\ModuleDevkitSnapshotService;
use App\Api\Resources\McpDeveloperResource;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$snapshot = (new ModuleDevkitSnapshotService(new PDO('sqlite::memory:'), dirname(__DIR__) . '/scripts/nexgestion-module.py'))->build('2025-06-18', 262144);
$assert(($snapshot['format'] ?? '') === 'nexgestion-module-devkit/v1', 'El devkit declara un formato versionado.');
$assert(preg_match('/^[a-f0-9]{64}$/', (string) ($snapshot['contract_fingerprint'] ?? '')) === 1, 'El devkit contiene el fingerprint público de contratos.');
$assert(($snapshot['module_spec']['id'] ?? '') === 'module.spec' && is_array($snapshot['module_spec']['definition'] ?? null), 'El devkit incluye el schema ModuleSpec publicado.');
$assert(isset($snapshot['recipes']['staff_crud']['required_resources']) && isset($snapshot['sdk']['content']) && hash_equals((string) $snapshot['sdk']['sha256'], hash('sha256', (string) $snapshot['sdk']['content'])), 'El devkit incluye recetas y el SDK portable con hash verificable.');
$assert(($snapshot['security']['manual_module_installation'] ?? false) === true && ($snapshot['security']['mcp_accepts_module_binary'] ?? true) === false, 'El devkit conserva la instalación manual y prohíbe transferir binarios al MCP.');
$resource = new McpDeveloperResource(new PDO('sqlite::memory:'), ['id' => 1, 'scopes' => ['developer:contracts:read']]);
$read = new ReflectionMethod($resource, 'readResource');
$read->setAccessible(true);
$contents = $read->invoke($resource, ['uri' => 'crm://developer/devkit/module/v1']);
$downloaded = json_decode((string) ($contents['contents'][0]['text'] ?? ''), true);
$assert(($downloaded['format'] ?? '') === ModuleDevkitSnapshotService::FORMAT && ($downloaded['sdk']['sha256'] ?? '') === ($snapshot['sdk']['sha256'] ?? ''), 'El resource MCP descarga el mismo devkit público versionado.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "module_devkit_snapshot_test: OK\n";
