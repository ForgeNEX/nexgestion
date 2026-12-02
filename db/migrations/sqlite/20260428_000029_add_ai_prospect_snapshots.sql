CREATE TABLE IF NOT EXISTS ai_prospect_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    prospect_id INTEGER NOT NULL,
    context_hash TEXT NOT NULL,
    summary_short TEXT NULL,
    summary_full TEXT NULL,
    next_actions_json TEXT NULL,
    provider TEXT NOT NULL DEFAULT 'deepseek',
    model TEXT NOT NULL DEFAULT 'deepseek-chat',
    tokens_in INTEGER NOT NULL DEFAULT 0,
    tokens_out INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_ai_prospect_snapshots_prospect ON ai_prospect_snapshots(prospect_id);
CREATE INDEX IF NOT EXISTS idx_ai_prospect_snapshots_hash ON ai_prospect_snapshots(context_hash);

