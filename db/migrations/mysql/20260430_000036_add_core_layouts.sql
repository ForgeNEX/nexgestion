CREATE TABLE IF NOT EXISTS core_layouts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope VARCHAR(80) NOT NULL,
    scope_entity_id INT UNSIGNED NOT NULL DEFAULT 0,
    user_id INT UNSIGNED NULL,
    group_id INT UNSIGNED NULL,
    breakpoint VARCHAR(16) NOT NULL DEFAULT 'desktop',
    layout_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_core_layouts_scope_target (scope, scope_entity_id, user_id, group_id, breakpoint),
    KEY idx_core_layouts_scope (scope, scope_entity_id),
    KEY idx_core_layouts_user (user_id),
    KEY idx_core_layouts_group (group_id),
    CONSTRAINT fk_core_layouts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_core_layouts_group FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;