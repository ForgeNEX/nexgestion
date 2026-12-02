<?php
declare(strict_types=1);

namespace App\Agent;

final class AgentOperationProtocolRegistry
{
    public static function all(): array
    {
        return [
            'crm_contact_trace' => [
                'id' => 'crm_contact_trace',
                'title' => 'Trazabilidad de contactos CRM',
                'domains' => ['clients', 'prospects'],
                'applies_to_actions' => [
                    'create_client',
                    'create_prospect',
                    'convert_prospect',
                    'move_prospect_stage',
                ],
                'preflight_reads' => [
                    'workspace',
                    'entity_context',
                    'recent_memory',
                ],
                'post_actions' => [
                    ['id' => 'write_note', 'mode' => 'best_effort'],
                    ['id' => 'create_followup_task', 'mode' => 'conditional'],
                    ['id' => 'write_agent_memory_outcome', 'mode' => 'native'],
                ],
                'coherence_rules' => [
                    'Cuando se crea o transforma un contacto, deja rastro legible en su ficha si el scope notes:write está disponible.',
                    'No dupliques interacciones comerciales si la acción principal no representa una comunicación real con el cliente.',
                    'La memoria agentica complementa el CRM, pero el historial visible debe quedar en la ficha cuando sea posible.',
                ],
            ],
            'crm_commercial_delivery' => [
                'id' => 'crm_commercial_delivery',
                'title' => 'Trazabilidad comercial y de envíos',
                'domains' => ['commercial_documents', 'emails', 'clients', 'prospects'],
                'applies_to_actions' => [
                    'create_and_send_proposal',
                    'create_and_send_budget',
                    'convert_proposal_to_budget_and_send',
                    'send_commercial_document',
                    'send_email',
                    'send_followup_email_and_log_interaction',
                ],
                'preflight_reads' => [
                    'workspace',
                    'entity_context',
                    'recent_memory',
                    'related_collection:email_logs',
                ],
                'post_actions' => [
                    ['id' => 'write_note', 'mode' => 'best_effort'],
                    ['id' => 'log_interaction', 'mode' => 'native_or_explicit'],
                    ['id' => 'create_followup_task', 'mode' => 'conditional'],
                    ['id' => 'write_agent_memory_outcome', 'mode' => 'native'],
                ],
                'coherence_rules' => [
                    'Un envío comercial coherente no termina al mandar el correo: debe quedar rastro visible en ficha si existe entidad vinculada.',
                    'Si el servicio nativo ya registra la interacción, no la repitas desde el protocolo.',
                    'Si no existe cliente o prospecto enlazado, conserva igualmente el log técnico del envío y la memoria agentica.',
                ],
            ],
            'crm_followup_planning' => [
                'id' => 'crm_followup_planning',
                'title' => 'Planificación y seguimiento',
                'domains' => ['tasks', 'calendar', 'clients', 'prospects'],
                'applies_to_actions' => [
                    'create_task',
                    'convert_prospect_and_create_task',
                    'create_calendar_event',
                    'invite_event_participants',
                ],
                'preflight_reads' => [
                    'workspace',
                    'entity_context',
                    'related_collection:tasks',
                    'recent_memory',
                ],
                'post_actions' => [
                    ['id' => 'write_note', 'mode' => 'best_effort'],
                    ['id' => 'create_followup_task', 'mode' => 'conditional'],
                    ['id' => 'write_agent_memory_outcome', 'mode' => 'native'],
                ],
                'coherence_rules' => [
                    'Si una acción crea seguimiento operativo, deja contexto resumido cerca de la entidad comercial afectada cuando exista.',
                    'No conviertas cada tarea en interacción comercial salvo que represente un contacto real con el cliente.',
                ],
            ],
            'crm_ticket_support' => [
                'id' => 'crm_ticket_support',
                'title' => 'Atención y soporte sobre tickets',
                'domains' => ['tickets'],
                'applies_to_actions' => [
                    'reply_ticket',
                    'reply_and_close_ticket',
                    'close_ticket',
                    'reopen_ticket',
                ],
                'preflight_reads' => [
                    'workspace',
                    'entity_context',
                    'related_collection:messages',
                    'recent_memory',
                ],
                'post_actions' => [
                    ['id' => 'write_note', 'mode' => 'best_effort'],
                    ['id' => 'create_followup_task', 'mode' => 'conditional'],
                    ['id' => 'write_agent_memory_outcome', 'mode' => 'native'],
                ],
                'coherence_rules' => [
                    'Antes de responder o cerrar, prevalece el estado vivo del ticket y su última conversación.',
                    'La trazabilidad principal del soporte vive en el hilo del ticket; evita ruido en otras superficies salvo que un flujo superior lo pida.',
                ],
            ],
            'crm_corechat_ops' => [
                'id' => 'crm_corechat_ops',
                'title' => 'Operativa conversacional de CoreChat',
                'domains' => ['corechat', 'tasks'],
                'applies_to_actions' => [
                    'post_corechat_message',
                    'post_corechat_topic_summary',
                    'create_corechat_task',
                    'run_corechat_command',
                ],
                'preflight_reads' => [
                    'workspace',
                    'entity_context',
                    'related_collection:messages',
                    'recent_memory',
                ],
                'post_actions' => [
                    ['id' => 'write_note', 'mode' => 'best_effort'],
                    ['id' => 'write_agent_memory_outcome', 'mode' => 'native'],
                ],
                'coherence_rules' => [
                    'Las acciones sobre CoreChat deben dejar el contexto operativo dentro del propio topic siempre que sea posible.',
                    'Si un mensaje deriva en tarea, usa la mención o enlace a la tarea para mantener continuidad conversacional.',
                    'Si el topic ya está vinculado a cliente, prospecto o tarea, reutiliza ese contexto para dejar trazabilidad fuera del chat sin pedir IDs redundantes.',
                ],
            ],
            'crm_campaign_delivery' => [
                'id' => 'crm_campaign_delivery',
                'title' => 'Campañas y cumplimiento de comunicaciones',
                'domains' => ['campaigns', 'communications', 'clients', 'prospects', 'emails'],
                'applies_to_actions' => [
                    'create_campaign',
                    'update_campaign',
                    'dispatch_campaign',
                    'pause_campaign',
                    'resume_campaign',
                    'cancel_campaign',
                ],
                'preflight_reads' => [
                    'workspace',
                    'entity_context',
                    'recent_memory',
                    'related_collection:email_logs',
                ],
                'post_actions' => [
                    ['id' => 'write_note', 'mode' => 'best_effort'],
                    ['id' => 'create_followup_task', 'mode' => 'conditional'],
                    ['id' => 'write_agent_memory_outcome', 'mode' => 'native'],
                ],
                'coherence_rules' => [
                    'Antes de lanzar una campaña, valida audiencia, filtros y canal de entrega sin saltarte consentimientos ni supresiones activas.',
                    'Las bajas, rebotes duros y bloqueos son inviolables: el agente no debe reactivar comunicaciones salvo consentimiento explícito posterior.',
                    'Tras crear, despachar, pausar, reanudar o cancelar, deja trazabilidad operativa y revisa entregas o eventos si la acción afecta un envío real.',
                ],
            ],
            'crm_profile_operations' => [
                'id' => 'crm_profile_operations',
                'title' => 'Actividad operativa sobre perfiles CRM',
                'domains' => ['clients', 'prospects', 'emails', 'tickets'],
                'applies_to_actions' => [
                    'assign_client_tag',
                    'unassign_client_tag',
                    'assign_client_staff',
                    'unassign_client_staff',
                    'assign_prospect_label',
                    'unassign_prospect_label',
                    'update_prospect_followup',
                    'read_mail_thread',
                    'read_mail_message',
                    'read_mail_attachment',
                    'assign_mail_thread',
                    'link_mail_thread_to_entity',
                    'link_mail_message_to_entity',
                    'convert_mail_thread_to_ticket',
                    'convert_mail_message_to_ticket',
                    'read_ticket',
                    'close_ticket',
                    'reopen_ticket',
                    'update_ticket_meta',
                    'assign_ticket_tag',
                    'unassign_ticket_tag',
                ],
                'preflight_reads' => [
                    'workspace',
                    'entity_context',
                    'recent_memory',
                ],
                'post_actions' => [
                    ['id' => 'write_note', 'mode' => 'best_effort', 'requires_profile_entity' => true],
                    ['id' => 'write_agent_memory_outcome', 'mode' => 'native'],
                ],
                'coherence_rules' => [
                    'Las acciones operativas o de revisión sobre un cliente o prospecto dejan una nota legible en su ficha.',
                    'Las respuestas y envíos que ya crean una interacción nativa no se duplican como interacción de protocolo.',
                    'Si la acción no puede resolver cliente o prospecto, conserva el resultado técnico y devuelve una advertencia de contexto.',
                ],
            ],
        ];
    }

