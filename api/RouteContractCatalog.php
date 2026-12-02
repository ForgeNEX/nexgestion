<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Clasifica las rutas ya registradas por el router API sin participar en su
 * despacho. Sirve para separar documentación y auditoría por audiencia durante
 * la migración, preservando todas las URLs vigentes.
 */
final class RouteContractCatalog
{
    /** @return array<string,array{title:string,openapi:string}> */
    public static function audiences(): array
    {
        return [
            'external' => ['title' => 'API externa v1', 'openapi' => 'api/external-openapi.json'],
            'agent' => ['title' => 'API agentic v1', 'openapi' => 'api/agent-openapi.json'],
            'developer' => ['title' => 'MCP de desarrollo de módulos', 'openapi' => 'api/developer-openapi.json'],
            'staff' => ['title' => 'API staff móvil v1', 'openapi' => 'api/staff-openapi.json'],
            'portal' => ['title' => 'API portal cliente v1', 'openapi' => 'api/portal-openapi.json'],
            'companion' => ['title' => 'API companion de módulos v1', 'openapi' => 'api/companion-openapi.json'],
        ];
    }

    public static function audienceFor(string $path): string
    {
        $path = '/' . ltrim(trim($path), '/');
        return match (true) {
            $path === '/mcp/developer' => 'developer',
            str_starts_with($path, '/agent/') => 'agent',
            str_starts_with($path, '/staff/') => 'staff',
            str_starts_with($path, '/portal/') => 'portal',
            str_starts_with($path, '/companion/') => 'companion',
            default => 'external',
        };
    }

    /** @return array{title:string,openapi:string} */
    public static function contractFor(string $audience): array
    {
        return self::audiences()[$audience] ?? self::audiences()['external'];
    }
}
