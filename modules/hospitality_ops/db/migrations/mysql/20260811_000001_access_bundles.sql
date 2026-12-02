CREATE TABLE IF NOT EXISTS res_access_bundles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    unit_id BIGINT UNSIGNED NOT NULL,
    provider_key VARCHAR(80) NOT NULL DEFAULT 'ttlock',
    credential_label VARCHAR(190) NOT NULL,
    code_hash VARCHAR(64) NULL,
    code_last4 VARCHAR(8) NULL,
    valid_from DATETIME NOT NULL,
    valid_until DATETIME NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'pending',
    last_error TEXT NULL,
    activated_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_res_access_bundles_reservation (reservation_id),
    INDEX idx_res_access_bundles_status (status),
    INDEX idx_res_access_bundles_unit (unit_id),
    CONSTRAINT fk_res_access_bundles_reservation FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE,
    CONSTRAINT fk_res_access_bundles_property FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    CONSTRAINT fk_res_access_bundles_unit FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS res_access_bundle_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bundle_id BIGINT UNSIGNED NOT NULL,
    access_device_id BIGINT UNSIGNED NOT NULL,
    access_credential_id BIGINT UNSIGNED NULL,
    device_role VARCHAR(40) NOT NULL DEFAULT 'unit',
    status VARCHAR(40) NOT NULL DEFAULT 'pending',
    external_credential_id VARCHAR(190) NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_res_access_bundle_items_device (bundle_id, access_device_id),
    INDEX idx_res_access_bundle_items_status (status),
    INDEX idx_res_access_bundle_items_credential (access_credential_id),
    CONSTRAINT fk_res_access_bundle_items_bundle FOREIGN KEY (bundle_id) REFERENCES res_access_bundles(id) ON DELETE CASCADE,
    CONSTRAINT fk_res_access_bundle_items_device FOREIGN KEY (access_device_id) REFERENCES res_access_devices(id) ON DELETE RESTRICT,
    CONSTRAINT fk_res_access_bundle_items_credential FOREIGN KEY (access_credential_id) REFERENCES res_access_credentials(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE res_access_devices ADD COLUMN device_role VARCHAR(40) NOT NULL DEFAULT 'unit';
CREATE INDEX idx_res_access_devices_property_role ON res_access_devices(property_id, device_role);
