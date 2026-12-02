CREATE TABLE IF NOT EXISTS time_clock_absences (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    absence_type TEXT NOT NULL,
    start_date TEXT NOT NULL,
    end_date TEXT NOT NULL,
    notes TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    reviewed_by INTEGER NULL,
    reviewed_at TEXT NULL,
    review_notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
ALTER TABLE time_clock_absences ADD COLUMN start_time TEXT NULL;
ALTER TABLE time_clock_absences ADD COLUMN end_time TEXT NULL;
