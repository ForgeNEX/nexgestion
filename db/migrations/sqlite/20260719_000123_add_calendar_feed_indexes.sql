-- Índice para la carga agrupada de participantes del feed de calendario.
CREATE INDEX IF NOT EXISTS idx_core_calendar_event_participants_event
    ON core_calendar_event_participants (event_id, user_id);
