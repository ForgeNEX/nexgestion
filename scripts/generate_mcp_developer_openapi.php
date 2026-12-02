<?php
/**
 * Synchronizes the MCP tool portion of the public OpenAPI contract from runtime.
 *
 * Usage: php scripts/generate_mcp_developer_openapi.php --check|--write
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/config.php';
require_once $root . '/api/resources/McpDeveloperResource.php';

use App\Api\Resources\McpDeveloperResource;
use App\Modulos\Developer\DeveloperScopeCatalog;

$mode = $argv[1] ?? '--check';
if (!in_array($mode, ['--check', '--write'], true)) {
    fwrite(STDERR, "Uso: php scripts/generate_mcp_developer_openapi.php --check|--write\n");
    exit(2);
}

$path = $root . '/api/developer-openapi.json';
$source = file_get_contents($path);
$openApi = is_string($source) ? json_decode($source, true) : null;
if (!is_array($openApi)) {
    fwrite(STDERR, "OpenAPI MCP no es JSON válido.\n");
    exit(1);
}

$existing = [];
foreach ((array) ($openApi['x-mcp-tools'] ?? []) as $tool) {
    if (is_array($tool) && is_string($tool['name'] ?? null)) $existing[$tool['name']] = $tool;
}

$allScopes = array_keys(DeveloperScopeCatalog::labels());
$generated = [];
foreach (McpDeveloperResource::toolDefinitions(['scopes' => $allScopes]) as $runtimeTool) {
    $name = (string) $runtimeTool['name'];
    $previous = $existing[$name] ?? null;
    $inputReference = (string) ($previous['input_schema']['$ref'] ?? '');
    $resultSchema = $previous['result_schema'] ?? null;
    if ($inputReference === '' || !is_array($resultSchema)) {
        fwrite(STDERR, "La tool MCP {$name} necesita schemas OpenAPI de entrada y resultado.\n");
        exit(1);
    }
    $schemaName = basename($inputReference);
    $openApi['components']['schemas'][$schemaName] = $runtimeTool['inputSchema'];
    $scopes = [];
    foreach ($allScopes as $scope) {
        if (in_array($name, array_column(McpDeveloperResource::toolDefinitions(['scopes' => [$scope]]), 'name'), true)) $scopes[] = $scope;
    }
    if (count($scopes) !== 1) {
        fwrite(STDERR, "La tool MCP {$name} debe tener un único scope de desarrollador.\n");
        exit(1);
    }
    $generated[] = [
        'name' => $name,
        'required_scope' => $scopes[0],
        'input_schema' => ['$ref' => '#/components/schemas/' . $schemaName],
        'result_schema' => $resultSchema,
    ];
}
$openApi['x-mcp-tools'] = $generated;

if ($mode === '--check') {
    $current = json_decode((string) $source, true);
    if ($current !== $openApi) {
        fwrite(STDERR, "OpenAPI MCP desactualizado; ejecute php scripts/generate_mcp_developer_openapi.php --write\n");
        exit(1);
    }
    fwrite(STDOUT, "MCP OpenAPI generation check: OK\n");
    exit(0);
}

$encoded = json_encode($openApi, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if (!is_string($encoded) || file_put_contents($path, $encoded . "\n") === false) {
    fwrite(STDERR, "No se pudo escribir OpenAPI MCP.\n");
    exit(1);
}
fwrite(STDOUT, "MCP OpenAPI regenerated: api/developer-openapi.json\n");
