CREATE TABLE IF NOT EXISTS mod_water_teacher_availability (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL, day_of_week INTEGER NOT NULL,
    start_time TEXT NOT NULL, end_time TEXT NOT NULL,
    valid_from TEXT NOT NULL, valid_until TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1, created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_water_teacher_availability_user ON mod_water_teacher_availability (user_id, is_active);
CREATE INDEX IF NOT EXISTS idx_water_teacher_availability_day ON mod_water_teacher_availability (day_of_week, start_time, end_time);
