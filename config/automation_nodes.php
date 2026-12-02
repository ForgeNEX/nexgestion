<?php
/**
 * Registro base de nodos del automatizador visual.
 * Módulos externos pueden ampliar vía manifest.json -> "automation_nodes".
 */
return [
    [
        'key' => 'trigger_event',
        'type' => 'trigger',
        'title' => 'Disparador: evento',
        'tags' => ['disparador', 'trigger', 'evento'],
        'defaults' => ['event' => 'after_client_create'],
    ],
    [
        'key' => 'condition_if',
        'type' => 'condition',
        'title' => 'Condición IF',
        'tags' => ['condicion', 'if', 'filtro'],
        'defaults' => ['field' => '', 'operator' => 'eq', 'value' => ''],
    ],
    [
        'key' => 'action_send_notification',
        'type' => 'action',
        'title' => 'Acción: enviar notificación',
        'tags' => ['accion', 'notificacion', 'aviso'],
        'defaults' => [
            'action' => 'send_notification',
            'params_json' => '{"message":"Nuevo cliente: {name}","type":"info"}',
        ],
    ],
    [
        'key' => 'action_create_task',
        'type' => 'action',
        'title' => 'Acción: crear tarea',
        'tags' => ['accion', 'tarea', 'seguimiento'],
        'defaults' => [
            'action' => 'create_task',
            'params_json' => '{"title":"Seguimiento automático: {name}","status":"por_hacer","priority":"media"}',
        ],
    ],
    [
        'key' => 'action_escalate_task',
        'type' => 'action',
        'title' => 'Acción: escalar tarea existente',
        'tags' => ['accion', 'tarea', 'escalado', 'deduplicacion'],
        'defaults' => [
            'action' => 'escalate_task',
            'params_json' => '{"task_id":"{task_id}","priority":"alta","escalation_due_minutes":120}',
        ],
    ],
    [
        'key' => 'action_assign_client_tag',
        'type' => 'action',
        'title' => 'Acción: asignar etiqueta cliente',
        'tags' => ['accion', 'cliente', 'etiqueta'],
        'defaults' => [
            'action' => 'assign_client_tag',
            'params_json' => '{"tag_name":"vip","tag_color":"#3B82F6"}',
        ],
    ],
    [
        'key' => 'action_emit_event',
        'type' => 'action',
        'title' => 'Acción: emitir evento',
        'tags' => ['accion', 'evento', 'encadenado'],
        'defaults' => [
            'action' => 'emit_event',
            'params_json' => '{"event":"task.overdue"}',
        ],
    ],
    [
        'key' => 'action_ticket_set_status',
        'type' => 'action',
        'title' => 'Acción: ticket cambiar estado',
        'tags' => ['accion', 'ticket', 'estado', 'soporte'],
        'defaults' => [
            'action' => 'ticket_set_status',
            'params_json' => '{"status":"answered_staff"}',
        ],
    ],
    [
        'key' => 'action_prospect_set_status',
        'type' => 'action',
        'title' => 'Acción: lead cambiar estado',
        'tags' => ['accion', 'lead', 'prospecto', 'estado'],
        'defaults' => [
            'action' => 'prospect_set_status',
            'params_json' => '{"status":"contactado"}',
        ],
    ],
    [
        'key' => 'action_update_client_stage',
        'type' => 'action',
        'title' => 'Acción: cliente cambiar etapa',
        'tags' => ['accion', 'cliente', 'etapa', 'pipeline'],
        'defaults' => [
            'action' => 'update_client_stage',
            'params_json' => '{"stage":"cliente_activo"}',
        ],
    ],
    [
        'key' => 'action_create_client_note',
        'type' => 'action',
        'title' => 'Acción: crear nota en cliente',
        'tags' => ['accion', 'cliente', 'nota', 'seguimiento'],
        'defaults' => [
            'action' => 'create_client_note',
            'params_json' => '{"content":"Seguimiento automático: {name}","category":"general"}',
        ],
    ],
    [
        'key' => 'action_fire_webhook',
        'type' => 'action',
        'title' => 'Acción: disparar webhook',
        'tags' => ['accion', 'webhook', 'api', 'integracion'],
        'defaults' => [
            'action' => 'fire_webhook',
            'params_json' => '{"event":"trigger.custom","url":"https://example.com/webhook"}',
        ],
    ],
    [
        'key' => 'action_email_send_smtp',
        'type' => 'action',
        'title' => 'Acción: enviar correo SMTP',
        'tags' => ['accion', 'email', 'smtp', 'notificacion'],
        'defaults' => [
            'action' => 'email_send_smtp',
            'params_json' => '{"to":"{email}","subject":"Seguimiento automático","body":"Hola {name}, te contactamos por este evento.","is_html":0}',
        ],
    ],
    [
        'key' => 'action_refresh_client_health',
        'type' => 'action',
        'title' => 'Acción: recalcular health score',
        'tags' => ['accion', 'cliente', 'health', 'score'],
        'defaults' => [
            'action' => 'refresh_client_health',
            'params_json' => '{}',
        ],
    ],
];
