<?php
declare(strict_types=1);

namespace App\Modulos\Developer\Contracts;

use App\Modulos\Developer\McpPublicContract;

#[McpPublicContract(
    id: 'module.communications',
    title: 'Comunicaciones de módulo',
    category: 'runtime',
    description: 'Contrato público para correo y avisos de módulos a través del runtime común, sin credenciales ni transportes propios.',
    resourceUri: 'crm://developer/contracts/module.communications',
    definition: [
        'version' => 1,
        'outbound' => [
            'transactional_api' => 'smtp_mailer_transactional_send(...)',
            'rendering_api' => 'system_mail_render(...)',
            'rule' => 'Un correo operativo no comercial usa el render común con resumen escapado y CTA sólo cuando exista destino útil.',
        ],
        'staff_notifications' => [
            'preferred' => ['core_notify(..., [\'delivery\' => \'urgent\'])', 'core_notif_push_users(...)'],
            'rule' => 'Para un destinatario interno o un grupo, usar el canal común; no crear cron, worker, cola, SMTP ni toaster local.',
        ],
        'inbound' => [
            'rule' => 'La ingestión IMAP y las credenciales remotas pertenecen al runtime común; un módulo modela su vínculo de negocio, no un buzón paralelo.',
        ],
        'agentic' => [
            'rule' => 'La IA puede resumir, clasificar o proponer; documentar si sólo sugiere o responde y conservar ownership/persistencia explícitos.',
        ],
        'documentation' => ['README.md debe declarar tipo, trigger, destinatarios, dirección del flujo, permisos y efectos secundarios.'],
        'incompatibilities' => ['No solicitar credenciales remotas al navegador.', 'No promover una notificación in_app a correo sin política explícita.', 'No crear un transporte de comunicaciones paralelo.'],
        'required_resources' => ['crm://developer/contracts/module.core-capabilities', 'crm://developer/contracts/module.rules', 'crm://developer/guides/communications'],
    ]
)]
final class ModuleCommunicationsContract
{
}
