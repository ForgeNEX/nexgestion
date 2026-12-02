ALTER TABLE time_clock_staff ADD COLUMN is_part_time INTEGER NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS time_clock_monthly_statement (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    work_month TEXT NOT NULL,
    observed_minutes INTEGER NOT NULL,
    ordinary_minutes INTEGER NOT NULL,
    complementary_minutes INTEGER NOT NULL,
    source_hash TEXT NOT NULL,
    reviewed_by INTEGER NOT NULL,
    reviewed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at TEXT NULL,
    UNIQUE(user_id, work_month)
);
