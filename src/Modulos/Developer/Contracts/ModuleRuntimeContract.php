<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.runtime',
    title: 'Runtime de módulos externos',
    category: 'runtime',
    description: 'El core resuelve vistas y acciones declaradas; un módulo no crea routers, dispatchers ni front controllers.',
    resourceUri: 'crm://developer/contracts/module.runtime',
    definition: [
        'routes' => [
            'view' => 'GET router.php?view=<view_id>',
            'action' => 'GET|POST router.php?view=<view_id>&action=<action_id>',
        ],
        'forbidden' => ['direct_core_changes', 'module_router', 'module_dispatcher'],
    ]
)]
final class ModuleRuntimeContract
{
}
