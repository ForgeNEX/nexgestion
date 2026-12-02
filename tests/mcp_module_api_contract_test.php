<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/api/resources/McpResource.php';

use App\Api\Resources\McpResource;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$name = McpResource::toolName('example_module', 'list_records');
$assert($name === 'module--example_module--list_records', 'MCP conserva una correspondencia estable con module_api.');
$assert(McpResource::parseToolName($name) === ['slug' => 'example_module', 'operation' => 'list_records'], 'MCP resuelve solo nombres de herramientas modulares válidos.');
$assert(McpResource::parseToolName('module--example_module--bad-name') === null, 'MCP rechaza nombres fuera del contrato module_api.');
$schema = McpResource::inputSchema(['required' => ['record_id'], 'properties' => ['record_id' => ['type' => 'integer', 'minimum' => 1], 'label' => ['type' => 'string', 'max_length' => 20]]]);
$assert(($schema['additionalProperties'] ?? true) === false && ($schema['properties']['record_id']['minimum'] ?? null) === 1 && ($schema['properties']['label']['maxLength'] ?? null) === 20, 'MCP deriva el schema de entrada declarado sin abrir campos adicionales.');
$assert(McpResource::isJsonContentType('application/json; charset=utf-8') && !McpResource::isJsonContentType('text/plain'), 'MCP exige JSON como content type del transporte.');
$assert(McpResource::acceptsMediaType('application/json, text/event-stream', 'application/json') && McpResource::acceptsMediaType('application/json, text/event-stream', 'text/event-stream') && !McpResource::acceptsMediaType('application/json', 'text/event-stream'), 'MCP exige que el cliente anuncie ambos formatos Streamable HTTP.');
$assert(McpResource::originMatchesHost('', 'crm.example.test', 'https') && McpResource::originMatchesHost('https://crm.example.test', 'crm.example.test', 'https') && !McpResource::originMatchesHost('https://evil.example.test', 'crm.example.test', 'https'), 'MCP permite clientes sin Origin y rechaza orígenes cruzados.');

$apiIndex = (string) file_get_contents(dirname(__DIR__) . '/api/index.php');
$openApi = json_decode((string) file_get_contents(dirname(__DIR__) . '/api/agent-openapi.json'), true);
$externalOpenApi = json_decode((string) file_get_contents(dirname(__DIR__) . '/api/external-openapi.json'), true);
$assert(str_contains($apiIndex, "'/mcp'") && str_contains($apiIndex, 'McpResource'), 'La frontera MCP debe registrarse en la API.');
$assert(is_array($openApi) && isset($openApi['paths']['/mcp']['get'], $openApi['paths']['/mcp']['post']), 'OpenAPI agentic debe anunciar ambos canales MCP.');
$assert(is_array($externalOpenApi) && isset($externalOpenApi['paths']['/mcp']['get'], $externalOpenApi['paths']['/mcp']['post']), 'El contrato externo debe declarar ambos métodos MCP del runtime.');
$mcpSource = (string) file_get_contents(dirname(__DIR__) . '/api/resources/McpResource.php');
$assert(str_contains($mcpSource, 'HTTP_MCP_PROTOCOL_VERSION') && str_contains($mcpSource, 'MAX_REQUEST_BYTES') && str_contains($mcpSource, 'originIsAllowed') && str_contains($mcpSource, 'respond(self::error(null, -32700, \'Parse error\'), 400, 400)'), 'MCP valida versión, tamaño, origen y errores HTTP en la frontera.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_module_api_contract_test: OK\n";
