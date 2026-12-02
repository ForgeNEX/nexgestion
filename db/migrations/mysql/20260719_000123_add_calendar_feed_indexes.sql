-- Índice para la carga agrupada de participantes del feed de calendario.
SET @sql = IF (
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE()
          AND table_name = 'core_calendar_event_participants'
          AND index_name = 'idx_core_calendar_event_participants_event'
    ),
    'SELECT 1',
    'CREATE INDEX idx_core_calendar_event_participants_event ON core_calendar_event_participants (event_id, user_id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
