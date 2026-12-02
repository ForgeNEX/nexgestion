UPDATE core_triggers
SET condition_json = JSON_OBJECT(
        'client_type', 'empresa',
        'representative_count', 0
    ),
    action_params_json = CASE
        WHEN JSON_UNQUOTE(JSON_EXTRACT(action_params_json, '$.href')) = 'admin.php?view=clientes&modo=detalle&id={id}'
            THEN JSON_SET(action_params_json, '$.href', 'router.php?view=clientes&modo=detalle&id={id}')
        ELSE action_params_json
    END,
    updated_at = CURRENT_TIMESTAMP
WHERE name = 'Preset - Empresa sin representante'
  AND event = 'after_client_create'
  AND action = 'send_notification'
  AND JSON_UNQUOTE(JSON_EXTRACT(condition_json, '$.field')) = 'client_type'
  AND JSON_UNQUOTE(JSON_EXTRACT(condition_json, '$.operator')) = 'eq'
  AND JSON_UNQUOTE(JSON_EXTRACT(condition_json, '$.value')) = 'empresa';
