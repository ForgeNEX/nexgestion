<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.workflow',
    title: 'Flujo de desarrollo e instalación de módulos',
    category: 'workflow',
    description: 'Secuencia obligatoria para crear un módulo sin acceso al host y entregarlo a la sesión autorizada de Módulos.',
    resourceUri: 'crm://developer/workflows/module-development',
    // v2: el flujo publica las diecinueve tools por fase, no diez sueltas.
    version: '2',
    definition: [
        /*
         * LAS DIECINUEVE TOOLS, POR FASE. Este contrato es la secuencia que
         * sigue un agente de punta a punta, y listaba diez: las otras nueve
         * existían, tenían scope y contrato propio, pero no aparecían en
         * ningún orden. Faltaban piezas que cambian el resultado -el lote
         * transaccional, la compuerta de instalación, el estado y los
         * diagnósticos posteriores-, así que un agente que siguiera el flujo
         * pedía la instalación manual sin haber ejecutado el preflight y, ante
         * un 500, no sabía que podía preguntar.
         */
        'discover' => ['get_mcp_auth_context', 'get_platform_context', 'get_contract_changes', 'list_contracts', 'get_contract_definition', 'resolve_module_recipe'],
        'direct_workspace' => ['list_modules', 'scaffold_module', 'get_module', 'read_module_file', 'write_module_file', 'apply_module_changes', 'delete_draft_module'],
        'verify' => ['validate_module', 'preflight_module_install'],
        'after_manual_install' => ['get_module_state', 'get_module_diagnostics'],
        'local_package' => ['get_package_policy', 'attest_module_package'],
        'order' => 'Descubrir -> resolver receta -> crear o editar el workspace -> validate_module -> preflight_module_install -> entrega manual. Un estado no sube si una compuerta anterior quedó failed o not_run.',
        'after_validation' => 'Abrir la sesión Módulos del tenant para instalar o activar; MCP no activa módulos en producción.',
        'after_install' => 'Tras la instalación manual, get_module_state compara el fingerprint validado con el runtime y get_module_diagnostics devuelve los errores del módulo saneados; ninguna de las dos instala, activa ni corrige.',
        'local_workspace' => 'Leer las mismas resources MCP, conservar contract_fingerprint y consultar get_contract_changes antes de pack/inspect/attest; la carga sigue siendo manual desde Módulos.',
        'required_resources' => [
            'crm://developer/contracts/module.manifest',
            'crm://developer/examples/crud-module',
            'crm://developer/rules/modules',
            'crm://developer/guides/integration',
            'crm://developer/guides/ui-stack',
            'crm://developer/guides/module-api',
            'crm://developer/guides/packaging',
        ],
        'forbidden' => ['ssh', 'sftp', 'core_source_access', 'module_router', 'module_dispatcher', 'automatic_production_activation'],
    ]
)]
final class ModuleWorkflowContract
{
}
