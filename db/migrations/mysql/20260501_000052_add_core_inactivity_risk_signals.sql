CREATE TABLE IF NOT EXISTS core_inactivity_risk_signals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_type VARCHAR(30) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    risk_level VARCHAR(20) NOT NULL DEFAULT 'none',
    days_inactive INT UNSIGNED NOT NULL DEFAULT 0,
    last_touch_at DATETIME NULL,
    last_emitted_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inactivity_entity (entity_type, entity_id),
    KEY idx_inactivity_risk_level (risk_level),
    KEY idx_inactivity_updated_at (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: riesgo de inactividad cliente',
    'on_client_inactivity_risk',
    NULL,
    'run_escalation',
    '{"steps":[{"action":"refresh_client_health","delay_minutes":0,"params":{"client_id":"{client_id}"}},{"action":"send_notification","delay_minutes":0,"params":{"type":"warning","message":"Cliente con riesgo de inactividad ({risk_level}) {days_inactive}d: {client_name}","href":"router.php?view=clientes&modo=detalle&id={client_id}","user_id":"{assigned_user_id}","skip_push":1}},{"action":"create_task","delay_minutes":240,"params":{"title":"Reactivar cliente inactivo: {client_name}","description":"Cliente con riesgo {risk_level} y {days_inactive} días sin movimiento. Revisar recuperación.","status":"por_hacer","priority":"alta","client_id":"{client_id}","created_by_user_id":"{assigned_user_id}"}}]}',
    20,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: riesgo de inactividad cliente'
);

INSERT INTO core_triggers (name, event, condition_json, action, action_params_json, priority, is_system, is_active)
SELECT
    'Sistema: riesgo de inactividad prospecto',
    'on_prospect_inactivity_risk',
    NULL,
    'send_notification',
    '{"type":"warning","message":"Prospecto con riesgo de inactividad ({risk_level}) {days_inactive}d: {entity_id}","href":"router.php?view=prospectos&modo=detalle&id={entity_id}"}',
    20,
    1,
    1
WHERE NOT EXISTS (
    SELECT 1 FROM core_triggers WHERE name = 'Sistema: riesgo de inactividad prospecto'
);
