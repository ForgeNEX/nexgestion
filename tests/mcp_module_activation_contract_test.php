<?php
declare(strict_types=1);

$source = (string) file_get_contents(dirname(__DIR__) . '/src/Modulos/Developer/ModuleActivationService.php');
$resource = (string) file_get_contents(dirname(__DIR__) . '/api/resources/McpDeveloperResource.php');
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(str_contains($source, 'ModuleValidationService') && str_contains($source, '$this->validator->validate($slug)'), 'La activación interna valida siempre antes de cambiar estado.');
$assert(str_contains($source, 'instalarModulo($slug, true, $groupId)') && str_contains($source, 'alternarModulo($slug, $enabled)'), 'La activación compone las primitivas canónicas de instalación y alternado.');
$assert(!str_contains($source, 'desinstalarModulo(') && !str_contains($source, 'purgeData'), 'La activación interna no puede desinstalar ni purgar datos.');
$assert(str_contains($source, "FROM users WHERE id = :id AND status = 'active'") && str_contains($source, 'esGrupoAdministrativo($groupId)'), 'La activación exige que el propietario del token esté activo y sea administrador.');
$assert(!str_contains($resource, "'toggle_module'") && !str_contains($resource, 'developer:module:toggle'), 'El recurso MCP no expone activación; ésta pertenece a la sesión de Módulos.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo "mcp_module_activation_contract_test: OK\n";
