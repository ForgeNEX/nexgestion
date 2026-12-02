<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Modulos/Developer/DeveloperScopeCatalog.php';

use App\Modulos\Developer\DeveloperScopeCatalog;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$scopes = DeveloperScopeCatalog::labels();
$assert(array_keys($scopes) === ['developer:contracts:read', 'developer:module:read', 'developer:module:scaffold', 'developer:module:write', 'developer:module:batch', 'developer:module:delete-draft', 'developer:module:preflight', 'developer:module:state', 'developer:module:diagnostics', 'developer:module:validate', 'developer:module:package'], 'El catálogo expone scopes explícitos para lote, estado y diagnósticos runtime readonly.');
$assert(DeveloperScopeCatalog::isKnown('developer:module:write') && !DeveloperScopeCatalog::isKnown('developer:module:delete'), 'El catálogo permite scopes explícitos y rechaza escalada por nombre inventado.');

$view = (string) file_get_contents(dirname(__DIR__) . '/views/configuracion_api.php');
$assert(str_contains($view, 'DeveloperScopeCatalog::labels()'), 'Configuración API ofrece los scopes de desarrollo al administrador del tenant.');
$assert(substr_count($view, 'unknownDeveloperScopes') === 4 && str_contains($view, 'El scope de desarrollo solicitado no existe.'), 'Crear y editar una key rechazan scopes developer arbitrarios enviados fuera del formulario.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "mcp_developer_scope_contract_test: OK\n";
