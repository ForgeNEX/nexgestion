CREATE TABLE IF NOT EXISTS jobs (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue        VARCHAR(100)  NOT NULL DEFAULT 'default',
    payload      LONGTEXT      NOT NULL,
    attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
    available_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reserved_at  DATETIME      NULL,
    failed_at    DATETIME      NULL,
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_jobs_queue_available (queue, available_at),
    INDEX idx_jobs_reserved (reserved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS failed_jobs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue      VARCHAR(100) NOT NULL DEFAULT 'default',
    payload    LONGTEXT     NOT NULL,
    exception  LONGTEXT     NULL,
    failed_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
