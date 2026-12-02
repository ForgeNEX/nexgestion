-- Índice para el agregado de tiempo de respuesta de leads del Dashboard.
CREATE INDEX IF NOT EXISTS idx_core_audit_resource_event_created
    ON core_audit_log (resource_type, event_name, created_at);
