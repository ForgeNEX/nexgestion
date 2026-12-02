CREATE TABLE IF NOT EXISTS core_trigger_runs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    execution_id TEXT NOT NULL,
    event_name TEXT NOT NULL,
    trigger_id INTEGER NULL,
    action_name TEXT NULL,
    status TEXT NOT NULL DEFAULT 'executed',
    message TEXT NULL,
    depth INTEGER NOT NULL DEFAULT 0,
    context_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_trigger_runs_execution
    ON core_trigger_runs (execution_id);

CREATE INDEX IF NOT EXISTS idx_trigger_runs_event_created
    ON core_trigger_runs (event_name, created_at);

CREATE INDEX IF NOT EXISTS idx_trigger_runs_status_created
    ON core_trigger_runs (status, created_at);
