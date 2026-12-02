<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;
use App\Modulos\Developer\PublicModuleExtensionCatalog;

#[McpPublicContract(
    id: 'module.assets',
    title: 'Catálogo de stack y activos públicos',
    category: 'ui',
    description: 'Disponibilidad, API y forma permitida de usar cada activo del stack UI y runtime del CRM.',
    resourceUri: 'crm://developer/contracts/module.assets',
    definition: []
)]
final class ModuleAssetsContract
{
    /** @return array<string, mixed> */
    public static function mcpDefinition(): array
    {
        return [
            'assets' => PublicModuleExtensionCatalog::assets(),
            'rule' => 'Usar únicamente entradas availability=public por su integration y api indicadas. restricted y unavailable no autorizan carga propia, CDN ni vendor dentro del módulo.',
        ];
    }
}
