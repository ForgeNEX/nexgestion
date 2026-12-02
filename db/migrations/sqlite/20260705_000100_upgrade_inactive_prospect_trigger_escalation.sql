UPDATE core_triggers
SET action = 'run_escalation',
    action_params_json = '{"steps":[{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Lead sin actividad 72h: {prospect_name}. Siguiente acción: {recommended_action}","href":"router.php?view=prospectos&modo=detalle&id={prospect_id}","skip_push":1}},{"action":"create_task","delay_minutes":60,"params":{"title":"Reactivar lead inactivo: {prospect_name}","description":"Lead sin actividad 72h. Acción sugerida: {recommended_action}","status":"por_hacer","priority":"alta","prospect_id":"{prospect_id}"}}]}'
WHERE name = 'Sistema: recomendar seguimiento de lead inactivo'
  AND is_system = 1;
