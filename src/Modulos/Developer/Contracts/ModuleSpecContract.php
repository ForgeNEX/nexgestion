<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.spec',
    title: 'Especificación generativa de módulo',
    category: 'schema',
    description: 'Schema versionado que expresa una intención de módulo antes de resolver la receta pública y generar un workspace coordinado.',
    resourceUri: 'crm://developer/contracts/module.spec',
    version: '3',
    definition: [
        'type' => 'object',
        'required' => ['version', 'profile'],
        'properties' => [
            'version' => ['type' => 'integer', 'enum' => [1]],
            'profile' => ['type' => 'string', 'enum' => ['staff_crud', 'dashboard_charts', 'entity_profile_extension', 'calendar_provider', 'settings_module', 'media_module', 'module_api_provider', 'hybrid_custom']],
            'entity' => ['type' => 'object', 'properties' => [
                'singular' => ['type' => 'string', 'minLength' => 1],
                'plural' => ['type' => 'string', 'minLength' => 1],
                'fields' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['key', 'label', 'type'], 'properties' => [
                    'key' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'],
                    'label' => ['type' => 'string', 'minLength' => 1],
                    'type' => ['type' => 'string', 'enum' => ['text', 'textarea', 'integer', 'decimal', 'boolean', 'date', 'datetime', 'select', 'relation']],
                    'required' => ['type' => 'boolean'],
                    'options' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'target' => ['type' => 'string', 'enum' => ['client', 'prospect']],
                ]]],
            ]],
            // El dueño de un módulo de ficha: lo entrega el contexto del point,
            // nunca un formulario, y se persiste como relación en tabla propia.
            'host' => ['type' => 'object', 'required' => ['target'], 'properties' => ['target' => ['type' => 'string', 'enum' => ['client', 'prospect']]]],
            // El resumen del dashboard es una AGREGACION declarada, no una
            // consulta libre: dimensión por la que agrupar y medida que contar
            // o sumar, ambas resueltas contra los fields del propio módulo.
            'chart' => ['type' => 'object', 'required' => ['type', 'dimension', 'measure'], 'properties' => [
                'type' => ['type' => 'string', 'enum' => ['bar', 'line', 'donut']],
                'dimension' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'],
                'measure' => ['type' => 'object', 'required' => ['kind'], 'properties' => [
                    'kind' => ['type' => 'string', 'enum' => ['count', 'sum']],
                    'field' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'],
                ]],
            ]],
            'navigation' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string'], 'icon' => ['type' => 'string'], 'mount' => ['type' => 'string']]],
            'permissions' => ['type' => 'array', 'items' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$']],
            'extensions' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['kind', 'point'], 'properties' => ['kind' => ['type' => 'string', 'enum' => ['mount', 'hook', 'provider']], 'point' => ['type' => 'string']]]],
            'assets' => ['type' => 'array', 'items' => ['type' => 'string']],
            'module_api' => ['type' => 'boolean'],
            'uninstall_policy' => ['type' => 'string', 'enum' => ['preserve_data', 'drop_owned_data']],
        ],
        'rules' => [
            'staff_crud requiere entity.singular, entity.plural y al menos un field; resolve_module_recipe entrega la receta vigente y scaffold_module genera manifest, ambos SQL, guard, actions, vista CoreList y mount sin aceptar rutas o SQL arbitrario.',
            'Los fields, assets y extensions se resuelven exclusivamente contra contratos públicos; el spec no admite rutas, SQL arbitrario, credenciales ni tablas core.',
            'Un field relation requiere target client o prospect, conserva sólo el ID en tabla propia y usa module.relations/CoreEntitySelect; el backend lo resuelve de nuevo antes de guardar.',
            'entity_profile_extension requiere host.target client|prospect ademas de entity: genera el mismo CRUD que staff_crud con un panel en la ficha en vez de acceso de sidebar. El dueno NO se declara en entity.fields -lo aporta el contexto del point- y se persiste como relacion obligatoria <target>_id.',
            'dashboard_charts requiere chart.type bar|line|donut, chart.dimension -un field propio text/select/date/datetime- y chart.measure count o sum de un field integer/decimal. No se agrupa por una relacion: mostraria ids crudos y resolver sus etiquetas exigiria consultar entidades del core desde un widget. El widget carga ECharts por su loader publico y acompana al acceso de sidebar, no lo sustituye.',
            'hybrid_custom conserva el workspace editable, pero no omite manifest, scripts por driver ni validate_module.',
        ],
    ]
)]
final class ModuleSpecContract
{
}
