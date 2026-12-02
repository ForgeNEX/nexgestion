CREATE TABLE IF NOT EXISTS reminder_dispatches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reminder_scope VARCHAR(64) NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    window_key VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reminder_dispatches_scope_entity_window (reminder_scope, entity_id, window_key),
    KEY idx_reminder_dispatches_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
