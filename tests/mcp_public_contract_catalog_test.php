<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/Developer/McpPublicContract.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/PublicContractCatalog.php';

use App\Modulos\Developer\PublicContractCatalog;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$catalog = new PublicContractCatalog();
$contracts = $catalog->all();
$ids = array_column($contracts, 'id');

$assert($ids === ['module.agent-runtime', 'module.agent.instructions', 'module.assets', 'module.communications', 'module.core-capabilities', 'module.data', 'module.example.basic', 'module.example.crud', 'module.example.module-api', 'module.hooks', 'module.manifest', 'module.module-api', 'module.packaging', 'module.relations', 'module.rules', 'module.runtime', 'module.spec', 'module.ui', 'module.workflow'], 'El catálogo descubre únicamente los contratos públicos anotados y los ordena de forma estable.');
$manifest = $catalog->find('module.manifest');
$assert(is_array($manifest) && ($manifest['definition']['properties']['slug']['pattern'] ?? null) === '^[a-z0-9_]+$', 'El manifiesto público conserva su schema de slug.');
$assert(is_array($manifest) && in_array('install_sql_mysql', $manifest['definition']['required'] ?? [], true) && in_array('install_sql_sqlite', $manifest['definition']['required'] ?? [], true), 'El manifiesto público obliga a conservar scripts de instalación para ambos drivers.');
$assert(($catalog->find('module.example.basic')['resource_uri'] ?? null) === 'crm://developer/examples/basic-module', 'Un ejemplo anotado aparece automáticamente como recurso MCP público.');
$assert(($catalog->find('module.rules')['definition']['workflow'][5] ?? null) === 'open_modules_session', 'Las reglas públicas delegan instalación y activación a la sesión de Módulos.');
$assert(($catalog->find('module.agent.instructions')['resource_uri'] ?? null) === 'crm://developer/instructions/module-agents', 'Las instrucciones copiables de agente aparecen como resource MCP público.');
$assert(($catalog->find('module.workflow')['resource_uri'] ?? null) === 'crm://developer/workflows/module-development', 'El flujo público de desarrollo aparece como resource MCP.');
$moduleSpec = $catalog->find('module.spec')['definition'] ?? [];
$assert(($catalog->find('module.spec')['resource_uri'] ?? null) === 'crm://developer/contracts/module.spec' && (($moduleSpec['properties']['profile']['enum'][0] ?? '') === 'staff_crud') && in_array('hybrid_custom', $moduleSpec['properties']['profile']['enum'] ?? [], true), 'module.spec publica los perfiles generativos versionados sin exponer el generador interno.');
$assert(($catalog->find('module.module-api')['definition']['properties']['operations']['type'] ?? null) === 'array', 'El contrato module_api publica sus operaciones declarables.');
$moduleData = $catalog->find('module.data')['definition'] ?? [];
$assert(($catalog->find('module.data')['resource_uri'] ?? null) === 'crm://developer/contracts/module.data' && in_array('actions/_guard.php', $moduleData['reference']['required_workspace_files'] ?? [], true) && in_array('persistencia', $moduleData['reference']['coverage'] ?? [], true), 'El contrato de datos publica el CRUD canónico sin exponer tablas core.');
$assert(($moduleData['runtime_context']['staff_view']['database'] ?? null) === '$pdo es una instancia PDO del tenant ya disponible al incluir una vista declarada.' && str_contains((string) ($moduleData['runtime_context']['library']['rule'] ?? ''), 'PDO como parámetro tipado'), 'El contrato de datos publica el PDO real del router sin inventar un conector alternativo.');
$manifestSchema = $catalog->find('module.manifest')['definition']['properties'] ?? [];
$assert(($manifestSchema['actions']['items']['properties']['permission']['pattern'] ?? null) === '^[a-z0-9_]+\\.[a-z0-9_]+$' && in_array('file', $manifestSchema['mounts']['items']['required'] ?? [], true), 'El manifiesto publica el schema ejecutable de acciones y mounts.');
$moduleApiSchema = $catalog->find('module.module-api')['definition']['properties'] ?? [];
$assert(($moduleApiSchema['scopes']['items']['required'] ?? null) === ['id', 'title'] && ($moduleApiSchema['operations']['items']['properties']['risk']['enum'] ?? null) === ['low', 'high'], 'module_api publica scopes y operaciones con sus reglas reales.');
$example = $catalog->find('module.example.basic')['definition'] ?? [];
$assert(isset($example['manifest']['install_sql_mysql'], $example['manifest']['install_sql_sqlite'], $example['files']['mounts/sidebar_link.php']) && str_contains((string) $example['files']['mounts/sidebar_link.php'], 'hx-get='), 'El ejemplo básico es instalable y demuestra un sidebar navegable.');
$crudExample = $catalog->find('module.example.crud')['definition'] ?? [];
$assert(($catalog->find('module.example.crud')['resource_uri'] ?? null) === 'crm://developer/examples/crud-module' && ($crudExample['required_scope'] ?? null) === 'developer:module:read' && isset($crudExample['workspace_files']['views/servicios.php']) && in_array('crm://developer/guides/ui-stack', $crudExample['required_resources'] ?? [], true), 'La receta CRUD dirige al workspace scaffolded y a la guía UI pública.');
$moduleApiExample = $catalog->find('module.example.module-api')['definition'] ?? [];
$moduleApiExampleDeclaration = $moduleApiExample['manifest_fragment']['module_api'] ?? [];
$assert(($catalog->find('module.example.module-api')['resource_uri'] ?? null) === 'crm://developer/examples/module-api' && ($moduleApiExampleDeclaration['operations'][0]['scope'] ?? null) === 'module:mi_modulo:status:read' && isset($moduleApiExample['files']['api/provider.php']), 'El ejemplo opcional module_api publica scope, operación y proveedor canónicos.');
$assert(($catalog->find('module.packaging')['resource_uri'] ?? null) === 'crm://developer/contracts/module.packaging', 'El contrato de paquete local firmado aparece como resource MCP.');
$relations = $catalog->find('module.relations')['definition'] ?? [];
$assert(($catalog->find('module.relations')['resource_uri'] ?? null) === 'crm://developer/contracts/module.relations' && (($relations['targets']['client']['permission'] ?? '') === 'crm_core:clientes.ver') && (($relations['ui']['primitive'] ?? '') === 'CoreEntitySelect'), 'El contrato de relaciones publica únicamente los targets CRM, permiso y primitive revisados.');
$capabilities = $catalog->find('module.core-capabilities')['definition'] ?? [];
$assert(($catalog->find('module.core-capabilities')['resource_uri'] ?? null) === 'crm://developer/contracts/module.core-capabilities' && in_array('file', $capabilities['custom_fields']['field_types'] ?? [], true) && (($capabilities['calendar']['extension_point'] ?? '') === 'calendar.providers') && (($capabilities['notifications']['types'][2] ?? '') === 'warning'), 'Las capacidades core publican campos, calendario y notificaciones sin exponer internals.');
$assert(in_array('db/migrations/mysql/*.sql', $capabilities['migrations']['update_directories'] ?? [], true) && in_array('depends_on', $capabilities['dependencies']['manifest_keys'] ?? [], true), 'Las capacidades core publican migraciones y dependencias reales para evitar contratos inventados.');
$communications = $catalog->find('module.communications')['definition'] ?? [];
$assert(($catalog->find('module.communications')['resource_uri'] ?? null) === 'crm://developer/contracts/module.communications' && str_contains((string) ($communications['outbound']['rendering_api'] ?? ''), 'system_mail_render') && in_array('core_notif_push_users(...)', $communications['staff_notifications']['preferred'] ?? [], true), 'El contrato de comunicaciones dirige a los canales comunes sin filtrar transportes ni credenciales.');
$assets = $catalog->find('module.assets')['definition']['assets'] ?? [];
$byAssetId = [];
foreach ($assets as $asset) if (is_array($asset)) $byAssetId[$asset['id'] ?? ''] = $asset;
$assert(($byAssetId['fullcalendar']['loader_key'] ?? null) === 'fullCalendar' && ($byAssetId['editorjs']['api'] ?? null) === 'CoreRichEditor', 'El catálogo de activos publica el nombre de loader y el wrapper canónico.');
$assert(($byAssetId['virtual-select']['availability'] ?? null) === 'unavailable' && ($byAssetId['retejs']['availability'] ?? null) === 'unavailable', 'El catálogo distingue librerías no expuestas de los assets públicos.');
$assert(($byAssetId['echarts']['input']['loader_key'] ?? null) === 'echarts' && str_contains((string) ($byAssetId['echarts']['example']['before_use'] ?? ''), 'CRMAssetLoader.load') && (($byAssetId['editorjs']['version'] ?? 0) === 1) && isset($byAssetId['editorjs']['lifecycle'], $byAssetId['editorjs']['idempotency'], $byAssetId['editorjs']['error_policy'], $byAssetId['editorjs']['incompatibilities']), 'Cada asset público publica entrada, ejemplo, versión y política de ciclo de vida para agentes.');
$assert(($byAssetId['canvas-confetti']['loader_key'] ?? null) === 'confetti' && (($byAssetId['canvas-confetti']['api'] ?? '') === 'CoreConfetti'), 'canvas-confetti se publica como asset local mediante CoreConfetti, igual que su loader real.');
$ui = $catalog->find('module.ui')['definition'] ?? [];
$uiPrimitives = [];
foreach ((array) ($ui['primitive_catalog'] ?? []) as $primitive) if (is_array($primitive)) $uiPrimitives[$primitive['id'] ?? ''] = $primitive;
$assert(isset($uiPrimitives['CoreList'], $uiPrimitives['CoreForm'], $uiPrimitives['CoreAction'], $uiPrimitives['CoreSelect'], $uiPrimitives['CoreEntitySelect'], $uiPrimitives['CorePines']) && (($uiPrimitives['CoreEntitySelect']['input']['targets'][0] ?? '') === 'client') && in_array('crm://developer/contracts/module.relations', $uiPrimitives['CoreEntitySelect']['required_resources'] ?? [], true), 'module.ui publica fichas completas para las primitives de lista, formulario, select y relación CRM.');
$assert(($uiPrimitives['CoreConfetti']['required_asset'] ?? '') === 'canvas-confetti' && (($uiPrimitives['CoreForm']['example']['include'] ?? '') === 'views/partials/core_form_field.php') && (($uiPrimitives['CoreAction']['kind'] ?? '') === 'server_partial'), 'Las primitives asset-backed y server-side conservan su activo o partial canónico.');
$hooks = $catalog->find('module.hooks')['definition'] ?? [];
$mounts = [];
foreach ((array) ($hooks['mounts'] ?? []) as $mount) if (is_array($mount)) $mounts[$mount['id'] ?? ''] = $mount;
$assert(in_array('module_mount_client_id', $mounts['client.profile.panels']['context_variables'] ?? [], true) && in_array('module_mount_prospect_id', $mounts['prospect.profile.panels']['context_variables'] ?? [], true), 'Los mounts de cliente y prospecto publican su contexto real para agentes externos.');
$assert(($mounts['client.profile.panels']['output']['type'] ?? '') === 'fragment_html' && str_contains((string) ($mounts['client.profile.panels']['permission'] ?? ''), 'manifest.permission') && (($mounts['client.profile.panels']['version'] ?? 0) === 1) && isset($mounts['client.profile.panels']['lifecycle'], $mounts['client.profile.panels']['idempotency'], $mounts['client.profile.panels']['error_policy'], $mounts['client.profile.panels']['example']), 'Cada mount público declara entrada, permiso, ciclo, error y ejemplo sin exponer su implementación.');
$assert($catalog->find('core.internal') === null, 'Un identificador interno no se publica por inferencia.');
$serialized = json_encode($contracts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$assert(!str_contains((string) $serialized, '/workspace/') && !str_contains((string) $serialized, 'src/Modulos/Developer/Contracts'), 'El catálogo no filtra rutas ni clases internas.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "mcp_public_contract_catalog_test: OK\n";
