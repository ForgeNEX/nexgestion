UPDATE core_triggers
SET action = 'run_escalation',
    action_params_json = '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Tarea vencida: {title} ({due_at})","href":"router.php?view=tareas&modo=lista","user_id":"{assigned_user_id}","skip_push":1}},{"action":"send_push_notification","delay_minutes":15,"params":{"title":"Tarea vencida","body":"Seguimos sin respuesta sobre {title}","href":"router.php?view=tareas&modo=lista","user_id":"{assigned_user_id}","type":"warning","_refresh_entity":"task"}},{"action":"escalate_task","delay_minutes":120,"params":{"task_id":"{task_id}","priority":"alta","_refresh_entity":"task"}}]}'
WHERE name = 'Sistema: avisar tarea vencida'
  AND is_system = 1;
