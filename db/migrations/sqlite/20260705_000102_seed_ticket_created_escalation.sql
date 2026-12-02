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
