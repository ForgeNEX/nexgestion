UPDATE core_triggers
SET action = 'run_escalation',
    action_params_json = '{"steps":[{"action":"refresh_client_health","delay_minutes":0,"params":{"client_id":"{client_id}"}},{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Cliente con riesgo de inactividad ({risk_level}) {days_inactive}d: {client_name}","href":"router.php?view=clientes&modo=detalle&id={client_id}","user_id":"{assigned_user_id}","skip_push":1}},{"action":"create_task","delay_minutes":240,"params":{"title":"Reactivar cliente inactivo: {client_name}","description":"Cliente con riesgo {risk_level} y {days_inactive} días sin movimiento. Revisar recuperación.","status":"por_hacer","priority":"alta","client_id":"{client_id}","created_by_user_id":"{assigned_user_id}"}}]}'
WHERE name = 'Sistema: riesgo de inactividad cliente'
  AND is_system = 1;
