<?php
declare(strict_types=1);

namespace App\Modulos\Developer;

/** Scopes reserved for the tenant-local module development MCP. */
final class DeveloperScopeCatalog
{
    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'developer:contracts:read' => 'Desarrollo de módulos — leer contratos y primitives públicas',
            'developer:module:read' => 'Desarrollo de módulos — leer el workspace propio en modules_custom',
            'developer:module:scaffold' => 'Desarrollo de módulos — crear scaffold en modules_custom',
            'developer:module:write' => 'Desarrollo de módulos — escribir archivos del módulo autorizado',
            'developer:module:batch' => 'Desarrollo de módulos — aplicar lotes atómicos de archivos del módulo autorizado',
            'developer:module:delete-draft' => 'Desarrollo de módulos — borrar borradores no instalados del workspace propio',
            'developer:module:preflight' => 'Desarrollo de módulos — prevalidar instalación SQL en sandbox efímero',
            'developer:module:state' => 'Desarrollo de módulos — consultar estado runtime readonly',
            'developer:module:diagnostics' => 'Desarrollo de módulos — consultar diagnósticos runtime saneados',
            'developer:module:validate' => 'Desarrollo de módulos — ejecutar validación estática',
            'developer:module:package' => 'Desarrollo de módulos — atestar paquetes ZIP locales',
        ];
    }

    public static function isKnown(string $scope): bool
    {
        return array_key_exists(strtolower(trim($scope)), self::labels());
    }
}
