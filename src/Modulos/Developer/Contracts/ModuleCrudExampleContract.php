<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.example.crud',
    title: 'Receta CRUD canónica de módulo',
    category: 'example',
    description: 'Receta ejecutable que dirige a la copia scaffolded del tenant para crear una entidad con UI, datos, acciones y navegación sin inferir el core.',
    resourceUri: 'crm://developer/examples/crud-module',
    definition: [
        'source_of_truth' => 'scaffold_module crea la copia editable de esta receta dentro del workspace del tenant; no copiar módulos legacy ni solicitar código core.',
        'required_scope' => 'developer:module:read',
        'sequence' => [
            'resolve_module_recipe(profile=staff_crud)',
            'scaffold_module',
            'get_module',
            'read_module_file para cada archivo obligatorio antes de escribir',
            'write_module_file con expected_sha256 al reemplazar',
            'validate_module',
            'instalación manual desde la sesión Módulos autorizada',
        ],
        'workspace_files' => [
            'manifest.json' => 'Identidad, permisos, vistas, acciones, scripts y navegación declarada.',
            'lib.php' => 'Consultas PDO preparadas, normalización, búsqueda, orden y paginación; sus funciones reciben PDO tipado del router.',
            'actions/_guard.php' => 'Método, Same-Origin, autenticación, módulo, grupo y permiso granular.',
            'actions/create_servicio.php' => 'Mutación POST y respuesta {ok,message}|{ok:false,error}.',
            'actions/update_servicio.php' => 'Edición POST conservando el mismo guard y contrato de respuesta.',
            'views/servicios.php' => 'CoreHero, formulario/overlay, CoreList v2, empty state y data-action-feedback.',
            'mounts/sidebar_link.php' => 'Entrada primaria con fallback href y navegación HTMX; su vista usa menu:false para no duplicarla.',
            'db/install.mysql.sql' => 'Instalación propia para MySQL.',
            'db/install.sqlite.sql' => 'Instalación propia equivalente para SQLite.',
        ],
        'required_resources' => [
            'crm://developer/contracts/module.data',
            'crm://developer/contracts/module.manifest',
            'crm://developer/contracts/module.ui',
            'crm://developer/guides/ui-stack',
            'crm://developer/guides/integration',
        ],
        'ui_acceptance' => [
            'Adaptar el scaffold; no reemplazarlo por HTML/CSS plano.',
            'Reutilizar CoreHero, CoreList v2, CoreForm/CoreAction o sus primitives, CorePines y data-action-feedback según la superficie.',
            'El listado distingue vacío inicial, búsqueda sin resultados y error de acción mediante los contratos existentes.',
        ],
    ]
)]
final class ModuleCrudExampleContract
{
}
