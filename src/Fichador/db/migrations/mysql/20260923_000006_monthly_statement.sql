ALTER TABLE time_clock_staff ADD COLUMN is_part_time TINYINT(1) NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS time_clock_monthly_statement (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    work_month CHAR(7) NOT NULL,
    observed_minutes INT NOT NULL,
    ordinary_minutes INT NOT NULL,
    complementary_minutes INT NOT NULL,
    source_hash CHAR(64) NOT NULL,
    reviewed_by INT NOT NULL,
    reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_time_clock_monthly_statement_user_month (user_id, work_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
