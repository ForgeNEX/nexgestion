<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/GestorModulos.php';
require_once dirname(__DIR__) . '/src/Modulos/RemoteModuleProvider.php';
require_once dirname(__DIR__) . '/src/Modulos/ModuleApiRegistry.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/McpPublicContract.php';
require_once dirname(__DIR__) . '/src/Modulos/Developer/PublicContractCatalog.php';

use App\Modulos\ModuleApiRegistry;
use App\Modulos\RemoteModuleProvider;
use App\Modulos\Developer\PublicContractCatalog;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$valid = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'scopes' => [['id' => 'module:example_module:records:read', 'title' => 'Example — lectura']],
    'operations' => [[
        'id' => 'list_records', 'method' => 'GET', 'scope' => 'module:example_module:records:read',
        'risk' => 'low', 'input' => ['required' => [], 'properties' => ['limit']],
    ]],
    'webhooks' => [['id' => 'provider_events', 'direction' => 'inbound', 'event' => 'record.updated', 'authentication' => 'hmac_sha256']],
]);
$assert($valid['valid'], 'El contrato module_api válido debe normalizarse.');
$assert($valid['operations'][0]['scope'] === 'module:example_module:records:read', 'La operación conserva su scope modular.');
$assert(($valid['operations'][0]['input']['properties']['limit']['type'] ?? null) === 'any', 'La forma compacta de properties debe seguir siendo compatible.');
$assert(str_contains((string) file_get_contents(dirname(__DIR__) . '/src/Modulos/ModuleApiRegistry.php'), 'AgentScopeResolver::hasScope'), 'El descubrimiento modular respeta la semántica común de scopes.');

$publicExample = (new PublicContractCatalog())->find('module.example.module-api')['definition'] ?? [];
$publicDeclaration = $publicExample['manifest_fragment']['module_api'] ?? [];
$normalPublicExample = ModuleApiRegistry::normalizeDeclaration('mi_modulo', is_array($publicDeclaration) ? $publicDeclaration : []);
$assert($normalPublicExample['valid'] && ($normalPublicExample['operations'][0]['id'] ?? '') === 'get_status', 'El ejemplo module_api publicado por MCP se normaliza con el runtime real.');

$typed = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'scopes' => [['id' => 'module:example_module:records:write', 'title' => 'Example — escritura']],
    'operations' => [[
        'id' => 'create_record', 'method' => 'POST', 'scope' => 'module:example_module:records:write', 'risk' => 'low',
        'input' => ['required' => ['record_id', 'name'], 'properties' => [
            'record_id' => ['type' => 'integer', 'minimum' => 1],
            'name' => ['type' => 'string', 'min_length' => 2, 'max_length' => 10],
            'active' => ['type' => 'boolean'],
        ]],
    ]],
]);
$assert($typed['valid'], 'La forma tipada de properties debe normalizarse.');
$typedInput = $typed['operations'][0]['input'];
$assert(ModuleApiRegistry::validatePayload($typedInput, ['record_id' => 7, 'name' => 'Dehesa', 'active' => true]) === [], 'Un payload tipado válido debe aceptarse.');
$typedErrors = ModuleApiRegistry::validatePayload($typedInput, ['record_id' => 0, 'name' => 'x', 'extra' => 'no']);
$assert(count($typedErrors) === 3, 'El validador debe informar restricciones, campos obligatorios y campos no declarados.');
$providerSuccess = ModuleApiRegistry::normalizeProviderResult(['ok' => true, 'status' => 503, 'data' => []]);
$assert($providerSuccess['status'] === 200, 'Un proveedor no puede convertir un éxito en un 5xx que rompa la idempotencia.');
$providerFailure = ModuleApiRegistry::normalizeProviderResult(['ok' => false, 'status' => 200, 'data' => []]);
$assert($providerFailure['status'] === 502, 'Un fallo de proveedor con estado HTTP incoherente debe normalizarse.');
$providerMalformed = ModuleApiRegistry::normalizeProviderResult(['ok' => 'false', 'data' => []]);
$assert($providerMalformed['status'] === 502, 'El estado ok de proveedor debe ser booleano.');

$requiredUnknown = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'scopes' => [['id' => 'module:example_module:records:read', 'title' => 'Example — lectura']],
    'operations' => [[
        'id' => 'read_record', 'method' => 'GET', 'scope' => 'module:example_module:records:read', 'risk' => 'low',
        'input' => ['required' => ['missing'], 'properties' => ['record_id']],
    ]],
]);
$assert(!$requiredUnknown['valid'], 'Un campo obligatorio debe estar declarado en properties.');

