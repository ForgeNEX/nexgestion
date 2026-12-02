CREATE TABLE IF NOT EXISTS core_group_permission_baselines (
    group_id INT NOT NULL,
    source_group_id INT NULL,
    source_group_name VARCHAR(255) NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    baseline_type VARCHAR(40) NOT NULL DEFAULT 'initial_copy',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id),
    KEY idx_core_group_permission_baselines_source (source_group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
