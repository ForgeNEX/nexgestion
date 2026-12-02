<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/configuracion_api.php');
$catalog = (string) file_get_contents($root . '/src/Modulos/Developer/McpClientCatalog.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(str_contains($view, '$apiPublicScheme') && str_contains($view, "HTTP_X_FORWARDED_PROTO") && str_contains($view, '$mcpDeveloperEndpoint = $baseApiUrl . \'/mcp/developer\''), 'Configuración deriva el endpoint MCP HTTPS desde la base pública del tenant o su proxy.');
$assert(str_contains($view, 'McpClientCatalog::all($mcpDeveloperEndpoint)') && str_contains($view, 'McpClientCatalog::all($mcpDeveloperEndpoint, (string) $api_new_key)'), 'La UI usa la plantilla sin secreto y sólo compone una revelación temporal al crear una key.');
$assert(str_contains($view, 'data-api-section="mcp"') && str_contains($view, "{ key: 'mcp', label: 'Agentes MCP' }"), 'Configuración ofrece una sección MCP bajo la navegación de Conexión API.');
$assert(str_contains($view, 'data-mcp-copy-value') && str_contains($view, 'window.CorePines.copyText'), 'Los textos copiables reutilizan el runtime CorePines y no un clipboard local.');
$assert(str_contains($view, 'Copiar URL API') && str_contains($view, 'Copiar endpoint'), 'Configuración ofrece copia para la URL API y el endpoint MCP.');
$assert(str_contains($view, 'module.agent.instructions') && str_contains($view, 'crm://developer/instructions/module-agents'), 'La UI consume los archivos desde el resource público anotado.');
$assert(str_contains($view, 'McpClientCatalog::unverifiedClients()') && str_contains($view, 'Pilotos MCP priorizados') && str_contains($view, 'No se publican comandos ni configuraciones'), 'La UI limita los snippets a pilotos y no promete soporte para clientes no verificados.');
$assert(str_contains($catalog, 'TOKEN_PLACEHOLDER') && str_contains($catalog, "'\${MCP_TOKEN}'"), 'El catálogo mantiene MCP_TOKEN como marcador en configuraciones persistentes.');
$assert(!str_contains($catalog, 'crm_') && !str_contains($catalog, 'api_new_key'), 'El catálogo no contiene formato ni valor de una API key del tenant.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_developer_connection_ui_contract_test: OK\n";
