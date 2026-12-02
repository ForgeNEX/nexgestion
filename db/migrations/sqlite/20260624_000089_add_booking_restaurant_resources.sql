CREATE TABLE IF NOT EXISTS booking_resource_groups (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    profile_code TEXT NOT NULL DEFAULT 'restaurant',
    name TEXT NOT NULL,
    slug TEXT NOT NULL,
    color TEXT NOT NULL DEFAULT 'emerald',
    sort_order INTEGER NOT NULL DEFAULT 100,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_booking_resource_groups_slug_profile ON booking_resource_groups(profile_code, slug);
CREATE INDEX IF NOT EXISTS idx_booking_resource_groups_profile ON booking_resource_groups(profile_code);
CREATE INDEX IF NOT EXISTS idx_booking_resource_groups_active ON booking_resource_groups(is_active);

CREATE TABLE IF NOT EXISTS booking_resources (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    profile_code TEXT NOT NULL DEFAULT 'restaurant',
    group_id INTEGER NULL,
    name TEXT NOT NULL,
    slug TEXT NOT NULL,
    capacity INTEGER NOT NULL DEFAULT 2,
    status TEXT NOT NULL DEFAULT 'available',
    color TEXT NOT NULL DEFAULT 'emerald',
    sort_order INTEGER NOT NULL DEFAULT 100,
    is_active INTEGER NOT NULL DEFAULT 1,
    meta_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (group_id) REFERENCES booking_resource_groups(id) ON DELETE SET NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_booking_resources_slug_profile ON booking_resources(profile_code, slug);
CREATE INDEX IF NOT EXISTS idx_booking_resources_profile ON booking_resources(profile_code);
CREATE INDEX IF NOT EXISTS idx_booking_resources_group ON booking_resources(group_id);
CREATE INDEX IF NOT EXISTS idx_booking_resources_active ON booking_resources(is_active);

ALTER TABLE booking_reservations ADD COLUMN resource_id INTEGER NULL REFERENCES booking_resources(id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_booking_reservations_resource ON booking_reservations(resource_id);
