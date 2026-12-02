<?php
declare(strict_types=1);

$index = (string) file_get_contents(dirname(__DIR__) . '/api/index.php');
$resource = (string) file_get_contents(dirname(__DIR__) . '/api/resources/McpDeveloperResource.php');
$activation = (string) file_get_contents(dirname(__DIR__) . '/src/Modulos/Developer/ModuleActivationService.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$ratePosition = strpos($index, 'new RateLimit');
$resourcePosition = strpos($index, 'new McpDeveloperResource');
$authPosition = strpos($index, 'Auth::resolve($pdo)');
$assert($authPosition !== false && $ratePosition !== false && $resourcePosition !== false && $authPosition < $ratePosition && $ratePosition < $resourcePosition, 'La autenticación y la cuota API se aplican antes del recurso MCP de desarrollo.');
$assert(str_contains($resource, "['scaffold_module', 'write_module_file', 'apply_module_changes', 'delete_draft_module', 'validate_module', 'attest_module_package']") && str_contains($resource, 'Idempotency::begin'), 'Todas las tools MCP mutables participan en idempotencia.');
$assert(str_contains($resource, 'configuredRoot') && str_contains($resource, 'MODULES_CUSTOM_PATH no está configurado') && !str_contains($resource, "app_env('MODULES_CUSTOM_PATH', 'modules')"), 'El workspace MCP exige modules_custom y no tiene fallback al core.');
$assert(str_contains($activation, '$this->validator->validate($slug)') && str_contains($activation, 'esGrupoAdministrativo($groupId)'), 'La activación interna conserva validación y un propietario administrador.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_developer_security_contract_test: OK\n";
