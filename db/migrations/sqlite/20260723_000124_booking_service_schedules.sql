CREATE TABLE IF NOT EXISTS booking_schedules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    work_days TEXT NOT NULL DEFAULT '1,2,3,4,5',
    start_time TEXT NOT NULL DEFAULT '09:00:00',
    end_time TEXT NOT NULL DEFAULT '18:00:00',
    timezone TEXT NOT NULL DEFAULT 'Europe/Madrid',
    is_default INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_booking_schedules_default ON booking_schedules(is_default);
CREATE INDEX IF NOT EXISTS idx_booking_schedules_active ON booking_schedules(is_active);

INSERT INTO booking_schedules (name, work_days, start_time, end_time, timezone, is_default, is_active)
SELECT
    'Horario general',
    COALESCE(NULLIF(work_days, ''), '1,2,3,4,5'),
    COALESCE(start_time, '09:00:00'),
    COALESCE(end_time, '18:00:00'),
    COALESCE(NULLIF(timezone, ''), 'Europe/Madrid'),
    1,
    1
FROM mod_booking_settings
WHERE NOT EXISTS (SELECT 1 FROM booking_schedules)
LIMIT 1;

INSERT INTO booking_schedules (name, work_days, start_time, end_time, timezone, is_default, is_active)
SELECT 'Horario general', '1,2,3,4,5', '09:00:00', '18:00:00', 'Europe/Madrid', 1, 1
WHERE NOT EXISTS (SELECT 1 FROM booking_schedules);

ALTER TABLE mod_booking_services ADD COLUMN schedule_id INTEGER NULL;
ALTER TABLE booking_services ADD COLUMN schedule_id INTEGER NULL;

CREATE INDEX IF NOT EXISTS idx_mod_booking_services_schedule ON mod_booking_services(schedule_id);
CREATE INDEX IF NOT EXISTS idx_booking_services_schedule ON booking_services(schedule_id);

UPDATE mod_booking_services
SET schedule_id = (SELECT id FROM booking_schedules WHERE is_default = 1 ORDER BY id ASC LIMIT 1)
WHERE schedule_id IS NULL;

UPDATE booking_services
SET schedule_id = COALESCE(
    (SELECT ms.schedule_id FROM mod_booking_services ms WHERE ms.id = booking_services.legacy_service_id LIMIT 1),
    (SELECT id FROM booking_schedules WHERE is_default = 1 ORDER BY id ASC LIMIT 1)
)
WHERE schedule_id IS NULL;
