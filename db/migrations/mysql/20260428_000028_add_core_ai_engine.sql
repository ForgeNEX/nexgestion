CREATE TABLE IF NOT EXISTS ai_customer_snapshots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    context_hash CHAR(64) NOT NULL,
    summary_short VARCHAR(255) NULL,
    summary_full MEDIUMTEXT NULL,
    next_actions_json JSON NULL,
    provider VARCHAR(120) NOT NULL DEFAULT 'deepseek',
    model VARCHAR(120) NOT NULL DEFAULT 'deepseek-chat',
    tokens_in INT UNSIGNED NOT NULL DEFAULT 0,
    tokens_out INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ai_snapshots_client (client_id),
    KEY idx_ai_snapshots_hash (context_hash),
    CONSTRAINT fk_ai_snapshot_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (`key`, `value`)
SELECT 'ai_enabled', '0'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'ai_enabled');

INSERT INTO settings (`key`, `value`)
SELECT 'ai_provider', 'deepseek'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'ai_provider');

INSERT INTO settings (`key`, `value`)
SELECT 'ai_base_url', 'https://api.deepseek.com'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'ai_base_url');

INSERT INTO settings (`key`, `value`)
SELECT 'ai_model', 'deepseek-chat'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'ai_model');

INSERT INTO settings (`key`, `value`)
SELECT 'ai_api_key', ''
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'ai_api_key');

INSERT INTO settings (`key`, `value`)
SELECT 'ai_features_json', '{"customer_summary":true,"prospect_summary":true,"ticket_summary":true}'
WHERE NOT EXISTS (SELECT 1 FROM settings WHERE `key` = 'ai_features_json');
