-- Índice para el agregado de tiempo de respuesta de leads del Dashboard.
SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'core_audit_log'
          AND index_name = 'idx_core_audit_resource_event_created'
    ),
    'SELECT 1',
    'CREATE INDEX idx_core_audit_resource_event_created ON core_audit_log (resource_type, event_name, created_at)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
