CREATE TABLE IF NOT EXISTS core_calendar_event_participants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    role_label VARCHAR(80) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_core_calendar_event_user (event_id, user_id),
    KEY idx_core_calendar_event_participants_user (user_id),
    CONSTRAINT fk_core_calendar_event_participants_event FOREIGN KEY (event_id) REFERENCES core_calendar_events(id) ON DELETE CASCADE,
    CONSTRAINT fk_core_calendar_event_participants_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;