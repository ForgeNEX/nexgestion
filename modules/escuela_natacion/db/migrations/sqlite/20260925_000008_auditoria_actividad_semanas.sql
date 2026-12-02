-- Actividad reciente (historial de acciones), disponibilidad del profesor por semana
-- y asignaciones forzadas del cribado (excedentes).

CREATE TABLE IF NOT EXISTS mod_swim_activity_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_type TEXT NOT NULL,
    message TEXT NOT NULL,
    payload_json TEXT NULL,
    period_id INTEGER NULL,
    user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_swim_activity_created ON mod_swim_activity_log (created_at);

CREATE TABLE IF NOT EXISTS mod_swim_teacher_week_overrides (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    week_start TEXT NOT NULL,
    day TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    start_time TEXT NULL,
    end_time TEXT NULL,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(period_id, user_id, week_start, day)
);
CREATE INDEX IF NOT EXISTS idx_swim_week_overrides ON mod_swim_teacher_week_overrides (user_id, week_start);

ALTER TABLE mod_swim_cribado_assignments ADD COLUMN forced INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_swim_cribado_assignments ADD COLUMN force_reason TEXT NULL;
