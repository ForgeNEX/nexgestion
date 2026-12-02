UPDATE core_triggers
SET action = 'run_escalation',
    action_params_json = '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Tarea vencida: {title} ({due_at})","href":"router.php?view=tareas&modo=lista","user_id":"{assigned_user_id}","skip_push":1}},{"action":"send_push_notification","delay_minutes":15,"params":{"title":"Tarea vencida","body":"Seguimos sin respuesta sobre {title}","href":"router.php?view=tareas&modo=lista","user_id":"{assigned_user_id}","type":"warning"}},{"action":"create_task","delay_minutes":120,"params":{"title":"Escalar tarea vencida: {title}","description":"No hubo reacción tras el aviso inicial. Revisar seguimiento manual.","status":"por_hacer","priority":"alta","client_id":"{client_id}","prospect_id":"{prospect_id}","created_by_user_id":"{assigned_user_id}","source_type":"automation_task_overdue","source_id":"{task_id}"}}]}'
WHERE name = 'Sistema: avisar tarea vencida'
  AND is_system = 1;
