CREATE TABLE IF NOT EXISTS res_access_bundles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reservation_id INTEGER NOT NULL,
    property_id INTEGER NOT NULL,
    unit_id INTEGER NOT NULL,
    provider_key TEXT NOT NULL DEFAULT 'ttlock',
    credential_label TEXT NOT NULL,
    code_hash TEXT NULL,
    code_last4 TEXT NULL,
    valid_from TEXT NOT NULL,
    valid_until TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    last_error TEXT NULL,
    activated_at TEXT NULL,
    revoked_at TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(reservation_id),
    FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES res_properties(id) ON DELETE RESTRICT,
    FOREIGN KEY (unit_id) REFERENCES res_units(id) ON DELETE RESTRICT
);
CREATE INDEX IF NOT EXISTS idx_res_access_bundles_status ON res_access_bundles(status);
CREATE INDEX IF NOT EXISTS idx_res_access_bundles_unit ON res_access_bundles(unit_id);

CREATE TABLE IF NOT EXISTS res_access_bundle_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    bundle_id INTEGER NOT NULL,
    access_device_id INTEGER NOT NULL,
    access_credential_id INTEGER NULL,
    device_role TEXT NOT NULL DEFAULT 'unit',
    status TEXT NOT NULL DEFAULT 'pending',
    external_credential_id TEXT NULL,
    error_message TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(bundle_id, access_device_id),
    FOREIGN KEY (bundle_id) REFERENCES res_access_bundles(id) ON DELETE CASCADE,
    FOREIGN KEY (access_device_id) REFERENCES res_access_devices(id) ON DELETE RESTRICT,
    FOREIGN KEY (access_credential_id) REFERENCES res_access_credentials(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_res_access_bundle_items_status ON res_access_bundle_items(status);
CREATE INDEX IF NOT EXISTS idx_res_access_bundle_items_credential ON res_access_bundle_items(access_credential_id);

ALTER TABLE res_access_devices ADD COLUMN device_role TEXT NOT NULL DEFAULT 'unit';
CREATE INDEX IF NOT EXISTS idx_res_access_devices_property_role ON res_access_devices(property_id, device_role);
