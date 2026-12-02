CREATE TABLE IF NOT EXISTS booking_schedules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    work_days VARCHAR(50) NOT NULL DEFAULT '1,2,3,4,5' COMMENT '1=Lun, 7=Dom',
    start_time TIME NOT NULL DEFAULT '09:00:00',
    end_time TIME NOT NULL DEFAULT '18:00:00',
    timezone VARCHAR(100) NOT NULL DEFAULT 'Europe/Madrid',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_booking_schedules_default (is_default),
    KEY idx_booking_schedules_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

ALTER TABLE mod_booking_services
    ADD COLUMN IF NOT EXISTS schedule_id INT UNSIGNED NULL AFTER sort_order;

ALTER TABLE booking_services
    ADD COLUMN IF NOT EXISTS schedule_id INT UNSIGNED NULL AFTER profile_code;

CREATE INDEX IF NOT EXISTS idx_mod_booking_services_schedule ON mod_booking_services(schedule_id);
CREATE INDEX IF NOT EXISTS idx_booking_services_schedule ON booking_services(schedule_id);

UPDATE mod_booking_services
SET schedule_id = (SELECT id FROM booking_schedules WHERE is_default = 1 ORDER BY id ASC LIMIT 1)
WHERE schedule_id IS NULL;

UPDATE booking_services bs
LEFT JOIN mod_booking_services ms ON ms.id = bs.legacy_service_id
SET bs.schedule_id = COALESCE(ms.schedule_id, (SELECT id FROM booking_schedules WHERE is_default = 1 ORDER BY id ASC LIMIT 1))
WHERE bs.schedule_id IS NULL;
