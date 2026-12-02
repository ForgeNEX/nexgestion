CREATE TABLE IF NOT EXISTS module_schema_migrations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    module_slug VARCHAR(120) NOT NULL,
    filename VARCHAR(255) NOT NULL,
    checksum VARCHAR(64) NULL,
    executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(20) NOT NULL DEFAULT 'applied',
    error_message TEXT NULL,
    last_attempted_at DATETIME NULL,
    UNIQUE KEY uq_module_schema_migration (module_slug, filename)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

