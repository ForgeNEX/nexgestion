CREATE TABLE IF NOT EXISTS booking_resource_groups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    profile_code VARCHAR(64) NOT NULL DEFAULT 'restaurant',
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL,
    color VARCHAR(32) NOT NULL DEFAULT 'emerald',
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_resource_groups_slug_profile (profile_code, slug),
    KEY idx_booking_resource_groups_profile (profile_code),
    KEY idx_booking_resource_groups_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_resources (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    profile_code VARCHAR(64) NOT NULL DEFAULT 'restaurant',
    group_id INT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL,
    capacity INT NOT NULL DEFAULT 2,
    status VARCHAR(32) NOT NULL DEFAULT 'available',
    color VARCHAR(32) NOT NULL DEFAULT 'emerald',
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    meta_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_booking_resources_slug_profile (profile_code, slug),
    KEY idx_booking_resources_profile (profile_code),
    KEY idx_booking_resources_group (group_id),
    KEY idx_booking_resources_active (is_active),
    CONSTRAINT fk_booking_resources_group FOREIGN KEY (group_id) REFERENCES booking_resource_groups(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE booking_reservations
    ADD COLUMN resource_id INT UNSIGNED NULL AFTER service_id,
    ADD KEY idx_booking_reservations_resource (resource_id),
    ADD CONSTRAINT fk_booking_reservations_resource FOREIGN KEY (resource_id) REFERENCES booking_resources(id) ON DELETE SET NULL;
