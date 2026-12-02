CREATE TABLE IF NOT EXISTS ai_prospect_snapshots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    prospect_id INT UNSIGNED NOT NULL,
    context_hash CHAR(64) NOT NULL,
    summary_short VARCHAR(255) NULL,
    summary_full MEDIUMTEXT NULL,
    next_actions_json JSON NULL,
    provider VARCHAR(120) NOT NULL DEFAULT 'deepseek',
    model VARCHAR(120) NOT NULL DEFAULT 'deepseek-chat',
    tokens_in INT UNSIGNED NOT NULL DEFAULT 0,
    tokens_out INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ai_prospect_snapshots_prospect (prospect_id),
    KEY idx_ai_prospect_snapshots_hash (context_hash),
    CONSTRAINT fk_ai_prospect_snapshot_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
