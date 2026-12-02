<?php
/**
 * Fails when the public module-development SDK drifts from its descriptors.
 *
 * Usage: php scripts/audit_mcp_public_contracts.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/config.php';
require_once $root . '/src/Modulos/Developer/McpPublicContract.php';
require_once $root . '/src/Modulos/Developer/McpPublicGuide.php';
require_once $root . '/src/Modulos/Developer/PublicContractCatalog.php';
require_once $root . '/src/Modulos/Developer/PublicModuleGuideCatalog.php';
require_once $root . '/src/Modulos/Developer/PublicCapabilityCoverageCatalog.php';
require_once $root . '/api/resources/McpDeveloperResource.php';

use App\Api\Resources\McpDeveloperResource;
use App\Modulos\Developer\DeveloperScopeCatalog;
use App\Modulos\Developer\PublicContractCatalog;
use App\Modulos\Developer\PublicModuleGuideCatalog;

$errors = [];
$coverageOutput = [];
$coverageStatus = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/generate_mcp_public_capability_coverage.php') . ' --check 2>&1', $coverageOutput, $coverageStatus);
if ($coverageStatus !== 0) $errors[] = 'Cobertura MCP no está generada desde los propietarios públicos: ' . implode(' ', $coverageOutput);
$contracts = (new PublicContractCatalog())->all();
$guides = (new PublicModuleGuideCatalog($root))->all();
$byId = [];
$uris = [];
foreach ($contracts as $contract) {
    $id = (string) ($contract['id'] ?? '');
    $uri = (string) ($contract['resource_uri'] ?? '');
    if ($id === '' || isset($byId[$id])) $errors[] = "Contrato MCP duplicado o vacío: {$id}";
    if ($uri === '' || isset($uris[$uri])) $errors[] = "Resource MCP de contrato duplicado o vacío: {$uri}";
    $byId[$id] = $contract;
    $uris[$uri] = true;
}

$required = ['module.manifest', 'module.spec', 'module.hooks', 'module.assets', 'module.ui', 'module.runtime', 'module.data', 'module.relations', 'module.module-api', 'module.packaging', 'module.agent-runtime', 'module.agent.instructions', 'module.rules', 'module.example.basic', 'module.example.crud', 'module.example.module-api', 'module.workflow'];
foreach ($required as $id) {
    if (!isset($byId[$id])) $errors[] = "Falta descriptor MCP para la superficie pública {$id}.";
}

$manifestProperties = $byId['module.manifest']['definition']['properties'] ?? [];
foreach (['slug', 'name', 'version', 'views', 'actions', 'mounts', 'hooks', 'module_api'] as $property) {
    if (!is_array($manifestProperties) || !array_key_exists($property, $manifestProperties)) {
        $errors[] = "module.manifest no documenta la propiedad pública {$property}.";
    }
}
foreach (['views', 'actions', 'mounts'] as $property) {
    $items = $manifestProperties[$property]['items'] ?? null;
    if (!is_array($items) || !is_array($items['required'] ?? null) || !is_array($items['properties'] ?? null)) {
        $errors[] = "module.manifest no publica el schema de entradas {$property}.";
    }
}
$mountRequired = $manifestProperties['mounts']['items']['required'] ?? [];
if (!is_array($mountRequired) || array_diff(['id', 'point', 'file'], $mountRequired) !== []) {
    $errors[] = 'module.manifest no exige id, point y file en mounts.';
}
$moduleApiProperties = $byId['module.module-api']['definition']['properties'] ?? [];
foreach (['version', 'scopes', 'operations', 'webhooks'] as $property) {
    if (!is_array($moduleApiProperties) || !array_key_exists($property, $moduleApiProperties)) {
        $errors[] = "module.module-api no documenta la propiedad pública {$property}.";
    }
}
foreach (['scopes', 'operations', 'webhooks'] as $property) {
    if (!is_array($moduleApiProperties[$property]['items'] ?? null)) {
        $errors[] = "module.module-api no publica entradas de {$property}.";
    }
}

$basicExample = $byId['module.example.basic']['definition'] ?? [];
$basicManifest = is_array($basicExample['manifest'] ?? null) ? $basicExample['manifest'] : [];
$basicFiles = is_array($basicExample['files'] ?? null) ? $basicExample['files'] : [];
foreach (['install_sql_mysql', 'install_sql_sqlite', 'mounts'] as $field) {
    if (!array_key_exists($field, $basicManifest)) $errors[] = "module.example.basic no contiene {$field}.";
}
if (!str_contains((string) ($basicFiles['mounts/sidebar_link.php'] ?? ''), 'href=') || !str_contains((string) ($basicFiles['mounts/sidebar_link.php'] ?? ''), 'hx-get=')) {
    $errors[] = 'module.example.basic no demuestra un sidebar navegable con fallback y HTMX.';
}
$crudExample = $byId['module.example.crud']['definition'] ?? [];
if (($crudExample['required_scope'] ?? '') !== 'developer:module:read' || !isset($crudExample['workspace_files']['lib.php'], $crudExample['workspace_files']['views/servicios.php']) || !in_array('crm://developer/guides/ui-stack', (array) ($crudExample['required_resources'] ?? []), true)) {
    $errors[] = 'module.example.crud no dirige al scaffold, a la lectura segura y a la receta UI pública.';
}
$moduleApiExample = $byId['module.example.module-api']['definition'] ?? [];
$moduleApiExampleDeclaration = is_array($moduleApiExample['manifest_fragment']['module_api'] ?? null) ? $moduleApiExample['manifest_fragment']['module_api'] : [];
$moduleApiExampleScope = $moduleApiExampleDeclaration['scopes'][0]['id'] ?? '';
$moduleApiExampleOperation = $moduleApiExampleDeclaration['operations'][0] ?? [];
if ($moduleApiExampleScope !== 'module:mi_modulo:status:read' || !is_array($moduleApiExampleOperation) || ($moduleApiExampleOperation['scope'] ?? '') !== $moduleApiExampleScope || !str_contains((string) ($moduleApiExample['files']['api/provider.php'] ?? ''), 'return static function')) {
    $errors[] = 'module.example.module-api no demuestra scope, operación y proveedor locales válidos.';
}
$moduleData = $byId['module.data']['definition'] ?? [];
if (!in_array('actions/_guard.php', (array) ($moduleData['reference']['required_workspace_files'] ?? []), true) || !in_array('feedback HTMX', (array) ($moduleData['reference']['coverage'] ?? []), true) || !in_array('No consultar ni escribir tablas core por nombre; para perfiles usar custom_fields y para otras integraciones consultar contratos públicos.', (array) ($moduleData['ownership'] ?? []), true) || (($moduleData['runtime_context']['staff_view']['database'] ?? '') !== '$pdo es una instancia PDO del tenant ya disponible al incluir una vista declarada.')) {
    $errors[] = 'module.data no conserva el límite público de datos ni el CRUD de referencia.';
}
$relations = $byId['module.relations']['definition'] ?? [];
if (($relations['version'] ?? null) !== 1 || (($relations['targets']['client']['permission'] ?? '') !== 'crm_core:clientes.ver') || (($relations['targets']['prospect']['permission'] ?? '') !== 'crm_core:prospectos.ver') || (($relations['ui']['primitive'] ?? '') !== 'CoreEntitySelect')) {
    $errors[] = 'module.relations no publica targets, permisos e interfaz de relación revisados.';
}

$hooks = $byId['module.hooks']['definition'] ?? [];
foreach (['mounts', 'providers', 'hooks'] as $kind) {
    if (!is_array($hooks[$kind] ?? null) || $hooks[$kind] === []) {
        $errors[] = "module.hooks no publica {$kind}.";
    }
}
$pointIds = static function (array $points): array {
    return array_values(array_filter(array_map(static fn(mixed $point): string => is_array($point) ? (string) ($point['id'] ?? '') : '', $points)));
};
foreach (['client.profile.panels', 'prospect.profile.panels', 'dashboard.widgets', 'layout.widgets'] as $point) {
    if (!in_array($point, $pointIds((array) ($hooks['mounts'] ?? [])), true)) {
        $errors[] = "module.hooks no publica el mount granular {$point}.";
    }
}
$clientMount = array_values(array_filter((array) ($hooks['mounts'] ?? []), static fn(mixed $point): bool => is_array($point) && ($point['id'] ?? '') === 'client.profile.panels'))[0] ?? [];
if (!in_array('module_mount_client_id', (array) ($clientMount['context_variables'] ?? []), true)) {
    $errors[] = 'client.profile.panels no publica module_mount_client_id.';
}
$prospectMount = array_values(array_filter((array) ($hooks['mounts'] ?? []), static fn(mixed $point): bool => is_array($point) && ($point['id'] ?? '') === 'prospect.profile.panels'))[0] ?? [];
if (!in_array('module_mount_prospect_id', (array) ($prospectMount['context_variables'] ?? []), true)) {
    $errors[] = 'prospect.profile.panels no publica module_mount_prospect_id.';
}
foreach (['mounts', 'providers', 'hooks'] as $kind) {
    foreach ((array) ($hooks[$kind] ?? []) as $point) {
        if (!is_array($point)) continue;
        foreach (['version', 'input', 'output', 'lifecycle', 'permission', 'cardinality', 'idempotency', 'error_policy', 'example', 'incompatibilities'] as $field) {
            if (!array_key_exists($field, $point)) $errors[] = "module.hooks {$kind} " . ($point['id'] ?? '?') . " no publica {$field}.";
        }
    }
}

$runtimeExtensionPoints = static function (string $pattern) use ($root): array {
    $points = [];
    foreach (['src', 'views'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory));
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') continue;
            $source = file_get_contents($file->getPathname());
            if (!is_string($source) || preg_match_all($pattern, $source, $matches) !== 1) continue;
            foreach ($matches[1] as $point) $points[(string) $point] = true;
        }
    }
    ksort($points, SORT_STRING);
    return array_keys($points);
};
$publishedMounts = array_merge($pointIds((array) ($hooks['mounts'] ?? [])), $pointIds((array) ($hooks['providers'] ?? [])));
foreach ($runtimeExtensionPoints("/obtenerMontajes\\(\\s*'([a-z0-9_.]+)'/") as $point) {
    if (!in_array($point, $publishedMounts, true)) $errors[] = "El mount runtime {$point} no aparece en module.hooks.";
}
foreach ($runtimeExtensionPoints("/->do_hook\\(\\s*'([a-z0-9_.]+)'/") as $anchor) {
    if (!in_array($anchor, $pointIds((array) ($hooks['hooks'] ?? [])), true)) $errors[] = "El hook runtime {$anchor} no aparece en module.hooks.";
}

$assets = $byId['module.assets']['definition']['assets'] ?? [];
if (!is_array($assets) || $assets === []) {
    $errors[] = 'module.assets no publica ningún activo.';
} else {
    $assetIds = [];
    $assetLoader = (string) file_get_contents($root . '/assets/js/core-asset-loader.js');
    foreach ($assets as $asset) {
        if (!is_array($asset) || !is_string($asset['id'] ?? null) || ($asset['id'] ?? '') === '') {
            $errors[] = 'module.assets contiene un activo sin id.';
            continue;
        }
        if (isset($assetIds[$asset['id']])) $errors[] = "module.assets duplica {$asset['id']}.";
        $assetIds[$asset['id']] = true;
        foreach (['version', 'input', 'output', 'lifecycle', 'permission', 'cardinality', 'idempotency', 'error_policy', 'example', 'incompatibilities'] as $field) {
            if (!array_key_exists($field, $asset)) $errors[] = "module.assets {$asset['id']} no publica {$field}.";
        }
        if (($asset['availability'] ?? '') === 'public' && !in_array($asset['integration'] ?? '', ['asset_loader', 'wrapper', 'global', 'shell', 'runtime_contract'], true)) {
            $errors[] = "module.assets publica {$asset['id']} sin integración válida.";
        }
        $loaderKey = $asset['loader_key'] ?? null;
        if (is_string($loaderKey) && preg_match('/^\s{8}' . preg_quote($loaderKey, '/') . ':\s*\{/m', $assetLoader) !== 1) {
            $errors[] = "El asset loader público {$loaderKey} no existe en core-asset-loader.js.";
        }
    }
    foreach (['canvas-confetti', 'editorjs', 'filepond', 'fullcalendar', 'tabulator', 'virtual-select', 'retejs'] as $assetId) {
        if (!isset($assetIds[$assetId])) $errors[] = "module.assets no clasifica {$assetId}.";
    }
}

$ui = $byId['module.ui']['definition'] ?? [];
foreach ((array) ($ui['partials'] ?? []) as $partial) {
    if (!is_string($partial) || !preg_match('/^[a-z0-9_]+\\.php$/', $partial) || !is_file($root . '/views/partials/' . $partial)) {
        $errors[] = "La partial UI pública {$partial} no existe.";
    }
}
$helpers = (string) file_get_contents($root . '/helpers.php');
foreach ((array) ($ui['php_helpers'] ?? []) as $helper) {
    if (!is_string($helper) || preg_match('/function\\s+' . preg_quote($helper, '/') . '\\s*\\(/', $helpers) !== 1) {
        $errors[] = "El helper UI público {$helper} no existe.";
    }
}
$uiJavascript = array_values((array) ($ui['javascript'] ?? []));
if (count($uiJavascript) !== count(array_unique($uiJavascript))) $errors[] = 'module.ui duplica una primitive JavaScript.';
$uiGuide = (string) file_get_contents($root . '/modules/STACK_CORE_UI.md');
preg_match_all('/window\\.(Core[A-Za-z0-9_]+)/', $uiGuide, $documentedPrimitives);
foreach (array_unique($documentedPrimitives[1] ?? []) as $primitive) {
    if (!in_array($primitive, $uiJavascript, true)) $errors[] = "La primitive UI documentada {$primitive} no aparece en module.ui.";
}

/*
 * PARIDAD EN LOS DOS SENTIDOS PARA EL VOCABULARIO PHP. Es la regla de arriba
 * -la de `window.Core*`-, que faltaba para los helpers. Medido en este lote:
 * la guia distribuible ensenaba NUEVE `ui_*()` y el contrato publicaba CUATRO,
 * asi que un agente externo que leyera `module.ui` no veia la etiqueta del
 * campo, ni su ayuda, ni el atributo de seleccionado, ni la insignia por
 * estado de dominio. Una guia que ensena lo que el contrato no publica es una
 * promesa sin respaldo; un contrato que publica lo que la guia no explica es
 * una API sin manual.
 */
