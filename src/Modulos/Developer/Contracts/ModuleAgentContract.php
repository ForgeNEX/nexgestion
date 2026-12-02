<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.agent-runtime',
    title: 'Runtime agéntico de módulo',
    category: 'agent',
    description: 'Los módulos aportan contexto y acciones descritos por contratos; no dependen de tablas o prompts internos.',
    resourceUri: 'crm://developer/contracts/module.agent-runtime',
    definition: [
        'context_hooks' => ['ai.context.customer', 'ai.context.prospect', 'ai.context.ticket'],
        'rule' => 'El contexto resume negocio, riesgo y siguiente acción; no vuelca columnas ni internals.',
    ]
)]
final class ModuleAgentContract
{
}
