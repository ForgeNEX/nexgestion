<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/api/resources/McpDeveloperResource.php';

use App\Api\Resources\McpDeveloperResource;

$resource = new McpDeveloperResource(new PDO('sqlite::memory:'), ['id' => 1, 'scopes' => ['developer:contracts:read']]);
$method = new ReflectionMethod($resource, 'resources');
$method->setAccessible(true);
$snapshot = $method->invoke($resource);
$uris = array_column($snapshot, 'uri');
$expected = [
    'crm://developer/contracts',
    'crm://developer/devkit/module/v1',
    'crm://developer/contracts/module.agent-runtime',
    'crm://developer/instructions/module-agents',
    'crm://developer/contracts/module.assets',
    'crm://developer/contracts/module.communications',
    'crm://developer/contracts/module.core-capabilities',
    'crm://developer/contracts/module.data',
    'crm://developer/examples/basic-module',
    'crm://developer/examples/crud-module',
    'crm://developer/examples/module-api',
    'crm://developer/contracts/module.hooks',
    'crm://developer/contracts/module.manifest',
    'crm://developer/contracts/module.module-api',
    'crm://developer/contracts/module.packaging',
    'crm://developer/contracts/module.relations',
    'crm://developer/rules/modules',
    'crm://developer/contracts/module.runtime',
    'crm://developer/contracts/module.spec',
    'crm://developer/contracts/module.ui',
    'crm://developer/workflows/module-development',
    'crm://developer/guides/overview',
    'crm://developer/guides/agent-start',
    'crm://developer/guides/integration',
    'crm://developer/guides/ui-stack',
    'crm://developer/guides/core-capabilities',
    'crm://developer/guides/module-api',
    'crm://developer/guides/mcp-connection',
    'crm://developer/guides/erp-data',
    'crm://developer/guides/hooks-and-mounts',
    'crm://developer/guides/agent-runtime',
    'crm://developer/guides/communications',
    'crm://developer/guides/ux-animation',
    'crm://developer/guides/media',
    'crm://developer/guides/packaging',
];

if ($uris !== $expected) {
    fwrite(STDERR, 'El snapshot de resources MCP cambió. Actualiza descriptor, índice público, OpenAPI cuando aplique y este snapshot de forma explícita.' . PHP_EOL);
    exit(1);
}

echo "mcp_resources_snapshot_test: OK\n";
