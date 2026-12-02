<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;
use App\Modulos\Developer\PublicModuleExtensionCatalog;

#[McpPublicContract(
    id: 'module.hooks',
    title: 'Hooks y mounts públicos',
    category: 'extension',
    description: 'Puntos declarados para ampliar el shell, calendario y contexto IA sin acoplarse a internals.',
    resourceUri: 'crm://developer/contracts/module.hooks',
    definition: []
)]
final class ModuleHooksContract
{
    /** @return array<string, mixed> */
    public static function mcpDefinition(): array
    {
        return PublicModuleExtensionCatalog::extensionPoints();
    }
}
