<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.relations',
    title: 'Relaciones CRM de módulo',
    category: 'runtime',
    description: 'Permite que una tabla propia de módulo guarde una referencia autorizada a cliente o prospecto sin consultar tablas core.',
    resourceUri: 'crm://developer/contracts/module.relations',
    definition: [
        'version' => 1,
        'targets' => [
            'client' => ['permission' => 'crm_core:clientes.ver', 'identity' => ['entity_type', 'id', 'label', 'secondary']],
            'prospect' => ['permission' => 'crm_core:prospectos.ver', 'identity' => ['entity_type', 'id', 'label', 'secondary']],
        ],
        'storage' => 'Persistir exclusivamente el id entero en una columna propia <field>_id; el label es de presentación y nunca se recibe como fuente de verdad.',
        'server_validation' => 'La action resuelve de nuevo target/id mediante ModuleEntityRelationService con el grupo de la sesión. Un id inexistente, no autorizado o de otro target se rechaza.',
        'ui' => [
            'primitive' => 'CoreEntitySelect',
            'markup' => '<div data-core-entity-select data-core-entity-target="client" data-core-entity-name="client_id"></div>',
            'rule' => 'El selector usa la sesión staff y router.php; no incluye Bearer, API key, SQL, paths ni un catálogo completo en el HTML.',
            'edit_hydration' => 'Al editar, el servidor resuelve de nuevo el id con ModuleEntityRelationService y entrega data-core-entity-label/secondary sólo si la sesión sigue autorizada. Nunca reconstruir la etiqueta desde un valor persistido o enviado por el navegador.',
        ],
        'limits' => ['min_query_length' => 2, 'max_results' => 10, 'targets' => ['client', 'prospect']],
        'profile_context' => [
            'client.profile.panels' => ['module_mount_client_id'],
            'prospect.profile.panels' => ['module_mount_prospect_id', 'module_mount_client_id'],
        ],
    ]
)]
final class ModuleRelationsContract
{
}
