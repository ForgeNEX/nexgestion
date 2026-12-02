CREATE TABLE IF NOT EXISTS core_intranet_posts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(190) NOT NULL,
    excerpt VARCHAR(400) NULL,
    content LONGTEXT NULL,
    content_json LONGTEXT NULL,
    cover_media_id INT UNSIGNED NULL,
    cover_url VARCHAR(255) NULL,
    link_url VARCHAR(255) NULL,
    bg_color VARCHAR(20) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    published_at DATETIME NULL,
    created_by_user_id INT UNSIGNED NULL,
    updated_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_core_intranet_posts_status (status),
    KEY idx_core_intranet_posts_published (published_at),
    KEY idx_core_intranet_posts_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_intranet_layouts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    scope_key VARCHAR(64) NOT NULL DEFAULT 'main',
    group_id INT UNSIGNED NULL,
    user_id INT UNSIGNED NULL,
    layout_json LONGTEXT NOT NULL,
    updated_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_core_intranet_layout_scope (scope_key, group_id, user_id),
    KEY idx_core_intranet_layouts_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
