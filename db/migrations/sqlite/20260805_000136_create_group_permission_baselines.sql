CREATE TABLE IF NOT EXISTS core_group_permission_baselines (
    group_id INTEGER PRIMARY KEY,
    source_group_id INTEGER NULL,
    source_group_name TEXT NOT NULL,
    snapshot_json TEXT NOT NULL,
    baseline_type TEXT NOT NULL DEFAULT 'initial_copy',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_group_permission_baselines_source
    ON core_group_permission_baselines (source_group_id);
