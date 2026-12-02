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
