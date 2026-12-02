<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/Developer/McpClientCatalog.php';

use App\Modulos\Developer\McpClientCatalog;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$clients = McpClientCatalog::all('https://tenant.example.test/crm/api/v1/mcp/developer');
$byId = [];
foreach ($clients as $client) {
    $byId[$client['id']] = $client;
}
$assert(array_keys($byId) === ['codex', 'claude-code', 'vscode'], 'El catálogo sólo publica los tres pilotos MCP priorizados con ids estables.');
foreach ($clients as $client) {
    $serialized = json_encode($client, JSON_UNESCAPED_SLASHES) ?: '';
    $assert(str_contains($serialized, 'https://tenant.example.test/crm/api/v1/mcp/developer'), 'Cada configuración usa el endpoint MCP del tenant.');
    $assert(
        str_contains($serialized, McpClientCatalog::TOKEN_PLACEHOLDER)
        || str_contains($serialized, 'bearer_token_env_var')
        || str_contains($serialized, '${input:nexgestion-mcp-token}'),
        'Las plantillas persistentes usan MCP_TOKEN o el input secreto del cliente, nunca una key real.'
    );
    $assert(($client['support'] ?? '') === 'pilot', 'Cada entrada visible se marca como piloto MCP priorizado.');
}
$assert(str_contains((string) ($byId['codex']['install'] ?? ''), '--bearer-token-env-var MCP_TOKEN'), 'Codex recibe el token desde variable de entorno.');
$assert(str_contains((string) ($byId['claude-code']['install'] ?? ''), 'claude mcp add --transport http'), 'Claude Code recibe el comando HTTP compatible.');
$vscodeConfig = json_decode((string) ($byId['vscode']['config'] ?? ''), true);
$assert(is_array($vscodeConfig) && (($vscodeConfig['servers'][McpClientCatalog::SERVER_NAME]['headers']['Authorization'] ?? '') === 'Bearer ${input:nexgestion-mcp-token}'), 'VS Code usa su input seguro para el header Bearer.');
$assert(($vscodeConfig['inputs'][0]['password'] ?? false) === true, 'VS Code marca el input de la key como secreto.');
$assert(McpClientCatalog::unverifiedClients() === ['Antigravity (agy)', 'Kimi', 'DeepSeek', 'Grok'], 'Los clientes no verificados se declaran sin publicar snippets no certificados.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_client_catalog_test: OK\n";
