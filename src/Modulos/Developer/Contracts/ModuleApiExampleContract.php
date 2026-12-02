<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.example.module-api',
    title: 'Ejemplo de module_api opcional',
    category: 'example',
    description: 'Ejemplo mínimo de una capacidad API de sólo lectura. No se añade a módulos que sólo necesiten vistas y acciones staff.',
    resourceUri: 'crm://developer/examples/module-api',
    definition: [
        'manifest_fragment' => [
            'module_api' => [
                'version' => 1,
                'scopes' => [[
                    'id' => 'module:mi_modulo:status:read',
                    'title' => 'Mi módulo — consultar estado',
                    'description' => 'Permite consultar el estado público del proveedor del módulo.',
                ]],
                'operations' => [[
                    'id' => 'get_status',
                    'title' => 'Consultar estado',
                    'method' => 'GET',
                    'scope' => 'module:mi_modulo:status:read',
                    'risk' => 'low',
                    'input' => ['required' => [], 'properties' => []],
                ]],
                'webhooks' => [],
            ],
        ],
        'files' => [
            'api/provider.php' => "<?php\ndeclare(strict_types=1);\n\nreturn static function (array \$context): array {\n    if ((\$context['operation'] ?? '') !== 'get_status') {\n        return ['ok' => false, 'status' => 404, 'message' => 'Operación no soportada.', 'data' => []];\n    }\n\n    return ['ok' => true, 'status' => 200, 'message' => 'Proveedor disponible.', 'data' => ['status' => 'ok']];\n};\n",
        ],
        'rules' => [
            'Añadir este bloque sólo cuando un consumidor API o agente necesite una operación fuera de la UI staff.',
            'El scope debe usar exactamente module:<slug>:… y la operación debe referenciarlo.',
            'El proveedor local se declara sólo en api/provider.php; no crea rutas propias ni recibe secretos en el manifest.',
            'Para una mutación POST, declarar riesgo, input tipado e idempotencia; riesgo high exige confirmation_required=true.',
        ],
    ]
)]
final class ModuleApiExampleContract
{
}
