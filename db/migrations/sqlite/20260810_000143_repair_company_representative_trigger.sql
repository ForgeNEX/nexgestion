UPDATE core_triggers
SET condition_json = json_object(
        'client_type', 'empresa',
        'representative_count', 0
    ),
    action_params_json = CASE
        WHEN json_extract(action_params_json, '$.href') = 'admin.php?view=clientes&modo=detalle&id={id}'
            THEN json_set(action_params_json, '$.href', 'router.php?view=clientes&modo=detalle&id={id}')
        ELSE action_params_json
    END,
    updated_at = CURRENT_TIMESTAMP
WHERE name = 'Preset - Empresa sin representante'
  AND event = 'after_client_create'
  AND action = 'send_notification'
  AND json_extract(condition_json, '$.field') = 'client_type'
  AND json_extract(condition_json, '$.operator') = 'eq'
  AND json_extract(condition_json, '$.value') = 'empresa';
