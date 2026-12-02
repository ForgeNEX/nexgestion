CREATE TABLE IF NOT EXISTS client_health_snapshots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    audit_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    task_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    note_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
    calculated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_client_health_client UNIQUE (client_id),
    CONSTRAINT fk_client_health_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    INDEX idx_client_health_score (score),
    INDEX idx_client_health_calculated_at (calculated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS job_monitor_snapshots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(100) NOT NULL DEFAULT 'default',
    pending_jobs INT UNSIGNED NOT NULL DEFAULT 0,
    failed_jobs INT UNSIGNED NOT NULL DEFAULT 0,
    processed_jobs_cycle INT UNSIGNED NOT NULL DEFAULT 0,
    oldest_pending_age_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_job_monitor_queue_created (queue, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
