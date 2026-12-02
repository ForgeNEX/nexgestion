<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

/**
 * Safe, tenant-neutral connection templates for MCP clients.
 *
 * The caller supplies an endpoint and, only during the one-time key reveal,
 * the generated token. Persisted templates always use MCP_TOKEN instead.
 */
final class McpClientCatalog
{
    public const SERVER_NAME = 'nexgestion-modules';
    public const TOKEN_PLACEHOLDER = '${MCP_TOKEN}';

    /**
     * Pilots whose Streamable HTTP configuration is maintained as part of the
     * public MCP contract. A client becomes certified only after a real tenant
     * connection has completed the acceptance flow documented in the guide.
     *
     * @return array<int, array<string, string>>
     */
    public static function all(string $endpoint, string $token = self::TOKEN_PLACEHOLDER): array
    {
        $endpoint = self::endpoint($endpoint);
        $token = trim($token) !== '' ? trim($token) : self::TOKEN_PLACEHOLDER;
        $bearer = 'Bearer ' . $token;
        $authorization = 'Authorization: ' . $bearer;
        $jsonConfig = static function (string $serverUrl, string $bearerToken): string {
            return json_encode([
                'mcpServers' => [self::SERVER_NAME => [
                    'url' => $serverUrl,
                    'headers' => ['Authorization' => $bearerToken],
                ]],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
        };

        return [
            [
                'id' => 'codex',
                'name' => 'Codex',
                'icon' => 'terminal-square',
                'kind' => 'command',
                'support' => 'pilot',
                'install' => 'codex mcp add ' . self::SERVER_NAME . ' --url ' . escapeshellarg($endpoint) . ' --bearer-token-env-var MCP_TOKEN',
                'config' => "[mcp_servers." . self::SERVER_NAME . "]\nurl = \"{$endpoint}\"\nbearer_token_env_var = \"MCP_TOKEN\"",
                'note' => 'Exporta MCP_TOKEN antes de iniciar Codex; el comando no escribe el secreto en config.toml.',
            ],
            [
                'id' => 'claude-code',
                'name' => 'Claude Code',
                'icon' => 'sparkles',
                'kind' => 'command',
                'support' => 'pilot',
                'install' => 'claude mcp add --transport http ' . self::SERVER_NAME . ' ' . escapeshellarg($endpoint) . ' --header ' . escapeshellarg($authorization),
                'config' => $jsonConfig($endpoint, $bearer),
                'note' => 'Ejecuta el comando en el proyecto del módulo y conserva MCP_TOKEN fuera del repositorio.',
            ],
            [
                'id' => 'vscode',
                'name' => 'VS Code',
                'icon' => 'braces',
                'kind' => 'config',
                'support' => 'pilot',
                'install' => '',
                'config' => json_encode([
                    'inputs' => [[
                        'type' => 'promptString',
                        'id' => 'nexgestion-mcp-token',
                        'description' => 'API key MCP del tenant',
                        'password' => true,
                    ]],
                    'servers' => [self::SERVER_NAME => [
                        'type' => 'http',
                        'url' => $endpoint,
                        'headers' => ['Authorization' => 'Bearer ${input:nexgestion-mcp-token}'],
                    ]],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}',
                'note' => 'Pega el JSON en .vscode/mcp.json; VS Code solicita la key de forma segura al conectar.',
            ],
        ];
    }

    /** @return array<int, string> */
    public static function unverifiedClients(): array
    {
        return ['Antigravity (agy)', 'Kimi', 'DeepSeek', 'Grok'];
    }

    private static function endpoint(string $endpoint): string
    {
        $endpoint = rtrim(trim($endpoint), '/');
        if ($endpoint === '' || filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
            throw new \InvalidArgumentException('El endpoint MCP debe ser una URL HTTPS o HTTP válida.');
        }
        return $endpoint;
    }
}
