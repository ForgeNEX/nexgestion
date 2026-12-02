<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.rules',
    title: 'Reglas de negocio y seguridad de módulos',
    category: 'rules',
    description: 'Invariantes que el agente debe preservar al crear y modificar un módulo del tenant.',
    resourceUri: 'crm://developer/rules/modules',
    definition: [
        'invariants' => [
            'El slug y los ids usan letras minúsculas, dígitos y guion bajo.',
            'Las vistas declaran permissions[] no vacío y las acciones una permission view.capacidad.',
            'Los ficheros declarados viven en views/, actions/ u otra carpeta pública permitida del módulo.',
            'No crear router.php, dispatcher ni modificar el core; el manifest declara la integración.',
            'Validar antes de entregar; la instalación y activación se confirman desde la sesión autorizada de Módulos.',
        ],
        'workflow' => ['list_contracts', 'get_contract_definition', 'scaffold_module', 'write_module_file', 'validate_module', 'open_modules_session'],
    ]
)]
final class ModuleBusinessRulesContract
{
}
