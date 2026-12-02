CREATE TABLE IF NOT EXISTS es_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    category ENUM('newsletter','promocion','bienvenida','evento','otro') NOT NULL DEFAULT 'otro',
    creation_mode ENUM('brand','url','image') NOT NULL DEFAULT 'brand',
    brand_name VARCHAR(190) NULL,
    subject_line VARCHAR(190) NULL,
    html_content LONGTEXT NOT NULL,
    colors_json TEXT NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_es_templates_user (created_by_user_id),
    KEY idx_es_templates_category (category),
    KEY idx_es_templates_mode (creation_mode),
    KEY idx_es_templates_created (created_at),
    CONSTRAINT fk_es_templates_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS es_custom_formats (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    width_px INT UNSIGNED NOT NULL DEFAULT 600,
    height_px INT UNSIGNED NULL,
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_es_formats_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
