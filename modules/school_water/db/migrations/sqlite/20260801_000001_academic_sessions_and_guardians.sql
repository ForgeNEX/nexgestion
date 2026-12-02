CREATE TABLE IF NOT EXISTS mod_water_student_guardians (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL, guardian_client_id INTEGER NULL,
    relationship_type TEXT NOT NULL DEFAULT 'parent', authority_status TEXT NOT NULL DEFAULT 'pending',
    is_payer INTEGER NOT NULL DEFAULT 0, verified_at TEXT NULL, verified_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, guardian_client_id)
);
CREATE INDEX IF NOT EXISTS idx_water_guardian_student ON mod_water_student_guardians (student_id);
CREATE INDEX IF NOT EXISTS idx_water_guardian_client ON mod_water_student_guardians (guardian_client_id);
CREATE INDEX IF NOT EXISTS idx_water_guardian_authority ON mod_water_student_guardians (authority_status);

CREATE TABLE IF NOT EXISTS mod_water_guardian_consents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL, guardian_id INTEGER NOT NULL, purpose TEXT NOT NULL,
    legal_basis TEXT NOT NULL, document_version TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'granted',
    granted_at TEXT NULL, withdrawn_at TEXT NULL, recorded_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, guardian_id, purpose, document_version)
);
CREATE INDEX IF NOT EXISTS idx_water_consent_student ON mod_water_guardian_consents (student_id);
CREATE INDEX IF NOT EXISTS idx_water_consent_guardian ON mod_water_guardian_consents (guardian_id, purpose, status);

CREATE TABLE IF NOT EXISTS mod_water_groups (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, season_label TEXT NOT NULL, teacher_user_id INTEGER NULL,
    capacity INTEGER NOT NULL DEFAULT 1, category TEXT NULL, experience_level TEXT NULL, resource_label TEXT NULL,
    attendance_grace_minutes INTEGER NOT NULL DEFAULT 15, status TEXT NOT NULL DEFAULT 'active',
    created_by_user_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_water_group_teacher ON mod_water_groups (teacher_user_id, status);
CREATE INDEX IF NOT EXISTS idx_water_group_season ON mod_water_groups (season_label, status);

CREATE TABLE IF NOT EXISTS mod_water_group_schedules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL, day_of_week INTEGER NOT NULL, start_time TEXT NOT NULL, end_time TEXT NOT NULL,
    valid_from TEXT NOT NULL, valid_until TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_water_schedule_group ON mod_water_group_schedules (group_id, is_active);
CREATE INDEX IF NOT EXISTS idx_water_schedule_day ON mod_water_group_schedules (day_of_week, start_time, end_time);

CREATE TABLE IF NOT EXISTS mod_water_enrollments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL, group_id INTEGER NOT NULL, starts_on TEXT NOT NULL, ends_on TEXT NULL,
    status TEXT NOT NULL DEFAULT 'active', created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, group_id, starts_on)
);
CREATE INDEX IF NOT EXISTS idx_water_enrollment_student ON mod_water_enrollments (student_id, status, starts_on);
CREATE INDEX IF NOT EXISTS idx_water_enrollment_group ON mod_water_enrollments (group_id, status, starts_on);

CREATE TABLE IF NOT EXISTS mod_water_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL, calendar_event_id INTEGER NULL UNIQUE, starts_at TEXT NOT NULL, ends_at TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'scheduled', created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(group_id, starts_at)
);
CREATE INDEX IF NOT EXISTS idx_water_session_time ON mod_water_sessions (starts_at, status);
CREATE INDEX IF NOT EXISTS idx_water_session_group ON mod_water_sessions (group_id, starts_at);

CREATE TABLE IF NOT EXISTS mod_water_session_attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_id INTEGER NOT NULL, student_id INTEGER NOT NULL, attendance_status TEXT NOT NULL,
    source TEXT NOT NULL DEFAULT 'staff', notes TEXT NULL, recorded_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    recorded_by_user_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE(session_id, student_id)
);
CREATE INDEX IF NOT EXISTS idx_water_attendance_student ON mod_water_session_attendance (student_id, recorded_at);
CREATE INDEX IF NOT EXISTS idx_water_attendance_session ON mod_water_session_attendance (session_id, attendance_status);

INSERT OR IGNORE INTO mod_water_student_guardians (student_id, guardian_client_id, relationship_type, authority_status, is_payer, created_at, updated_at)
SELECT id, payer_client_id, 'parent', 'pending', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
FROM mod_water_students WHERE payer_client_id IS NOT NULL;
