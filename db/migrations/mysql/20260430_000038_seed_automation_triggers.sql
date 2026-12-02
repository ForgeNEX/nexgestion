INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: avisar tarea vencida',
    'task.overdue',
    NULL,
    'run_escalation',
    '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Tarea vencida: {title} ({due_at})","href":"router.php?view=tareas&modo=lista","user_id":"{assigned_user_id}","skip_push":1}},{"action":"send_push_notification","delay_minutes":15,"params":{"title":"Tarea vencida","body":"Seguimos sin respuesta sobre {title}","href":"router.php?view=tareas&modo=lista","user_id":"{assigned_user_id}","type":"warning"}},{"action":"create_task","delay_minutes":120,"params":{"title":"Escalar tarea vencida: {title}","description":"No hubo reacción tras el aviso inicial. Revisar seguimiento manual.","status":"por_hacer","priority":"alta","client_id":"{client_id}","prospect_id":"{prospect_id}","created_by_user_id":"{assigned_user_id}"}}]}',
    10,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: avisar tarea vencida'
);

INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: recomendar seguimiento de lead inactivo',
    'prospect.inactive_72h',
    NULL,
    'run_escalation',
    '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Lead sin actividad 72h: {prospect_name}. Siguiente acción: {recommended_action}","href":"router.php?view=prospectos&modo=detalle&id={prospect_id}","skip_push":1}},{"action":"create_task","delay_minutes":60,"params":{"title":"Reactivar lead inactivo: {prospect_name}","description":"Lead sin actividad 72h. Acción sugerida: {recommended_action}","status":"por_hacer","priority":"alta","prospect_id":"{prospect_id}"}}]}',
    10,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: recomendar seguimiento de lead inactivo'
);

INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: triage ticket nuevo',
    'ticket.created',
    NULL,
    'run_escalation',
    '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"type":"info","message":"Ticket nuevo: {ticket_subject}","href":"router.php?view=tickets_view&id={ticket_id}","user_id":"{created_by_user_id}","skip_push":1}},{"action":"email_send_smtp","delay_minutes":0,"params":{"to":"{ticket_client_email}","subject":"Hemos recibido tu ticket #{ticket_id}","body":"Hola {ticket_client_name},\\n\\nHemos recibido tu solicitud: {ticket_subject}. Nuestro equipo la está revisando.","is_html":0}},{"action":"create_task","delay_minutes":45,"params":{"title":"Revisar ticket nuevo #{ticket_id}: {ticket_subject}","description":"Ticket entrante pendiente de primera acción.\\nCliente: {ticket_client_name}\\nCanal: {ticket_source}\\nPrioridad: {ticket_priority}","status":"por_hacer","priority":"alta","client_id":"{client_id}","created_by_user_id":"{created_by_user_id}"}}]}',
    15,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: triage ticket nuevo'
);

INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: escalar respuesta de cliente en ticket',
    'ticket.customer_replied',
    NULL,
    'run_escalation',
    '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Cliente respondió ticket #{ticket_id}: {ticket_subject}","href":"router.php?view=tickets_view&id={ticket_id}","user_id":"{created_by_user_id}","skip_push":1}},{"action":"send_push_notification","delay_minutes":20,"params":{"title":"Ticket reactivado por cliente","body":"Sigue pendiente: {ticket_subject}","href":"router.php?view=tickets_view&id={ticket_id}","user_id":"{created_by_user_id}","type":"warning"}},{"action":"create_task","delay_minutes":90,"params":{"title":"Responder ticket #{ticket_id}: {ticket_subject}","description":"El cliente ha vuelto a escribir y sigue esperando respuesta.\\nCliente: {ticket_client_name}\\nMensaje: {ticket_message}","status":"por_hacer","priority":"alta","client_id":"{client_id}","created_by_user_id":"{created_by_user_id}"}}]}',
    16,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: escalar respuesta de cliente en ticket'
);

INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: seguimiento tras respuesta de staff en ticket',
    'ticket.staff_replied',
    NULL,
    'run_escalation',
    '{"steps":[{"action":"send_notification","delay_minutes":1440,"params":{"type":"warning","message":"Ticket #{ticket_id} sigue a la espera tras tu respuesta: {ticket_subject}","href":"router.php?view=tickets_view&id={ticket_id}","user_id":"{created_by_user_id}","skip_push":1,"_refresh_entity":"ticket","_only_if_ticket_status_in":["answered_staff"]}},{"action":"create_task","delay_minutes":2880,"params":{"title":"Cerrar o reactivar ticket #{ticket_id}: {ticket_subject}","description":"Han pasado 48h desde la última respuesta del staff y el ticket sigue en espera.\\nCliente: {ticket_client_name}\\nEstado actual: {ticket_status}\\nRevisar si procede cierre, recordatorio o nueva acción.","status":"por_hacer","priority":"media","client_id":"{client_id}","created_by_user_id":"{created_by_user_id}","_refresh_entity":"ticket","_only_if_ticket_status_in":["answered_staff"]}}]}',
    17,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: seguimiento tras respuesta de staff en ticket'
);
