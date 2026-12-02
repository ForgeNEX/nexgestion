<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.core-capabilities',
    title: 'Capacidades core consumibles por módulos',
    category: 'runtime',
    description: 'Contrato estructurado para campos extendibles, calendario, notificaciones, migraciones y dependencias sin leer tablas ni servicios internos.',
    resourceUri: 'crm://developer/contracts/module.core-capabilities',
    definition: [
        'version' => 1,
        'custom_fields' => [
            'supported_entity_types' => ['client', 'prospect', 'declared_module_surface'],
            'manifest_keys' => ['custom_field_surfaces', 'custom_field_sections', 'custom_fields'],
            'field_types' => ['text', 'textarea', 'email', 'tel', 'url', 'number', 'integer', 'date', 'datetime', 'bool', 'select', 'multiselect', 'json', 'file'],
            'ownership' => 'Cada definición declara el owner_module_slug del módulo; no alterar ni adoptar definiciones ajenas.',
            'identity' => 'field_key usa [a-z0-9_] y es único por entity_type, incluso entre secciones.',
            'conversion' => 'Para transferir prospect a cliente, declarar el mismo field_key en ambos targets con settings.transfer_on_conversion=true.',
            'media' => 'El tipo file guarda únicamente una referencia a Media; no copia archivos ni crea un storage de módulo.',
            'lifecycle' => 'La sincronización crea claves nuevas sin sobrescribir una definición existente; al desinstalar se eliminan las definiciones y valores propiedad del módulo.',
            'incompatibilities' => ['No sembrar campos en una superficie de otro módulo.', 'No usar tipos alias como checkbox, dropdown, phone o si_no.', 'No tratar custom fields como tabla propia ni como permiso implícito.'],
        ],
        'calendar' => [
            'extension_point' => 'calendar.providers',
            'input' => ['context' => ['$calendar_provider_context.month_start', '$calendar_provider_context.month_end']],
            'output' => 'Eventos propios que intersectan el rango, con identidad estable, fecha, destino de clic y relación contextual opcional.',
            'rule' => 'Es una proyección del dominio; no crea tareas falsas ni almacena historial o estados.',
        ],
        'notifications' => [
            'api' => 'core_notify(?int $userId, string $message, string $type = \'info\', ?string $href = null, array $meta = []): void',
            'types' => ['info', 'success', 'warning', 'error'],
            'delivery' => ['default' => 'in_app', 'urgent' => "meta['delivery'] = 'urgent'"],
            'rule' => 'Notificar sólo a staff y cuando exista una acción concreta; no crear toasters, colas ni canales paralelos.',
        ],
        'migrations' => [
            'installers' => ['db/install.mysql.sql', 'db/install.sqlite.sql'],
            'update_directories' => ['db/migrations/mysql/*.sql', 'db/migrations/sqlite/*.sql'],
            'ordering' => 'Las migraciones se aplican ordenadas por nombre; un SQL suelto fuera de esas rutas no es una migración.',
            'sql_rule' => 'El separador es ; por línea y no interpreta DELIMITER ni punto y coma dentro de literales.',
        ],
        'dependencies' => [
            'manifest_keys' => ['depends_on', 'conflicts_with', 'suggests', 'provides', 'consumes'],
            'hard' => ['depends_on bloquea instalar/activar si falta.', 'conflicts_with bloquea instalar/activar si el conflicto está activo.'],
            'soft' => ['suggests es informativo.', 'provides y consumes describen capacidades en dot notation.'],
            'rule' => 'Declarar sólo dependencias reales; no asumir tablas, rutas ni permisos de otro módulo.',
        ],
        'required_resources' => ['crm://developer/contracts/module.manifest', 'crm://developer/contracts/module.hooks', 'crm://developer/guides/core-capabilities', 'crm://developer/guides/integration'],
    ]
)]
final class ModuleCoreCapabilitiesContract
{
}
