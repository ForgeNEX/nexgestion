CREATE TABLE IF NOT EXISTS email_campaign_suppressions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    reason_key TEXT NOT NULL,
    source_provider TEXT NULL,
    source_event TEXT NULL,
    source_campaign_id INTEGER NULL,
    notes TEXT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (email)
);

CREATE INDEX IF NOT EXISTS idx_ecs_active ON email_campaign_suppressions(is_active);
CREATE INDEX IF NOT EXISTS idx_ecs_reason ON email_campaign_suppressions(reason_key);
CREATE INDEX IF NOT EXISTS idx_ecs_campaign ON email_campaign_suppressions(source_campaign_id);