$outboundWebhook = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'scopes' => [],
    'webhooks' => [['id' => 'record_exported', 'direction' => 'outbound', 'event' => 'module.example_module.record.exported', 'title' => 'Registro exportado']],
]);
$assert($outboundWebhook['valid'], 'Un webhook saliente debe declararse bajo el namespace del módulo.');
$badOutboundWebhook = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'scopes' => [],
    'webhooks' => [['id' => 'record_exported', 'direction' => 'outbound', 'event' => 'client.created']],
]);
$assert(!$badOutboundWebhook['valid'], 'Un módulo no puede publicar un evento webhook con namespace core.');

$remoteProvider = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'provider' => ['transport' => 'remote_http', 'timeout_seconds' => 8],
    'scopes' => [],
]);
$assert($remoteProvider['valid'] && ($remoteProvider['provider']['transport'] ?? '') === 'remote_http', 'Un proveedor remoto declarado debe normalizarse sin secretos.');
$invalidRemoteProvider = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'provider' => ['transport' => 'remote_http', 'timeout_seconds' => 31],
    'scopes' => [],
]);
$assert(!$invalidRemoteProvider['valid'], 'El timeout de proveedor remoto debe quedar acotado.');
$remoteConfiguration = (new RemoteModuleProvider([
    'MODULE_EXAMPLE_MODULE_RPC_URL' => 'https://rpc.example.test/v1/invoke',
    'MODULE_EXAMPLE_MODULE_RPC_SECRET' => 'rotation-secret',
    'MODULE_RPC_ALLOWED_HOSTS' => 'rpc.example.test',
]))->configurationFor('example_module', 8);
$assert($remoteConfiguration['valid'], 'La configuración remota debe exigir URL HTTPS, secreto y host permitido.');
$remoteDeniedHost = (new RemoteModuleProvider([
    'MODULE_EXAMPLE_MODULE_RPC_URL' => 'https://rpc.example.test/v1/invoke',
    'MODULE_EXAMPLE_MODULE_RPC_SECRET' => 'rotation-secret',
    'MODULE_RPC_ALLOWED_HOSTS' => 'other.example.test',
]))->configurationFor('example_module', 8);
$assert(!$remoteDeniedHost['valid'], 'Un host remoto fuera de allowlist debe rechazarse.');
$remoteInsecureUrl = (new RemoteModuleProvider([
    'MODULE_EXAMPLE_MODULE_RPC_URL' => 'http://rpc.example.test/v1/invoke',
    'MODULE_EXAMPLE_MODULE_RPC_SECRET' => 'rotation-secret',
    'MODULE_RPC_ALLOWED_HOSTS' => 'rpc.example.test',
]))->configurationFor('example_module', 8);
$assert(!$remoteInsecureUrl['valid'], 'Un proveedor remoto debe requerir HTTPS.');

$foreignScope = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'scopes' => [['id' => 'clients:read', 'title' => 'No permitido']],
]);
$assert(!$foreignScope['valid'], 'Un módulo no puede declarar scopes core.');

$unsafeCommand = ModuleApiRegistry::normalizeDeclaration('example_module', [
    'version' => 1,
    'scopes' => [['id' => 'module:example_module:records:write', 'title' => 'Example — escritura']],
    'operations' => [['id' => 'delete_record', 'method' => 'POST', 'scope' => 'module:example_module:records:write', 'risk' => 'high']],
]);
$assert(!$unsafeCommand['valid'], 'Una operación de riesgo alto exige confirmación.');

$agentResource = (string) file_get_contents(dirname(__DIR__) . '/api/resources/AgentResource.php');
$apiIndex = (string) file_get_contents(dirname(__DIR__) . '/api/index.php');
$agentOpenApi = json_decode((string) file_get_contents(dirname(__DIR__) . '/api/agent-openapi.json'), true);
$assert(str_contains($agentResource, 'moduleOperation'), 'AgentResource debe exponer el dispatcher modular.');
$assert(str_contains($agentResource, 'Idempotency-Key obligatoria'), 'Las mutaciones modulares exigen idempotencia.');
$assert(str_contains($apiIndex, '/agent/modules/{slug}/operations/{operation}'), 'La ruta modular canónica debe registrarse.');
$assert(is_array($agentOpenApi) && isset($agentOpenApi['paths']['/agent/modules/{slug}/operations/{operation}']), 'OpenAPI agentic debe documentar la ruta modular.');
$capabilitiesResource = (string) file_get_contents(dirname(__DIR__) . '/api/resources/CapabilitiesResource.php');
$assert(str_contains($capabilitiesResource, "'module_api_registry' => true"), 'Capabilities debe anunciar el registro module_api disponible.');
$webhooksResource = (string) file_get_contents(dirname(__DIR__) . '/api/resources/WebhooksResource.php');
$assert(str_contains($webhooksResource, 'outboundWebhookEvents'), 'Las suscripciones webhook deben incluir los eventos de módulos activos.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "module_api_contract_test: OK\n";
