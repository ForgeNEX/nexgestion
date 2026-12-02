<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.manifest',
    title: 'Manifiesto de módulo externo',
    category: 'schema',
    description: 'Declara identidad, scripts de instalación por driver, vistas, acciones, permisos y extensiones que el core puede cargar.',
    resourceUri: 'crm://developer/contracts/module.manifest',
    definition: [
        'type' => 'object',
        'required' => ['slug', 'name', 'version', 'install_sql_mysql', 'install_sql_sqlite', 'views'],
        'properties' => [
            'slug' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
            'name' => ['type' => 'string'],
            'version' => ['type' => 'string'],
            'icon' => ['type' => 'string', 'description' => 'Icono de módulo; admite letras, números, guion y subrayado.'],
            'install_sql_mysql' => ['type' => 'string', 'description' => 'Ruta relativa al script no vacío para instalar en MySQL; conservar la creada por scaffold_module.'],
            'install_sql_sqlite' => ['type' => 'string', 'description' => 'Ruta relativa al script no vacío para instalar en SQLite; conservar la creada por scaffold_module.'],
            'views' => [
                'type' => 'array',
                'minItems' => 1,
                'items' => [
                    'type' => 'object',
                    'required' => ['id', 'file', 'permissions'],
                    'properties' => [
                        'id' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
                        'title' => ['type' => 'string', 'description' => 'Texto visible; si falta, el runtime usa id.'],
                        'file' => ['type' => 'string', 'description' => 'Nombre relativo dentro de views/; no anteponer views/ ni usar ..'],
                        'menu' => ['type' => 'boolean'],
                        'order' => ['type' => 'integer'],
                        'icon' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
                        'parent_view' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
                        'permissions' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']],
                    ],
                ],
            ],
            'actions' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['id', 'view', 'file', 'permission', 'methods'],
                    'properties' => [
                        'id' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
                        'view' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$', 'description' => 'ID de una vista declarada del mismo módulo.'],
                        'file' => ['type' => 'string', 'description' => 'Nombre relativo dentro de actions/; no anteponer actions/ ni usar ..'],
                        'permission' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+\.[a-z0-9_]+$', 'description' => 'Clave view.permiso de una vista declarada.'],
                        'methods' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'string', 'enum' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']]],
                    ],
                ],
            ],
            'mounts' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'required' => ['id', 'point', 'file'],
                    'properties' => [
                        'id' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
                        'point' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+(?:\.[a-z0-9_]+)+$'],
                        'title' => ['type' => 'string'],
                        'file' => ['type' => 'string', 'description' => 'Nombre relativo dentro de mounts/; no anteponer mounts/ ni usar ..'],
                        'order' => ['type' => 'integer'],
                        'permission' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+\.[a-z0-9_]+$'],
                        'tab_id' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
                        'widget_id' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'],
                        'size' => ['type' => 'string', 'enum' => ['small', 'wide']],
                    ],
                ],
            ],
            'hooks' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'anchor', 'file'], 'properties' => ['id' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$'], 'anchor' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+(?:\.[a-z0-9_]+)*$'], 'file' => ['type' => 'string', 'description' => 'Nombre relativo dentro de hooks/; no anteponer hooks/ ni usar ..']]]],
            'module_api' => ['type' => 'object', 'description' => 'Opcional. Si se declara, debe cumplir module.module-api; no es necesaria para acciones staff.'],
            'depends_on' => ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^[a-z0-9_]+$']],
            'provides' => ['type' => 'array', 'items' => ['type' => 'string']],
            'consumes' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
        'rules' => [
            'El runtime resuelve views, actions, mounts y hooks bajo sus directorios canónicos; los file son rutas relativas sin prefijo ni ..',
            'sidebar.main es un fragmento PHP/HTML incluido por el shell: debe aportar href de fallback y navegación HTMX a una view declarada; no devuelve arrays PHP.',
            'Una entrada primaria debe declararse una sola vez: si un mount sidebar.main enlaza literalmente una vista, esa vista usa menu:false. Conservar menu:true sólo si no hay mount primario que la repita.',
            'module_api es opcional y sirve para consumidores API/agentic; una acción staff normal no lo necesita.',
        ],
    ]
)]
final class ModuleManifestContract
{
}
