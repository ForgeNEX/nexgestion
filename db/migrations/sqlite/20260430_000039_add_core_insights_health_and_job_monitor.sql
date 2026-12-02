CREATE TABLE IF NOT EXISTS client_health_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL UNIQUE,
    score INTEGER NOT NULL DEFAULT 0,
    audit_score INTEGER NOT NULL DEFAULT 0,
    task_score INTEGER NOT NULL DEFAULT 0,
    note_score INTEGER NOT NULL DEFAULT 0,
    calculated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_client_health_score ON client_health_snapshots (score);
CREATE INDEX IF NOT EXISTS idx_client_health_calculated_at ON client_health_snapshots (calculated_at);

CREATE TABLE IF NOT EXISTS job_monitor_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    queue TEXT NOT NULL DEFAULT 'default',
    pending_jobs INTEGER NOT NULL DEFAULT 0,
    failed_jobs INTEGER NOT NULL DEFAULT 0,
    processed_jobs_cycle INTEGER NOT NULL DEFAULT 0,
    oldest_pending_age_seconds INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_job_monitor_queue_created ON job_monitor_snapshots (queue, created_at);
