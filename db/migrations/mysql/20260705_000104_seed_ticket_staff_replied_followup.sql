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
