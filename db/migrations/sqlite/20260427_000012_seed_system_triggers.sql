INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: tarea de seguimiento en alta cliente',
    'after_client_create',
    NULL,
    'create_task',
    '{"title":"Seguimiento de cliente {name}","description":"Trigger del sistema tras alta de cliente.","status":"por_hacer","priority":"media"}',
    20,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: tarea de seguimiento en alta cliente'
);

INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: aviso de conversión de prospecto',
    'on_prospect_converted',
    NULL,
    'send_notification',
    '{"type":"success","message":"Prospecto convertido: {prospect_name} -> {client_name}","href":"router.php?view=clientes&modo=detalle&id={client_id}"}',
    30,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: aviso de conversión de prospecto'
);
