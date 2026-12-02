CREATE TABLE IF NOT EXISTS ai_customer_snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    context_hash TEXT NOT NULL,
    summary_short TEXT NULL,
    summary_full TEXT NULL,
    next_actions_json TEXT NULL,
    provider TEXT NOT NULL DEFAULT 'deepseek',
    model TEXT NOT NULL DEFAULT 'deepseek-chat',
    tokens_in INTEGER NOT NULL DEFAULT 0,
    tokens_out INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_ai_snapshots_client ON ai_customer_snapshots(client_id);
CREATE INDEX IF NOT EXISTS idx_ai_snapshots_hash ON ai_customer_snapshots(context_hash);

INSERT INTO settings (key, value)
SELECT 'ai_enabled', '0'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE key = 'ai_enabled');

INSERT INTO settings (key, value)
SELECT 'ai_provider', 'deepseek'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE key = 'ai_provider');

INSERT INTO settings (key, value)
SELECT 'ai_base_url', 'https://api.deepseek.com'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE key = 'ai_base_url');

INSERT INTO settings (key, value)
SELECT 'ai_model', 'deepseek-chat'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE key = 'ai_model');

INSERT INTO settings (key, value)
SELECT 'ai_api_key', ''
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE key = 'ai_api_key');

INSERT INTO settings (key, value)
SELECT 'ai_features_json', '{"customer_summary":true,"prospect_summary":true,"ticket_summary":true}'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE key = 'ai_features_json');
