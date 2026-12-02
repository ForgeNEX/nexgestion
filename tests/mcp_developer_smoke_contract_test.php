<?php
declare(strict_types=1);

$source = (string) file_get_contents(dirname(__DIR__) . '/scripts/mcp_developer_smoke.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$assert(str_contains($source, "'get_mcp_auth_context', 'get_platform_context', 'get_contract_changes', 'list_contracts', 'get_package_policy', 'get_contract_definition', 'resolve_module_recipe', 'list_modules', 'get_module', 'read_module_file', 'scaffold_module', 'write_module_file', 'apply_module_changes', 'delete_draft_module', 'preflight_module_install', 'get_module_state', 'get_module_diagnostics', 'validate_module', 'attest_module_package'") && str_contains($source, "\$tool('get_contract_changes', ['since_fingerprint'") && str_contains($source, "\$tool('get_platform_context', [], 'smoke-platform')"), 'El smoke exige contexto, cambios de compatibilidad, receta, estado, diagnósticos y desarrollo del runtime MCP.');
$assert(str_contains($source, "\$tool('preflight_module_install'") && str_contains($source, "\$tool('get_module_state'") && str_contains($source, "\$tool('get_module_diagnostics'") && str_contains($source, "crm://developer/devkit/module/v1"), 'El smoke verifica preflight, estado readonly, diagnósticos saneados y el devkit publicado.');
$assert(str_contains($source, "'method' => 'GET'") && str_contains($source, 'mcp developer connected'), 'El smoke verifica el stream SSE autenticado además del transporte Streamable HTTP.');
$assert(str_contains($source, 'MCP_DEVELOPER_SMOKE_TRACE_PATH') && str_contains($source, 'nexgestion-mcp-smoke-trace/v1') && str_contains($source, "'[redacted]'"), 'El smoke puede guardar una traza estructurada sin tokens, secretos ni contenido de módulo en claro.');
$assert(str_contains($source, "'2025-11-25'") && str_contains($source, "\$negotiatedProtocolVersion === '2025-06-18'"), 'El smoke reproduce un cliente MCP actual y exige la negociación de la revisión del servidor.');
foreach (['MCP_DEVELOPER_SMOKE_INVALID_TOKEN', 'MCP_DEVELOPER_SMOKE_REVOKED_TOKEN', 'MCP_DEVELOPER_SMOKE_RATE_LIMIT_TOKEN'] as $variable) {
    $assert(str_contains($source, $variable), "El smoke permite comprobar {$variable} sin mutar seguridad desde el script.");
}
$assert(str_contains($source, "'status'] === 401") && str_contains($source, 'in_array(429, $rateStatuses, true)'), 'El smoke comprueba rechazo Bearer y cuota real cuando el operador aporta tokens temporales.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_developer_smoke_contract_test: OK\n";
