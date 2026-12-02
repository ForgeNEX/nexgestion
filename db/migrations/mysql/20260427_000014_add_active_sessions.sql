CREATE TABLE IF NOT EXISTS active_sessions (
    session_id   VARCHAR(190) NOT NULL PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    ip           VARCHAR(64) NULL,
    user_agent   VARCHAR(255) NULL,
    started_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expired_at   DATETIME NULL,
    CONSTRAINT fk_active_sessions_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    INDEX idx_active_sessions_user (user_id),
    INDEX idx_active_sessions_seen (last_seen_at),
    INDEX idx_active_sessions_expired (expired_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
