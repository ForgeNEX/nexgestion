CREATE TABLE IF NOT EXISTS recurrent_service_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    warning_days INT NOT NULL DEFAULT 30,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE recurrent_service_settings
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE recurrent_service_settings
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

CREATE TABLE IF NOT EXISTS recurrent_service_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    renewal_days INT NOT NULL DEFAULT 365,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE recurrent_service_categories
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE recurrent_service_categories
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT;

CREATE TABLE IF NOT EXISTS recurrent_services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    service_name VARCHAR(180) NOT NULL,
    purchased_at DATE NOT NULL,
    expires_at DATE NOT NULL,
    renewal_days INT NOT NULL DEFAULT 365,
    price_amount DECIMAL(10,2) NULL,
    status ENUM('activo','vencido','cancelado') NOT NULL DEFAULT 'activo',
    notes TEXT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_recurrent_services_client (client_id),
    KEY idx_recurrent_services_expires (expires_at),
    KEY idx_recurrent_services_status (status),
    CONSTRAINT fk_recurrent_services_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_recurrent_services_category FOREIGN KEY (category_id) REFERENCES recurrent_service_categories(id),
    CONSTRAINT fk_recurrent_services_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

INSERT INTO recurrent_service_settings (warning_days)
SELECT 30
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_settings);

INSERT INTO recurrent_service_categories (name, renewal_days, is_active, sort_order)
SELECT 'Dominio', 365, 1, 10
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_categories WHERE LOWER(name) = 'dominio');

INSERT INTO recurrent_service_categories (name, renewal_days, is_active, sort_order)
SELECT 'Hosting', 365, 1, 20
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_categories WHERE LOWER(name) = 'hosting');

INSERT INTO recurrent_service_categories (name, renewal_days, is_active, sort_order)
SELECT 'Web', 365, 1, 30
WHERE NOT EXISTS (SELECT 1 FROM recurrent_service_categories WHERE LOWER(name) = 'web');