/*
 * EL FLUJO CITA TODAS LAS TOOLS. `module.workflow` es la secuencia que sigue
 * un agente de punta a punta; si una tool existe, tiene scope y no aparece en
 * ninguna fase, el agente no la usará nunca aunque cambie el resultado -pasó
 * con el preflight de instalación y con los diagnósticos posteriores-.
 */
$workflowDefinition = $byId['module.workflow']['definition'] ?? [];
$workflowMentions = [];
array_walk_recursive($workflowDefinition, static function (mixed $value) use (&$workflowMentions): void {
    if (is_string($value)) $workflowMentions[] = $value;
});
$workflowText = implode(' ', $workflowMentions);
foreach (McpDeveloperResource::toolDefinitions(['scopes' => array_keys(DeveloperScopeCatalog::labels())]) as $runtimeTool) {
    $toolName = (string) ($runtimeTool['name'] ?? '');
    if ($toolName !== '' && !str_contains($workflowText, $toolName)) {
        $errors[] = "La tool {$toolName} no aparece en ninguna fase de module.workflow.";
    }
}

$uiPhpHelpers = array_values(array_filter((array) ($ui['php_helpers'] ?? []), 'is_string'));
preg_match_all('/\b(ui_[a-z_]+)\s*\(/', $uiGuide, $documentedHelpers);
$documentedHelpers = array_values(array_unique($documentedHelpers[1] ?? []));
foreach ($documentedHelpers as $helper) {
    if (!in_array($helper, $uiPhpHelpers, true)) $errors[] = "El helper UI documentado {$helper}() no aparece en module.ui.";
}
foreach ($uiPhpHelpers as $helper) {
    if (!in_array($helper, $documentedHelpers, true)) $errors[] = "El helper UI público {$helper}() no se explica en modules/STACK_CORE_UI.md.";
}
$javascriptSources = '';
foreach (['assets/js', 'assets/js/src'] as $directory) {
    foreach (glob($root . '/' . $directory . '/core-*.js') ?: [] as $file) {
        $javascriptSources .= "\n" . file_get_contents($file);
    }
}
foreach ($uiJavascript as $primitive) {
    if (!is_string($primitive) || preg_match('/(?:window|global)\\.' . preg_quote($primitive, '/') . '\\s*=/', $javascriptSources) !== 1) {
        $errors[] = "La primitive JavaScript pública {$primitive} no tiene implementación runtime.";
    }
}
$uiPrimitives = [];
foreach ((array) ($ui['primitive_catalog'] ?? []) as $primitive) {
    if (!is_array($primitive) || !is_string($primitive['id'] ?? null) || $primitive['id'] === '') {
        $errors[] = 'module.ui contiene una ficha de primitive sin id.';
        continue;
    }
    if (isset($uiPrimitives[$primitive['id']])) $errors[] = "module.ui duplica la ficha {$primitive['id']}.";
    $uiPrimitives[$primitive['id']] = $primitive;
    foreach (['version', 'kind', 'input', 'output', 'lifecycle', 'permission', 'cardinality', 'idempotency', 'error_policy', 'example', 'incompatibilities', 'required_resources'] as $field) {
        if (!array_key_exists($field, $primitive)) $errors[] = "module.ui {$primitive['id']} no publica {$field}.";
    }
}
foreach ($uiJavascript as $primitive) {
    if (!isset($uiPrimitives[$primitive])) $errors[] = "La primitive JavaScript pública {$primitive} no tiene ficha MCP.";
}
foreach (['CoreHero', 'CoreForm', 'CoreChoice', 'CoreAction', 'CoreState'] as $primitive) {
    if (!isset($uiPrimitives[$primitive])) $errors[] = "La primitive server pública {$primitive} no tiene ficha MCP.";
}
foreach ($uiPrimitives as $primitive) {
    if (($primitive['kind'] ?? '') === 'asset_backed' && !isset($assetIds[$primitive['required_asset'] ?? ''])) {
        $errors[] = "module.ui {$primitive['id']} referencia un asset público inexistente.";
    }
}