    public static function forAction(string $actionId): ?array
    {
        $actionId = strtolower(trim($actionId));
        if ($actionId === '') {
            return null;
        }

        foreach (self::all() as $protocol) {
            if (in_array($actionId, $protocol['applies_to_actions'] ?? [], true)) {
                return $protocol;
            }
        }

        return null;
    }

    public static function compactList(): array
    {
        $items = [];
        foreach (self::all() as $protocol) {
            $items[] = [
                'id' => (string) ($protocol['id'] ?? ''),
                'title' => (string) ($protocol['title'] ?? ''),
                'domains' => array_values(array_map('strval', (array) ($protocol['domains'] ?? []))),
                'applies_to_actions' => array_values(array_map('strval', (array) ($protocol['applies_to_actions'] ?? []))),
                'preflight_reads' => array_values(array_map('strval', (array) ($protocol['preflight_reads'] ?? []))),
                'post_actions' => array_values(array_map(
                    static fn(array $step): array => [
                        'id' => (string) ($step['id'] ?? ''),
                        'mode' => (string) ($step['mode'] ?? 'best_effort'),
                        'requires_profile_entity' => (bool) ($step['requires_profile_entity'] ?? false),
                    ],
                    array_values(array_filter((array) ($protocol['post_actions'] ?? []), 'is_array'))
                )),
                'coherence_rules' => array_values(array_map('strval', (array) ($protocol['coherence_rules'] ?? []))),
            ];
        }

        return $items;
    }
}
