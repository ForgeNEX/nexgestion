<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/api/resources/McpDeveloperResource.php';

use App\Api\Resources\McpDeveloperResource;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$tools = McpDeveloperResource::toolDefinitions(['scopes' => ['developer:contracts:read']]);
$assert(array_column($tools, 'name') === ['get_mcp_auth_context', 'get_platform_context', 'get_contract_changes', 'list_contracts', 'get_package_policy', 'get_contract_definition', 'resolve_module_recipe'], 'El scope de contratos publica lectura, compatibilidad, cambios, receta y contexto de permisos efectivos.');
$assert(array_column(McpDeveloperResource::toolDefinitions(['scopes' => ['developer:module:write']]), 'name') === ['write_module_file'], 'Un token de escritura obtiene sólo la herramienta que autoriza, sin lectura por implicación.');
$assert(array_column(McpDeveloperResource::toolDefinitions(['scopes' => ['developer:module:batch']]), 'name') === ['apply_module_changes'], 'El scope de lote no se concede por lectura o escritura y no publica instalación.');
$assert(array_column(McpDeveloperResource::toolDefinitions(['scopes' => ['developer:module:delete-draft']]), 'name') === ['delete_draft_module'], 'El borrado de borradores exige un scope distinto del lote y no desinstala módulos.');
$assert(array_column(McpDeveloperResource::toolDefinitions(['scopes' => ['developer:module:preflight']]), 'name') === ['preflight_module_install'], 'El preflight SQL exige un scope separado y no concede instalación remota.');
$assert(array_column(McpDeveloperResource::toolDefinitions(['scopes' => ['developer:module:state']]), 'name') === ['get_module_state'], 'El estado runtime exige scope readonly separado y no concede lifecycle remoto.');
$assert(array_column(McpDeveloperResource::toolDefinitions(['scopes' => ['developer:module:diagnostics']]), 'name') === ['get_module_diagnostics'], 'Los diagnósticos runtime exigen scope readonly separado y no exponen logs generales.');
$allTools = array_column(McpDeveloperResource::toolDefinitions(['scopes' => ['developer:contracts:read', 'developer:module:read', 'developer:module:scaffold', 'developer:module:write', 'developer:module:batch', 'developer:module:delete-draft', 'developer:module:preflight', 'developer:module:state', 'developer:module:diagnostics', 'developer:module:validate', 'developer:module:package']]), 'name');
$assert($allTools === ['get_mcp_auth_context', 'get_platform_context', 'get_contract_changes', 'list_contracts', 'get_package_policy', 'get_contract_definition', 'resolve_module_recipe', 'list_modules', 'get_module', 'read_module_file', 'scaffold_module', 'write_module_file', 'apply_module_changes', 'delete_draft_module', 'preflight_module_install', 'get_module_state', 'get_module_diagnostics', 'validate_module', 'attest_module_package'], 'El catálogo MCP expone lote, preflight, estado y diagnósticos separados de lectura, desarrollo y atestación, sin activación remota.');
$assert(McpDeveloperResource::isJsonContentType('application/json; charset=utf-8') && !McpDeveloperResource::isJsonContentType('text/plain'), 'El transporte de desarrollo exige JSON.');
$assert(McpDeveloperResource::accepts('application/json, text/event-stream', 'application/json') && McpDeveloperResource::accepts('application/json, text/event-stream', 'text/event-stream'), 'El transporte exige que el cliente anuncie ambos formatos Streamable HTTP.');
$source = (string) file_get_contents(dirname(__DIR__) . '/api/resources/McpDeveloperResource.php');
$assert(str_contains($source, 'originIsAllowed') && str_contains($source, 'McpResource::originMatchesHost'), 'La frontera de desarrollo conserva la comprobación Same-Origin contra DNS rebinding.');
$scopeResource = new McpDeveloperResource(new \PDO('sqlite::memory:'), ['id' => 1, 'scopes' => ['developer:contracts:read']]);
$scopeCall = new ReflectionMethod($scopeResource, 'callTool');
$scopeCall->setAccessible(true);
$dispatch = new ReflectionMethod($scopeResource, 'dispatch');
$dispatch->setAccessible(true);
$initialize = $dispatch->invoke($scopeResource, ['id' => 'platform-init', 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25']]);
$assert(preg_match('/^[a-f0-9]{64}$/', (string) ($initialize['result']['contract_fingerprint'] ?? '')) === 1 && ($initialize['result']['next_actions'] ?? []) === ['get_platform_context', 'resources/list', 'get_mcp_auth_context'], 'initialize entrega una huella y próximos pasos sin cargar recursos internos.');
$authContext = $scopeCall->invoke($scopeResource, ['name' => 'get_mcp_auth_context', 'arguments' => []]);
$authPayload = json_decode((string) ($authContext['content'][0]['text'] ?? ''), true);
$assert(($authPayload['auth_context']['scopes'] ?? []) === ['developer:contracts:read'] && in_array('get_mcp_auth_context', $authPayload['auth_context']['tools'] ?? [], true), 'El contexto MCP explica los scopes y tools efectivos sin revelar la API key.');
$platformContext = $scopeCall->invoke($scopeResource, ['name' => 'get_platform_context', 'arguments' => []]);
$platformPayload = json_decode((string) ($platformContext['content'][0]['text'] ?? ''), true);
$platform = $platformPayload['platform_context'] ?? [];
$platformJson = (string) ($platformContext['content'][0]['text'] ?? '');
$assert(($platformContext['isError'] ?? true) === false && preg_match('/^[a-f0-9]{64}$/', (string) ($platform['contract_fingerprint'] ?? '')) === 1 && ($platform['runtime']['database_driver'] ?? '') === 'sqlite' && ($platform['mcp']['protocol_version'] ?? '') === '2025-06-18' && in_array('module.assets', array_column($platform['public_capabilities']['contracts'] ?? [], 'id'), true), 'get_platform_context entrega fingerprint, runtime y catálogo público para resolver una receta compatible.');
$assert(!str_contains($platformJson, dirname(__DIR__)) && !str_contains($platformJson, 'DB_PASS') && (($platform['security']['contains_secrets'] ?? true) === false) && (($platform['security']['contains_host_paths'] ?? true) === false), 'get_platform_context no filtra rutas del host ni secretos de configuración.');
$invalidPlatformContext = $scopeCall->invoke($scopeResource, ['name' => 'get_platform_context', 'arguments' => ['extra' => true]]);
$assert(($invalidPlatformContext['isError'] ?? false) === true && (($invalidPlatformContext['_meta']['status'] ?? 0) === 422), 'get_platform_context rechaza argumentos no publicados.');
$unchangedChanges = $scopeCall->invoke($scopeResource, ['name' => 'get_contract_changes', 'arguments' => ['since_fingerprint' => $platform['contract_fingerprint']]]);
$unchangedPayload = json_decode((string) ($unchangedChanges['content'][0]['text'] ?? ''), true);
$unchanged = $unchangedPayload['contract_changes'] ?? [];
$assert(($unchangedChanges['isError'] ?? true) === false && (($unchanged['changed'] ?? true) === false) && (($unchanged['refresh_required'] ?? true) === false) && (($unchanged['changes']['added_contracts'] ?? null) === []), 'get_contract_changes reconoce un snapshot local vigente sin forzar una lectura adicional.');
$staleChanges = $scopeCall->invoke($scopeResource, ['name' => 'get_contract_changes', 'arguments' => ['since_fingerprint' => str_repeat('0', 64), 'known_contracts' => [['id' => 'module.assets', 'version' => '0'], ['id' => 'retired.contract', 'version' => '1']]]]);
$stalePayload = json_decode((string) ($staleChanges['content'][0]['text'] ?? ''), true);
$stale = $stalePayload['contract_changes'] ?? [];
$changedIds = array_column((array) ($stale['changes']['version_changed_contracts'] ?? []), 'id');
$removedIds = array_column((array) ($stale['changes']['removed_contracts'] ?? []), 'id');
$assert(($staleChanges['isError'] ?? true) === false && (($stale['changed'] ?? false) === true) && (($stale['refresh_required'] ?? false) === true) && in_array('module.assets', $changedIds, true) && in_array('retired.contract', $removedIds, true) && in_array('crm://developer/contracts/module.assets', $stale['refresh_resources'] ?? [], true), 'get_contract_changes detecta un contrato cambiado o retirado y dirige a refrescar sólo recursos públicos.');
$invalidChanges = $scopeCall->invoke($scopeResource, ['name' => 'get_contract_changes', 'arguments' => ['since_fingerprint' => 'stale']]);
$assert(($invalidChanges['isError'] ?? false) === true && (($invalidChanges['_meta']['status'] ?? 0) === 422), 'get_contract_changes rechaza fingerprints no verificables.');
$assetsDefinition = $scopeCall->invoke($scopeResource, ['name' => 'get_contract_definition', 'arguments' => ['contract_id' => 'module.assets']]);
$assetsPayload = json_decode((string) ($assetsDefinition['content'][0]['text'] ?? ''), true);
$assets = $assetsPayload['contract']['definition']['assets'] ?? [];
$assetsById = [];
foreach ($assets as $asset) if (is_array($asset)) $assetsById[$asset['id'] ?? ''] = $asset;
$assert(($assetsDefinition['isError'] ?? true) === false && ($assetsById['tabulator']['loader_key'] ?? null) === 'tabulator', 'get_contract_definition entrega el catálogo estructurado de activos públicos.');
$hooksDefinition = $scopeCall->invoke($scopeResource, ['name' => 'get_contract_definition', 'arguments' => ['contract_id' => 'module.hooks']]);
$hooksPayload = json_decode((string) ($hooksDefinition['content'][0]['text'] ?? ''), true);
$hooksMounts = $hooksPayload['contract']['definition']['mounts'] ?? [];
$prospectMount = array_values(array_filter($hooksMounts, static fn(mixed $mount): bool => is_array($mount) && ($mount['id'] ?? '') === 'prospect.profile.panels'))[0] ?? [];
$assert(in_array('module_mount_prospect_id', $prospectMount['context_variables'] ?? [], true), 'get_contract_definition entrega el contexto de mount de prospecto.');
$recipeDefinition = $scopeCall->invoke($scopeResource, ['name' => 'resolve_module_recipe', 'arguments' => ['profile' => 'staff_crud', 'capabilities' => ['list', 'form']]]);
$recipePayload = json_decode((string) ($recipeDefinition['content'][0]['text'] ?? ''), true);
$recipe = $recipePayload['recipe'] ?? [];
$assert(($recipeDefinition['isError'] ?? true) === false && ($recipe['status'] ?? '') === 'generated_workspace' && in_array('actions/_guard.php', $recipe['workspace_files'] ?? [], true) && in_array('crm://developer/contracts/module.data', $recipe['required_resources'] ?? [], true) && preg_match('/^[a-f0-9]{64}$/', (string) ($recipe['contract_fingerprint'] ?? '')) === 1 && in_array('scaffold_module', $recipe['next_actions'] ?? [], true), 'resolve_module_recipe entrega al agente scaffold, contratos, fingerprint y pasos obligatorios antes de mutar archivos.');
$protocol = new ReflectionMethod($scopeResource, 'protocolVersionIsAccepted');
$protocol->setAccessible(true);
$assert($protocol->invoke($scopeResource, ['method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25']]) === true, 'initialize negocia un cliente MCP reciente y responde con la revisión compatible del servidor.');
$assert(str_contains($source, 'respondAcceptedNotification') && str_contains($source, 'http_response_code(202)'), 'Las notificaciones MCP sin id reciben 202 en lugar de una respuesta JSON-RPC inválida.');
$resourceList = new ReflectionMethod($scopeResource, 'resources');
$resourceList->setAccessible(true);
$publicResources = $resourceList->invoke($scopeResource);
$assert(in_array('crm://developer/guides/integration', array_column($publicResources, 'uri'), true), 'resources/list incluye la guía pública de integración de módulos.');
$integrationResource = array_values(array_filter($publicResources, static fn(array $resource): bool => ($resource['uri'] ?? null) === 'crm://developer/guides/integration'))[0] ?? [];
$assert(($integrationResource['_meta']['version'] ?? null) === '1' && in_array('module.manifest', $integrationResource['_meta']['contract_ids'] ?? [], true), 'resources/list expone la versión y los contratos relacionados de cada guía pública.');
$readResource = new ReflectionMethod($scopeResource, 'readResource');
$readResource->setAccessible(true);
$guideResource = $readResource->invoke($scopeResource, ['uri' => 'crm://developer/guides/integration']);
$assert(($guideResource['contents'][0]['mimeType'] ?? '') === 'text/markdown' && str_contains((string) ($guideResource['contents'][0]['text'] ?? ''), '# External Module Dev Guide'), 'resources/read entrega la guía pública como Markdown.');
foreach ($publicResources as $listedResource) {
    $uri = (string) ($listedResource['uri'] ?? '');
    if ($uri === '') continue;
    $resolved = $readResource->invoke($scopeResource, ['uri' => $uri]);
    $assert(is_array($resolved['contents'] ?? null) && count($resolved['contents']) === 1, "Todo resource anunciado por resources/list se puede leer: {$uri}.");
}
$deniedWrite = $scopeCall->invoke($scopeResource, ['name' => 'write_module_file', 'arguments' => ['slug' => 'demo', 'path' => 'views/demo.php', 'content' => '<?php']]);
$assert(($deniedWrite['isError'] ?? false) === true && (($deniedWrite['_meta']['status'] ?? 0) === 403) && (($deniedWrite['_meta']['required_scope'] ?? '') === 'developer:module:write'), 'Un scope de lectura no permite escribir y comunica el scope requerido.');
$origin = new ReflectionMethod($scopeResource, 'originIsAllowed');
$origin->setAccessible(true);
$previousHost = $_SERVER['HTTP_HOST'] ?? null;
$previousOrigin = $_SERVER['HTTP_ORIGIN'] ?? null;
$_SERVER['HTTP_HOST'] = 'tenant.example.test';
$_SERVER['HTTP_ORIGIN'] = 'https://evil.example.test';
$assert($origin->invoke($scopeResource) === false, 'El recurso MCP rechaza un Origin cruzado.');
if ($previousHost === null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST'] = $previousHost;
if ($previousOrigin === null) unset($_SERVER['HTTP_ORIGIN']); else $_SERVER['HTTP_ORIGIN'] = $previousOrigin;

$index = (string) file_get_contents(dirname(__DIR__) . '/api/index.php');
$openApi = json_decode((string) file_get_contents(dirname(__DIR__) . '/api/developer-openapi.json'), true);
$assert(str_contains($index, "'/mcp/developer'") && str_contains($index, 'McpDeveloperResource'), 'El runtime registra la frontera MCP de desarrollo separada.');
$assert(is_array($openApi) && isset($openApi['paths']['/mcp/developer']['get'], $openApi['paths']['/mcp/developer']['post']), 'OpenAPI documenta ambos métodos de la frontera MCP de desarrollo.');
$assert(($openApi['components']['schemas']['McpJsonRpcRequest']['required'] ?? null) === ['jsonrpc', 'method'] && (($openApi['paths']['/mcp/developer']['post']['responses']['202']['description'] ?? '') !== ''), 'OpenAPI admite notificaciones MCP sin id y documenta su acuse 202.');
/*
 * LAS INSTRUCCIONES COPIABLES NO MANDAN A UN ARCHIVO QUE LA GENERACION BORRA.
 * Son lo que un piloto pega en su configuracion, asi que una ruta de memoria
 * ahi vale lo mismo que una mentira en el contrato: el agente la sigue y no
 * encuentra nada. Se comprueba contra `workspace_files_removed` de cada receta
 * generable, que es quien sabe que piezas desaparecen.
 */
$instructionsContract = (new App\Modulos\Developer\PublicContractCatalog())->find('module.agent.instructions');
$instructionFiles = (array) ($instructionsContract['definition']['files'] ?? []);
$assert($instructionFiles !== [], 'El contrato publica los archivos de instrucciones copiables.');
$retiradas = [];
foreach (App\Modulos\Developer\ModuleSpecNormalizer::GENERATED_PROFILES as $generatedProfile) {
    foreach ((new App\Modulos\Developer\ModuleRecipeResolver())->resolve($generatedProfile)['workspace_files_removed'] ?? [] as $removed) {
        $retiradas[str_replace('{slug}', '', (string) $removed)] = true;
    }
}
foreach ($instructionFiles as $instructionFile) {
    $contenido = (string) ($instructionFile['content'] ?? '');
    $nombre = (string) ($instructionFile['filename'] ?? '?');
    foreach (array_keys($retiradas) as $rutaRetirada) {
        if ($rutaRetirada === '' || !str_contains($contenido, $rutaRetirada)) {
            continue;
        }
        // Nombrarla es legítimo SÓLO si el mismo archivo nombra también la
        // pieza equivalente del árbol generado: así el agente sabe cuál de las
        // dos va a encontrarse. Si sólo aparece la retirada, la instrucción
        // manda a un archivo que no existe.
        $assert(
            str_contains($contenido, 'views/items.php'),
            "{$nombre} nombra {$rutaRetirada}, que la generacion retira, sin nombrar la pieza equivalente del arbol generado."
        );
    }
    $assert(
        str_contains($contenido, 'module_spec') && str_contains($contenido, 'generated_workspace'),
        "{$nombre} explica cuando scaffold_module genera el arbol desde module_spec."
    );
}

$validationSchema = $openApi['components']['schemas']['ValidateModuleResult']['properties']['validation'] ?? [];
$validationIssueSchema = $openApi['components']['schemas']['ModuleValidationIssue'] ?? [];
$assert(in_array('issues', $validationSchema['required'] ?? [], true) && (($validationSchema['properties']['issues']['items']['$ref'] ?? '') === '#/components/schemas/ModuleValidationIssue') && (($validationIssueSchema['properties']['severity']['enum'] ?? []) === ['error', 'warning']), 'OpenAPI tipa los issues semánticos de validate_module para que el agente pueda corregirlos sin interpretar texto libre.');
$assert(
    in_array('levels', $validationSchema['required'] ?? [], true)
        && (($validationSchema['properties']['levels']['additionalProperties']['properties']['status']['enum'] ?? []) === ['passed', 'failed', 'not_run']),
    'OpenAPI publica el desglose por nivel de validate_module con sus tres estados: un agente tiene que poder leer not_run y no confundirlo con passed.'
);
$assert(
    in_array('level', $validationIssueSchema['required'] ?? [], true)
        && in_array('fix', $validationIssueSchema['required'] ?? [], true)
        && (($validationIssueSchema['properties']['level']['enum'] ?? []) === App\Modulos\Developer\ModuleValidationService::LEVELS),
    'Cada issue publica su nivel -del catalogo del servicio- y su correccion sugerida, separada de la expectativa.'
);
$schemaNames = ['get_mcp_auth_context' => 'GetMcpAuthContextArguments', 'get_platform_context' => 'GetPlatformContextArguments', 'get_contract_changes' => 'GetContractChangesArguments', 'list_contracts' => 'ListContractsArguments', 'get_contract_definition' => 'GetContractDefinitionArguments', 'get_package_policy' => 'GetPackagePolicyArguments', 'resolve_module_recipe' => 'ResolveModuleRecipeArguments', 'list_modules' => 'ListModulesArguments', 'get_module' => 'GetModuleArguments', 'read_module_file' => 'ReadModuleFileArguments', 'scaffold_module' => 'ScaffoldModuleArguments', 'write_module_file' => 'WriteModuleFileArguments', 'apply_module_changes' => 'ApplyModuleChangesArguments', 'delete_draft_module' => 'DeleteDraftModuleArguments', 'preflight_module_install' => 'PreflightModuleInstallArguments', 'get_module_state' => 'GetModuleStateArguments', 'get_module_diagnostics' => 'GetModuleDiagnosticsArguments', 'validate_module' => 'ValidateModuleArguments', 'attest_module_package' => 'AttestModulePackageArguments'];
$documentedTools = is_array($openApi['x-mcp-tools'] ?? null) ? $openApi['x-mcp-tools'] : [];
$documentedByName = [];
foreach ($documentedTools as $tool) {
    if (is_array($tool) && is_string($tool['name'] ?? null)) $documentedByName[$tool['name']] = $tool;
}
$allRuntimeTools = McpDeveloperResource::toolDefinitions(['scopes' => ['developer:contracts:read', 'developer:module:read', 'developer:module:scaffold', 'developer:module:write', 'developer:module:batch', 'developer:module:delete-draft', 'developer:module:preflight', 'developer:module:state', 'developer:module:diagnostics', 'developer:module:validate', 'developer:module:package']]);
foreach ($schemaNames as $toolName => $schemaName) {
    $runtimeTool = array_values(array_filter($allRuntimeTools, static fn(array $tool): bool => ($tool['name'] ?? '') === $toolName))[0] ?? null;
    $documentedSchema = $openApi['components']['schemas'][$schemaName] ?? null;
    $assert(is_array($runtimeTool) && $documentedSchema === ($runtimeTool['inputSchema'] ?? null) && isset($documentedByName[$toolName]['result_schema']), 'OpenAPI publica el schema runtime y resultado de ' . $toolName . '.');
}

if (in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
    $root = sys_get_temp_dir() . '/nex_mcp_endpoint_' . bin2hex(random_bytes(6));
    mkdir($root, 0775, true);
    putenv('MODULES_CUSTOM_PATH=' . $root);
    $_ENV['MODULES_CUSTOM_PATH'] = $root;
    $_SERVER['MODULES_CUSTOM_PATH'] = $root;
    $resource = new McpDeveloperResource(new \PDO('sqlite::memory:'), ['id' => 1, 'scopes' => ['developer:module:read', 'developer:module:scaffold', 'developer:module:write', 'developer:module:batch', 'developer:module:preflight', 'developer:module:validate']]);
    $call = new ReflectionMethod($resource, 'callTool');
    $call->setAccessible(true);
    $scaffold = $call->invoke($resource, ['name' => 'scaffold_module', 'arguments' => ['slug' => 'endpoint_demo', 'name' => 'Endpoint demo']]);
    $scaffoldPayload = json_decode((string) ($scaffold['content'][0]['text'] ?? ''), true);
    $assert(($scaffold['isError'] ?? true) === false && ($scaffoldPayload['module']['slug'] ?? '') === 'endpoint_demo' && preg_match('/^[a-f0-9]{64}$/', (string) ($scaffoldPayload['contract_fingerprint'] ?? '')) === 1 && (($scaffoldPayload['next_actions'][0]['tool'] ?? '') === 'get_module'), 'scaffold_module escribe sólo en MODULES_CUSTOM_PATH y devuelve la revisión y pasos de continuación guardados.');
    $module = $call->invoke($resource, ['name' => 'get_module', 'arguments' => ['slug' => 'endpoint_demo']]);
    $modulePayload = json_decode((string) ($module['content'][0]['text'] ?? ''), true);
    $assert(($module['isError'] ?? true) === false && ($modulePayload['module']['manifest']['slug'] ?? '') === 'endpoint_demo', 'get_module permite revisar el scaffold y su manifiesto antes de editarlo.');
    $write = $call->invoke($resource, ['name' => 'write_module_file', 'arguments' => ['slug' => 'endpoint_demo', 'path' => 'views/endpoint.php', 'content' => "<?php\n"]]);
    $writePayload = json_decode((string) ($write['content'][0]['text'] ?? ''), true);
    $assert(($write['isError'] ?? true) === false && ($writePayload['file']['path'] ?? '') === 'views/endpoint.php', 'write_module_file devuelve ruta relativa y no filtra la ruta del host.');
    $endpointHash = (string) ($writePayload['file']['sha256'] ?? '');
    $batchPreview = $call->invoke($resource, ['name' => 'apply_module_changes', 'arguments' => ['slug' => 'endpoint_demo', 'dry_run' => true, 'changes' => [['op' => 'update', 'path' => 'views/endpoint.php', 'content' => "<?php\n// batch\n", 'expected_sha256' => $endpointHash]]]]);
    $batchPreviewPayload = json_decode((string) ($batchPreview['content'][0]['text'] ?? ''), true);
    $assert(($batchPreview['isError'] ?? true) === false && (($batchPreviewPayload['workspace_changes']['dry_run'] ?? false) === true) && (($batchPreviewPayload['workspace_changes']['changed'] ?? true) === false), 'apply_module_changes previsualiza un lote sin publicar cambios.');
    $batchApplied = $call->invoke($resource, ['name' => 'apply_module_changes', 'arguments' => ['slug' => 'endpoint_demo', 'dry_run' => false, 'changes' => [['op' => 'update', 'path' => 'views/endpoint.php', 'content' => "<?php\n// batch\n", 'expected_sha256' => $endpointHash]]]]);
    $batchAppliedPayload = json_decode((string) ($batchApplied['content'][0]['text'] ?? ''), true);
    $assert(($batchApplied['isError'] ?? true) === false && (($batchAppliedPayload['workspace_changes']['changed'] ?? false) === true), 'apply_module_changes publica un lote sólo con scope explícito y conserva el siguiente validate_module.');
    $validate = $call->invoke($resource, ['name' => 'validate_module', 'arguments' => ['slug' => 'endpoint_demo']]);
    $validatePayload = json_decode((string) ($validate['content'][0]['text'] ?? ''), true);
    $assert(($validate['isError'] ?? true) === false && ($validatePayload['validation']['valid'] ?? false) === true && (($validatePayload['next_actions'][0]['action'] ?? '') === 'manual_module_installation') && preg_match('/^[a-f0-9]{64}$/', (string) ($validatePayload['contract_fingerprint'] ?? '')) === 1, 'validate_module compone el validador canónico, conserva instalación manual y publica el checkpoint de revisión.');
    $preflight = $call->invoke($resource, ['name' => 'preflight_module_install', 'arguments' => ['slug' => 'endpoint_demo']]);
    $preflightPayload = json_decode((string) ($preflight['content'][0]['text'] ?? ''), true);
    $assert(($preflight['isError'] ?? true) === false && ($preflightPayload['preflight']['installable'] ?? false) === true && (($preflightPayload['preflight']['checks']['sqlite']['status'] ?? '') === 'passed') && (($preflightPayload['next_actions'][0]['action'] ?? '') === 'manual_module_installation'), 'preflight_module_install revisa SQL aislado y mantiene la instalación manual como único paso posterior.');
    $generated = $call->invoke($resource, ['name' => 'scaffold_module', 'arguments' => ['slug' => 'endpoint_spec', 'name' => 'Endpoint spec', 'profile' => 'staff_crud', 'module_spec' => ['version' => 1, 'profile' => 'staff_crud', 'entity' => ['singular' => 'Parte', 'plural' => 'Partes', 'fields' => [['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'required' => true], ['key' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['abierto', 'cerrado']]]]]]]);
    $generatedPayload = json_decode((string) ($generated['content'][0]['text'] ?? ''), true);
    $generatedModule = $call->invoke($resource, ['name' => 'get_module', 'arguments' => ['slug' => 'endpoint_spec']]);
    $generatedModulePayload = json_decode((string) ($generatedModule['content'][0]['text'] ?? ''), true);
    $assert(($generated['isError'] ?? true) === false && in_array('views/items.php', $generatedPayload['module']['files'] ?? [], true) && (($generatedModulePayload['module']['manifest']['actions'][0]['id'] ?? '') === 'create_item'), 'scaffold_module acepta profile/module_spec staff y genera el árbol coordinado, no sólo un manifest aislado.');
    $cleanup = static function (string $directory) use (&$cleanup): void { foreach (scandir($directory) ?: [] as $entry) { if ($entry === '.' || $entry === '..') continue; $path = $directory . DIRECTORY_SEPARATOR . $entry; is_dir($path) && !is_link($path) ? $cleanup($path) : @unlink($path); } @rmdir($directory); };
    $cleanup($root);
    putenv('MODULES_CUSTOM_PATH');
    unset($_ENV['MODULES_CUSTOM_PATH'], $_SERVER['MODULES_CUSTOM_PATH']);
} else {
    echo '[SKIP] Sin SQLite para el recorrido MCP de escritura.' . PHP_EOL;
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "mcp_developer_contract_test: OK\n";