foreach ($guides as $guide) {
    $uri = (string) ($guide['uri'] ?? '');
    if ($uri === '' || isset($uris[$uri])) $errors[] = "Resource MCP de guía duplicado o vacío: {$uri}";
    $uris[$uri] = true;
    foreach ((array) ($guide['contract_ids'] ?? []) as $contractId) {
        if (!isset($byId[$contractId])) $errors[] = "La guía {$guide['id']} referencia el contrato MCP inexistente {$contractId}.";
    }
}

$resourceAdapter = new McpDeveloperResource(new PDO('sqlite::memory:'), ['id' => 1, 'scopes' => ['developer:contracts:read']]);
$listResources = new ReflectionMethod($resourceAdapter, 'resources');
$listResources->setAccessible(true);
$readResource = new ReflectionMethod($resourceAdapter, 'readResource');
$readResource->setAccessible(true);
$announced = $listResources->invoke($resourceAdapter);
$announcedUris = [];
foreach ((array) $announced as $resource) {
    $uri = is_array($resource) ? (string) ($resource['uri'] ?? '') : '';
    if ($uri === '' || isset($announcedUris[$uri])) {
        $errors[] = 'El listado MCP anuncia un resource vacío o duplicado.';
        continue;
    }
    $announcedUris[$uri] = true;
    $read = $readResource->invoke($resourceAdapter, ['uri' => $uri]);
    $text = is_array($read) ? ($read['contents'][0]['text'] ?? null) : null;
    if (!is_string($text) || $text === '') $errors[] = "El resource MCP anunciado {$uri} no es legible.";
}
foreach ($uris as $uri => $_) {
    if (!isset($announcedUris[$uri])) $errors[] = "El resource público {$uri} no está anunciado por MCP.";
}

