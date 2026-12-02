<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.agent.instructions',
    title: 'Instrucciones para agentes de módulos',
    category: 'agent',
    description: 'Archivos de instrucciones copiables para que un agente use el MCP público y respete las reglas del módulo.',
    resourceUri: 'crm://developer/instructions/module-agents',
    // v2: las instrucciones distinguen el scaffold canónico del árbol
    // generado desde module_spec y dejan de mandar a un archivo retirado.
    version: '2',
    definition: [
        'files' => [
            [
                'filename' => 'AGENTS.md',
                'content' => "# Desarrollo de módulos NEXGestion\n\nUsa el servidor MCP para descubrir contratos y crear cambios; no supongas acceso SSH, SFTP ni al core.\n\n1. Ejecuta initialize, resources/list, get_platform_context, list_contracts y get_mcp_auth_context. Conserva el contract_fingerprint y no generes si el runtime/driver o el fingerprint cambian durante el trabajo. La key debe incluir developer:module:read; si falta una tool, consulta required_scope.\n2. Si recibes una intención de módulo, llama primero a resolve_module_recipe con el profile ModuleSpec; después lee sus resources obligatorios. Su campo status distingue lo importante: `generated_workspace` -hoy staff_crud, entity_profile_extension y dashboard_charts- significa que scaffold_module GENERA el árbol desde module_spec y no debes escribir a mano lo que el spec declara; `guided_workspace` significa que partes del scaffold canónico y lo adaptas. Para un CRUD staff lee module.workflow, module.manifest, module.data, module.ui, module.assets, module.hooks, `crm://developer/guides/ui-stack` y `crm://developer/examples/crud-module`.\n3. Crea el módulo: con profile y module_spec si la receta es generable, o sin ellos para el scaffold canónico. Lee SIEMPRE los archivos que devuelve la propia llamada -`module.files`, y de nuevo con get_module- ANTES de editar, nunca una ruta de memoria: el árbol generado no conserva las piezas de la receta de servicios, y la receta las lista en workspace_files_removed. En el scaffold canónico esos archivos son `lib.php`, `views/servicios.php`, `actions/_guard.php` y los SQL; en un árbol generado son `lib.php`, `views/items.php`, `actions/_guard.php`, sus actions y los SQL. Adapta esos archivos: no los sustituyas por formularios, tablas o CSS HTML planos. `lib.php` es un archivo raíz permitido.\n4. En vistas/actions staff `\$pdo` ya es el PDO del router; pasa PDO tipado a `lib.php`. No busques module_pdo/module_db/db ni abras conexiones.\n5. Para UI reutiliza CoreList, CoreForm/CoreAction, CoreHero, primitives y data-action-feedback ya presentes en el scaffold. Un mount `sidebar.main` que enlace la vista primaria exige `menu:false`; no dupliques la entrada.\n6. No crees routers, dispatchers, CDNs, vendors ni cambios del core. Conserva scripts MySQL/SQLite.\n7. Ejecuta validate_module, corrige todos los diagnósticos y entrega el módulo a la sesión Módulos autorizada.\n\nAl cambiar una superficie core extensible, actualiza descriptor, resource, guía y pruebas MCP; ejecuta `php scripts/audit_mcp_public_contracts.php`. Mantén el módulo dentro de su slug, usa permisos granulares, no pongas secretos y no actives automáticamente un módulo.\n",
            ],
            [
                'filename' => 'CLAUDE.md',
                'content' => "# NEXGestion module MCP\n\nUse public MCP resources as the source of truth. Require developer:module:read, call get_platform_context and retain its contract_fingerprint, then call resolve_module_recipe for the ModuleSpec profile and read its required resources. For a staff CRUD read module.manifest, module.data, module.ui, assets, hooks, `crm://developer/guides/ui-stack` and `crm://developer/examples/crud-module`. Check the recipe status: `generated_workspace` -today staff_crud, entity_profile_extension and dashboard_charts- means scaffold_module builds the tree from module_spec, so send profile and module_spec together and do not hand-write what the spec declares; `guided_workspace` means you adapt the canonical scaffold. Follow scaffold_module -> get_module -> read the files the call returned -never a remembered path: a generated tree drops the servicios recipe, and the recipe lists it in workspace_files_removed- -> adapt those files -> validate_module. Do not replace the scaffold with plain HTML forms, tables or CSS: reuse CoreList, CoreForm/CoreAction, CoreHero, primitives and data-action-feedback. `lib.php` is an allowed root file; retain both install scripts.\n\nNever add credentials, paths, symlinks, routers, CDNs, vendors or core changes. When extending a public core surface, update its MCP descriptor, resource, guide and tests, then run `php scripts/audit_mcp_public_contracts.php`.\n",
            ],
            [
                'filename' => 'SKILL.md',
                'content' => "---\nname: nexgestion-module-development\ndescription: Create and evolve a tenant-local NEXGestion module through its public MCP contract.\n---\n\n# NEXGestion module development\n\nRequire developer:module:read. Read `get_platform_context` first and retain its `contract_fingerprint`; resolve the intended ModuleSpec profile with `resolve_module_recipe`, then read its resources. For staff CRUD, read `crm://developer/guides/ui-stack` and `crm://developer/examples/crud-module`. Send profile and module_spec together when the recipe status is `generated_workspace` (staff_crud, entity_profile_extension, dashboard_charts); otherwise scaffold the canonical tree. After scaffold_module and get_module, read the files the call returned -not a remembered path- before edits: `lib.php`, `actions/_guard.php`, driver SQL, and the view the tree actually has (`views/items.php` when generated, `views/servicios.php` in the canonical scaffold). Adapt those files; never replace them with plain HTML forms, tables or CSS. Reuse CoreList, CoreForm/CoreAction, CoreHero, primitives and data-action-feedback. `lib.php` is permitted; preserve both driver scripts.\n\nValidate with validate_module, then request manual installation. Never create routers, CDNs, vendors, core changes or filesystem escapes. When changing a public core surface, update its MCP descriptor, resource, guide and tests, then run `php scripts/audit_mcp_public_contracts.php`. Treat the MCP token as a secret.\n",
            ],
        ],
    ]
)]
final class ModuleAgentInstructionsContract
{
}
