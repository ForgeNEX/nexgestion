<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/api/RouteContractCatalog.php';

use App\Api\RouteContractCatalog;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$assert(RouteContractCatalog::audienceFor('/tasks') === 'external', 'Las rutas externas deben conservar su audiencia.');
$assert(RouteContractCatalog::audienceFor('/agent/actions/create_task') === 'agent', 'Las rutas agentic deben clasificarse por prefijo.');
$assert(RouteContractCatalog::audienceFor('/mcp/developer') === 'developer', 'El MCP de desarrollo tiene audiencia propia y no cae en la API externa.');
$assert(RouteContractCatalog::audienceFor('/staff/tasks') === 'staff', 'Las rutas staff deben clasificarse por prefijo.');
$assert(RouteContractCatalog::audienceFor('/portal/summary') === 'portal', 'Las rutas portal deben clasificarse por prefijo.');

foreach (RouteContractCatalog::audiences() as $audience => $contract) {
    $path = dirname(__DIR__) . '/' . $contract['openapi'];
    $decoded = json_decode((string) file_get_contents($path), true);
    $assert(is_array($decoded) && isset($decoded['openapi'], $decoded['paths']), 'Contrato OpenAPI inválido para ' . $audience . '.');
}

$manifest = json_decode((string) file_get_contents(dirname(__DIR__) . '/modules/servicios_recurrentes/manifest.json'), true);
$assert(is_array($manifest) && (int) ($manifest['agent_api']['version'] ?? 0) === 1, 'El módulo piloto debe usar agent_api v1.');

require_once dirname(__DIR__) . '/src/Agent/AgentManifestRegistry.php';
$reflection = new ReflectionClass(App\Agent\AgentManifestRegistry::class);
$registry = $reflection->newInstanceWithoutConstructor();
$normalize = $reflection->getMethod('normalizeModuleManifest');
$normalized = $normalize->invoke($registry, ['slug' => 'servicios_recurrentes', 'name' => 'Servicios', 'installed' => true, 'enabled' => true], $manifest);
$assert(($normalized['agent_contract_source'] ?? '') === 'agent_api', 'El runtime debe preferir agent_api v1.');
$assert((int) ($normalized['agent_manifest']['version'] ?? 0) === 1, 'El runtime debe conservar la versión del contrato agentic.');

echo "api_route_contract_catalog_test: OK\n";