$generationOutput = [];
$generationStatus = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/generate_mcp_developer_openapi.php') . ' --check 2>&1', $generationOutput, $generationStatus);
if ($generationStatus !== 0) $errors[] = 'OpenAPI MCP no está generado desde el runtime: ' . implode(' ', $generationOutput);

$openApi = json_decode((string) file_get_contents($root . '/api/developer-openapi.json'), true);
if (!is_array($openApi)) {
    $errors[] = 'api/developer-openapi.json no es JSON válido.';
} else {
    $tools = [];
    foreach ((array) ($openApi['x-mcp-tools'] ?? []) as $tool) {
        if (!is_array($tool) || !is_string($tool['name'] ?? null)) continue;
        $tools[$tool['name']] = $tool;
    }
    $runtimeTools = McpDeveloperResource::toolDefinitions(['scopes' => array_keys(DeveloperScopeCatalog::labels())]);
    $runtimeByName = [];
    foreach ($runtimeTools as $tool) $runtimeByName[$tool['name']] = $tool;
    foreach ($runtimeByName as $name => $runtimeTool) {
        if (!isset($tools[$name])) {
            $errors[] = "OpenAPI no documenta la tool MCP runtime {$name}.";
            continue;
        }
        $reference = (string) ($tools[$name]['input_schema']['$ref'] ?? '');
        $schemaName = basename($reference);
        $documentedSchema = $openApi['components']['schemas'][$schemaName] ?? null;
        if ($reference === '' || $documentedSchema !== ($runtimeTool['inputSchema'] ?? null)) {
            $errors[] = "OpenAPI no coincide con el schema runtime de {$name}.";
        }
        if (!isset($tools[$name]['result_schema'])) $errors[] = "OpenAPI no publica el resultado de {$name}.";
    }
    foreach ($tools as $name => $tool) {
        if (!isset($runtimeByName[$name])) $errors[] = "OpenAPI publica una tool MCP inexistente: {$name}.";
        $scope = (string) ($tool['required_scope'] ?? '');
        if (!DeveloperScopeCatalog::isKnown($scope)) $errors[] = "OpenAPI usa un scope MCP desconocido en {$name}: {$scope}.";
        if ($scope !== '' && !in_array($name, array_column(McpDeveloperResource::toolDefinitions(['scopes' => [$scope]]), 'name'), true)) {
            $errors[] = "El scope OpenAPI {$scope} no concede la tool runtime {$name}.";
        }
    }
}

$instructionFiles = $byId['module.agent.instructions']['definition']['files'] ?? [];
foreach (['AGENTS.md', 'CLAUDE.md', 'SKILL.md'] as $filename) {
    $instruction = array_values(array_filter((array) $instructionFiles, static fn(array $file): bool => ($file['filename'] ?? '') === $filename))[0] ?? [];
    if (!str_contains((string) ($instruction['content'] ?? ''), 'audit_mcp_public_contracts.php')) {
        $errors[] = "{$filename} no exige la auditoría MCP al ampliar una superficie pública.";
    }
}

if ($errors !== []) {
    fwrite(STDERR, "MCP public contract audit FAILED\n" . implode(PHP_EOL, $errors) . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'MCP public contract audit OK: ' . count($contracts) . ' contratos y ' . count($guides) . " guías.\n");
