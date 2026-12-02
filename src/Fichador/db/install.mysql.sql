CREATE TABLE IF NOT EXISTS time_clock_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    crm_clock_enabled TINYINT(1) NOT NULL DEFAULT 1,
    kiosk_clock_enabled TINYINT(1) NOT NULL DEFAULT 0,
    geolocation_required TINYINT(1) NOT NULL DEFAULT 0,
    max_clock_drift_seconds INT NOT NULL DEFAULT 600,
    workday_start VARCHAR(5) NOT NULL DEFAULT '09:00',
    workday_end VARCHAR(5) NOT NULL DEFAULT '18:00',
    tolerance_minutes INT NOT NULL DEFAULT 10,
    max_accuracy_meters INT NOT NULL DEFAULT 150,
    geofence_enabled TINYINT(1) NOT NULL DEFAULT 0,
    geofence_center_lat DECIMAL(10,7) NULL,
    geofence_center_lng DECIMAL(10,7) NULL,
    geofence_radius_meters INT NOT NULL DEFAULT 150,
    auto_close_enabled TINYINT(1) NOT NULL DEFAULT 0,
    auto_close_time VARCHAR(5) NOT NULL DEFAULT '23:40',
    auto_close_days_back INT NOT NULL DEFAULT 2,
    last_auto_close_date DATE NULL,
    updated_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    legal_name_snapshot VARCHAR(300) NULL,
    legal_document_snapshot VARCHAR(32) NULL,
    legal_identity_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    clock_type ENUM('in', 'out', 'break_start', 'break_end') NOT NULL,
    entry_source VARCHAR(16) NOT NULL DEFAULT 'legacy',
    kiosk_device_id BIGINT UNSIGNED NULL,
    recorded_by INT NULL,
    clocked_at DATETIME NOT NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    latitude DECIMAL(10, 7) NULL,
    longitude DECIMAL(10, 7) NULL,
    accuracy_meters DECIMAL(8, 2) NULL,
    source_ip VARCHAR(64) NULL,
    user_agent VARCHAR(255) NULL,
    notes VARCHAR(500) NULL,
    chain_prev_hash CHAR(64) NULL,
    chain_hash CHAR(64) NULL,
    hash_version INT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_time_clock_entries_user_clocked (user_id, clocked_at),
    INDEX idx_time_clock_entries_type_clocked (clock_type, clocked_at),
    INDEX idx_time_clock_entries_chain_hash (chain_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_absences (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    absence_type ENUM('baja', 'ausencia', 'vacaciones', 'permiso') NOT NULL,
    start_date DATE NOT NULL,
    start_time VARCHAR(5) NULL,
    end_date DATE NOT NULL,
    end_time VARCHAR(5) NULL,
    notes VARCHAR(500) NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    review_notes VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_time_clock_absences_user_dates (user_id, start_date, end_date),
    INDEX idx_time_clock_absences_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO time_clock_settings (
    geolocation_required, max_clock_drift_seconds, workday_start, workday_end, tolerance_minutes, max_accuracy_meters,
    geofence_enabled, geofence_center_lat, geofence_center_lng, geofence_radius_meters,
    auto_close_enabled, auto_close_time, auto_close_days_back, last_auto_close_date
)
SELECT 0, 600, '09:00', '18:00', 10, 150, 0, NULL, NULL, 150, 0, '23:40', 2, NULL
WHERE NOT EXISTS (SELECT 1 FROM time_clock_settings LIMIT 1);

CREATE TABLE IF NOT EXISTS time_clock_schedules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    start_time VARCHAR(5) NOT NULL,
    end_time VARCHAR(5) NOT NULL,
    split_start_time VARCHAR(5) NULL,
    split_end_time VARCHAR(5) NULL,
    break_minutes INT NOT NULL DEFAULT 0,
    break_is_paid TINYINT(1) NOT NULL DEFAULT 0,
    intervals_json TEXT NULL,
    tolerance_minutes INT NOT NULL DEFAULT 10,
    is_night_shift TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_time_clock_schedules_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_staff (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    legal_first_name VARCHAR(120) NULL,
    legal_surnames VARCHAR(180) NULL,
    legal_document_type ENUM('dni','nie') NULL,
    legal_document_number VARCHAR(16) NULL,
    legal_identity_locked_at DATETIME NULL,
    kiosk_pin_hash VARCHAR(255) NULL,
    kiosk_pin_failures INT NOT NULL DEFAULT 0,
    kiosk_pin_locked_until DATETIME NULL,
    contact_email VARCHAR(190) NULL,
    address_line1 VARCHAR(190) NULL,
    address_postal_code VARCHAR(16) NULL,
    address_locality VARCHAR(120) NULL,
    address_country_code CHAR(2) NULL,
    employee_code VARCHAR(40) NULL,
    team_name VARCHAR(120) NULL,
    contract_type VARCHAR(80) NULL,
    is_part_time TINYINT(1) NOT NULL DEFAULT 0,
    employment_status ENUM('active','inactive','leave') NOT NULL DEFAULT 'active',
    schedule_id BIGINT UNSIGNED NULL,
    weekly_hours DECIMAL(5,2) NOT NULL DEFAULT 40.00,
    start_date DATE NULL,
    end_date DATE NULL,
    notes VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_time_clock_staff_user (user_id),
    UNIQUE KEY uq_time_clock_staff_legal_document (legal_document_type, legal_document_number),
    INDEX idx_time_clock_staff_status_team (employment_status, team_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_kiosk_devices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    label VARCHAR(120) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    status ENUM('active','revoked') NOT NULL DEFAULT 'active',
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_time_clock_kiosk_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_shifts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    work_date DATE NOT NULL,
    schedule_id BIGINT UNSIGNED NULL,
    planned_start VARCHAR(5) NULL,
    planned_end VARCHAR(5) NULL,
    status ENUM('planned','completed','absent','cancelled') NOT NULL DEFAULT 'planned',
    notes VARCHAR(500) NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_time_clock_shifts_user_date (user_id, work_date),
    INDEX idx_time_clock_shifts_date_status (work_date, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_daily_summary (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    work_date DATE NOT NULL,
    planned_minutes INT NOT NULL DEFAULT 0,
    worked_minutes INT NOT NULL DEFAULT 0,
    late_minutes INT NOT NULL DEFAULT 0,
    extra_minutes INT NOT NULL DEFAULT 0,
    night_minutes INT NOT NULL DEFAULT 0,
    is_incomplete TINYINT(1) NOT NULL DEFAULT 0,
    shift_status ENUM('planned','completed','absent','cancelled') NOT NULL DEFAULT 'planned',
    closed_by INT NULL,
    closed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_time_clock_daily_summary_user_date (user_id, work_date),
    INDEX idx_time_clock_daily_summary_date (work_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_monthly_statement (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    work_month CHAR(7) NOT NULL,
    observed_minutes INT NOT NULL,
    ordinary_minutes INT NOT NULL,
    complementary_minutes INT NOT NULL,
    source_hash CHAR(64) NOT NULL,
    reviewed_by INT NOT NULL,
    reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_time_clock_monthly_statement_user_month (user_id, work_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS time_clock_audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    entity_type VARCHAR(80) NOT NULL,
    entity_id VARCHAR(80) NULL,
    action VARCHAR(80) NOT NULL,
    before_json TEXT NULL,
    after_json TEXT NULL,
    reason VARCHAR(500) NULL,
    performed_by INT NULL,
    performed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_time_clock_audit_entity (entity_type, entity_id, performed_at),
    INDEX idx_time_clock_audit_performed (performed_by, performed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO time_clock_schedules (name, start_time, end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
SELECT 'Jornada continua mañana 08:00-15:00', '08:00', '15:00', 15, 10, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM time_clock_schedules WHERE name = 'Jornada continua mañana 08:00-15:00');
INSERT INTO time_clock_schedules (name, start_time, end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
SELECT 'Jornada partida PYME 09:00-14:00 / 15:00-18:00', '09:00', '18:00', 60, 10, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM time_clock_schedules WHERE name = 'Jornada partida PYME 09:00-14:00 / 15:00-18:00');
INSERT INTO time_clock_schedules (name, start_time, end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
SELECT 'Media jornada mañana 09:00-13:00', '09:00', '13:00', 0, 10, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM time_clock_schedules WHERE name = 'Media jornada mañana 09:00-13:00');
INSERT INTO time_clock_schedules (name, start_time, end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
SELECT 'Media jornada tarde 16:00-20:00', '16:00', '20:00', 0, 10, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM time_clock_schedules WHERE name = 'Media jornada tarde 16:00-20:00');
INSERT INTO time_clock_schedules (name, start_time, end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
SELECT 'Turno comercio tarde 14:00-22:00', '14:00', '22:00', 30, 10, 0, 1
WHERE NOT EXISTS (SELECT 1 FROM time_clock_schedules WHERE name = 'Turno comercio tarde 14:00-22:00');
INSERT INTO time_clock_schedules (name, start_time, end_time, break_minutes, tolerance_minutes, is_night_shift, is_active)
SELECT 'Turno nocturno 22:00-06:00', '22:00', '06:00', 30, 10, 1, 1
WHERE NOT EXISTS (SELECT 1 FROM time_clock_schedules WHERE name = 'Turno nocturno 22:00-06:00');
