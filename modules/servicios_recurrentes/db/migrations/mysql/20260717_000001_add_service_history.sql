CREATE TABLE IF NOT EXISTS recurrent_service_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    payload_json JSON NULL,
    changed_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_recurrent_service_history_service (service_id),
    KEY idx_recurrent_service_history_event (event_type),
    KEY idx_recurrent_service_history_created (created_at),
    CONSTRAINT fk_recurrent_service_history_service FOREIGN KEY (service_id) REFERENCES recurrent_services(id) ON DELETE CASCADE,
    CONSTRAINT fk_recurrent_service_history_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
