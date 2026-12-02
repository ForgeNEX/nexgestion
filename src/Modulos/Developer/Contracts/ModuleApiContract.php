<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.module-api',
    title: 'Contrato module_api',
    category: 'api',
    description: 'Declara scopes, operaciones y webhooks que un módulo puede publicar para consumidores API y agentes.',
    resourceUri: 'crm://developer/contracts/module.module-api',
    definition: [
        'type' => 'object',
        'required' => ['version', 'scopes', 'operations'],
        'properties' => [
            'version' => ['type' => 'integer', 'const' => 1],
            'provider' => ['type' => 'object', 'description' => 'Proveedor declarado de la operación; consultar la guía module_api antes de elegir transporte.'],
            'scopes' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'title'], 'properties' => ['id' => ['type' => 'string', 'pattern' => '^module:<slug>:[a-z][a-z0-9_]*(?::[a-z][a-z0-9_]*)*$'], 'title' => ['type' => 'string', 'minLength' => 1], 'description' => ['type' => 'string']]]],
            'operations' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'method', 'scope'], 'properties' => ['id' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'], 'title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'method' => ['type' => 'string', 'enum' => ['GET', 'POST']], 'scope' => ['type' => 'string', 'description' => 'Debe referenciar un id declarado en scopes.'], 'risk' => ['type' => 'string', 'enum' => ['low', 'high']], 'confirmation_required' => ['type' => 'boolean', 'description' => 'Obligatorio cuando risk=high.'], 'input' => ['type' => 'object', 'properties' => ['required' => ['type' => 'array', 'items' => ['type' => 'string']], 'properties' => ['type' => 'object', 'description' => 'Mapa de campos con type any|string|integer|number|boolean y restricciones compatibles.']]]]]],
            'webhooks' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['id', 'direction', 'event'], 'properties' => ['id' => ['type' => 'string'], 'title' => ['type' => 'string'], 'direction' => ['type' => 'string', 'enum' => ['inbound', 'outbound']], 'event' => ['type' => 'string'], 'authentication' => ['type' => 'string']]]],
        ],
        'rules' => [
            'Los scopes comienzan por module:<slug>:.',
            'Las operaciones declaran scope, método, riesgo e input; el riesgo alto exige confirmación.',
            'El core conserva autorización, auditoría, idempotencia y validación de payload.',
        ],
    ]
)]
final class ModuleApiContract
{
}
