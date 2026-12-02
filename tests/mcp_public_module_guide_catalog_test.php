<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/Developer/McpPublicGuide.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/McpPublicContract.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/PublicContractCatalog.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/PublicModuleGuideCatalog.php';

use App\Modulos\Developer\PublicContractCatalog;
use App\Modulos\Developer\PublicModuleGuideCatalog;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$catalog = new PublicModuleGuideCatalog(dirname(__DIR__));
$guides = $catalog->all();
$uris = array_column($guides, 'uri');
$assert($uris === [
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
], 'El catálogo publica únicamente las guías externas aprobadas y en orden estable.');
$integration = $catalog->read('crm://developer/guides/integration');
$assert(($integration['mimeType'] ?? '') === 'text/markdown' && str_contains((string) ($integration['text'] ?? ''), '# External Module Dev Guide'), 'El resource de integración devuelve Markdown público y no una ruta del host.');
$integrationGuide = array_values(array_filter($guides, static fn(array $guide): bool => $guide['id'] === 'module.guide.integration'))[0] ?? [];
$assert(($integrationGuide['contract_ids'] ?? []) === ['module.assets', 'module.hooks', 'module.manifest', 'module.relations', 'module.rules', 'module.runtime', 'module.ui', 'module.workflow'], 'Las guías declaran explícitamente los contratos públicos que desarrollan, incluido module.relations desde que §6.0 explica relación, panel y conversión.');
$assert(($integrationGuide['version'] ?? null) === '1', 'Cada guía pública está versionada para clientes MCP.');
$contractIds = array_flip(array_column((new PublicContractCatalog())->all(), 'id'));
foreach ($guides as $guide) {
    foreach ($guide['contract_ids'] as $contractId) {
        $assert(isset($contractIds[$contractId]), 'Cada contrato enlazado por una guía pública aparece en el catálogo MCP: ' . $contractId);
    }
}
$publicIndex = (string) file_get_contents(dirname(__DIR__) . '/modules/README.md');
foreach ($guides as $guide) {
    $assert(str_contains($publicIndex, $guide['uri']), 'Cada guía MCP tiene una referencia compatible en el índice público: ' . $guide['uri']);
}
$assert($catalog->read('crm://developer/guides/../../config') === null, 'El catálogo no resuelve URIs ni rutas arbitrarias.');
$serialized = json_encode($guides, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
$assert(!str_contains($serialized, 'PROMPTS/') && !str_contains($serialized, 'modules/'), 'El listado de recursos no filtra paths internos o de repositorio.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "mcp_public_module_guide_catalog_test: OK\n";
