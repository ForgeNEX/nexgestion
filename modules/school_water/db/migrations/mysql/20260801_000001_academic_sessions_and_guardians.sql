CREATE TABLE IF NOT EXISTS mod_water_student_guardians (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    guardian_client_id BIGINT UNSIGNED NULL,
    relationship_type VARCHAR(32) NOT NULL DEFAULT 'parent',
    authority_status VARCHAR(32) NOT NULL DEFAULT 'pending',
    is_payer TINYINT(1) NOT NULL DEFAULT 0,
    verified_at DATETIME NULL,
    verified_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_water_guardian_client (student_id, guardian_client_id),
    INDEX idx_water_guardian_student (student_id), INDEX idx_water_guardian_client (guardian_client_id), INDEX idx_water_guardian_authority (authority_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_guardian_consents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL, guardian_id BIGINT UNSIGNED NOT NULL,
    purpose VARCHAR(64) NOT NULL, legal_basis VARCHAR(32) NOT NULL, document_version VARCHAR(64) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'granted', granted_at DATETIME NULL, withdrawn_at DATETIME NULL,
    recorded_by_user_id INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_water_guardian_consent (student_id, guardian_id, purpose, document_version),
    INDEX idx_water_consent_student (student_id), INDEX idx_water_consent_guardian (guardian_id, purpose, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_groups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(64) NOT NULL, name VARCHAR(160) NOT NULL, season_label VARCHAR(80) NOT NULL,
    teacher_user_id INT NULL, capacity INT NOT NULL DEFAULT 1, category VARCHAR(32) NULL,
    experience_level VARCHAR(32) NULL, resource_label VARCHAR(120) NULL,
    attendance_grace_minutes INT NOT NULL DEFAULT 15, status VARCHAR(32) NOT NULL DEFAULT 'active',
    created_by_user_id INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_water_group_code (code),
    INDEX idx_water_group_teacher (teacher_user_id, status), INDEX idx_water_group_season (season_label, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_group_schedules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id BIGINT UNSIGNED NOT NULL, day_of_week TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL, end_time TIME NOT NULL, valid_from DATE NOT NULL, valid_until DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), INDEX idx_water_schedule_group (group_id, is_active), INDEX idx_water_schedule_day (day_of_week, start_time, end_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_enrollments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL, group_id BIGINT UNSIGNED NOT NULL,
    starts_on DATE NOT NULL, ends_on DATE NULL, status VARCHAR(32) NOT NULL DEFAULT 'active',
    created_by_user_id INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_water_enrollment_start (student_id, group_id, starts_on),
    INDEX idx_water_enrollment_student (student_id, status, starts_on), INDEX idx_water_enrollment_group (group_id, status, starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id BIGINT UNSIGNED NOT NULL, calendar_event_id INT UNSIGNED NULL,
    starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, status VARCHAR(32) NOT NULL DEFAULT 'scheduled',
    created_by_user_id INT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_water_session_start (group_id, starts_at), UNIQUE KEY uq_water_session_event (calendar_event_id),
    INDEX idx_water_session_time (starts_at, status), INDEX idx_water_session_group (group_id, starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_session_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    session_id BIGINT UNSIGNED NOT NULL, student_id BIGINT UNSIGNED NOT NULL,
    attendance_status VARCHAR(32) NOT NULL, source VARCHAR(32) NOT NULL DEFAULT 'staff', notes VARCHAR(500) NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, recorded_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_water_session_attendance (session_id, student_id),
    INDEX idx_water_attendance_student (student_id, recorded_at), INDEX idx_water_attendance_session (session_id, attendance_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO mod_water_student_guardians (student_id, guardian_client_id, relationship_type, authority_status, is_payer, created_at, updated_at)
SELECT id, payer_client_id, 'parent', 'pending', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM mod_water_students WHERE payer_client_id IS NOT NULL;
