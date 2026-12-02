CREATE TABLE IF NOT EXISTS time_clock_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    crm_clock_enabled INTEGER NOT NULL DEFAULT 1,
    kiosk_clock_enabled INTEGER NOT NULL DEFAULT 0,
    geolocation_required INTEGER NOT NULL DEFAULT 0,
    max_clock_drift_seconds INTEGER NOT NULL DEFAULT 600,
    workday_start TEXT NOT NULL DEFAULT '09:00',
    workday_end TEXT NOT NULL DEFAULT '18:00',
    tolerance_minutes INTEGER NOT NULL DEFAULT 10,
    max_accuracy_meters INTEGER NOT NULL DEFAULT 150,
    geofence_enabled INTEGER NOT NULL DEFAULT 0,
    geofence_center_lat REAL NULL,
    geofence_center_lng REAL NULL,
    geofence_radius_meters INTEGER NOT NULL DEFAULT 150,
    auto_close_enabled INTEGER NOT NULL DEFAULT 0,
    auto_close_time TEXT NOT NULL DEFAULT '23:40',
    auto_close_days_back INTEGER NOT NULL DEFAULT 2,
    last_auto_close_date TEXT NULL,
    updated_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS time_clock_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    legal_name_snapshot TEXT NULL,
    legal_document_snapshot TEXT NULL,
    legal_identity_version INTEGER NOT NULL DEFAULT 1,
    clock_type TEXT NOT NULL CHECK (clock_type IN ('in', 'out', 'break_start', 'break_end')),
    entry_source TEXT NOT NULL DEFAULT 'legacy',
    kiosk_device_id INTEGER NULL,
    recorded_by INTEGER NULL,
    clocked_at TEXT NOT NULL,
    timezone TEXT NOT NULL DEFAULT 'UTC',
    latitude REAL NULL,
    longitude REAL NULL,
    accuracy_meters REAL NULL,
    source_ip TEXT NULL,
    user_agent TEXT NULL,
    notes TEXT NULL,
    chain_prev_hash TEXT NULL,
    chain_hash TEXT NULL,
    hash_version INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_time_clock_entries_user_clocked
    ON time_clock_entries (user_id, clocked_at);

CREATE INDEX IF NOT EXISTS idx_time_clock_entries_type_clocked
    ON time_clock_entries (clock_type, clocked_at);

CREATE INDEX IF NOT EXISTS idx_time_clock_entries_chain_hash
    ON time_clock_entries (chain_hash);

CREATE TABLE IF NOT EXISTS time_clock_absences (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    absence_type TEXT NOT NULL,
    start_date TEXT NOT NULL,
    start_time TEXT NULL,
    end_date TEXT NOT NULL,
    end_time TEXT NULL,
    notes TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    reviewed_by INTEGER NULL,
    reviewed_at TEXT NULL,
    review_notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO time_clock_settings (
    geolocation_required, max_clock_drift_seconds, workday_start, workday_end, tolerance_minutes, max_accuracy_meters,
    geofence_enabled, geofence_center_lat, geofence_center_lng, geofence_radius_meters,
    auto_close_enabled, auto_close_time, auto_close_days_back, last_auto_close_date
)
SELECT 0, 600, '09:00', '18:00', 10, 150, 0, NULL, NULL, 150, 0, '23:40', 2, NULL
WHERE NOT EXISTS (SELECT 1 FROM time_clock_settings LIMIT 1);

CREATE TABLE IF NOT EXISTS time_clock_schedules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    split_start_time TEXT NULL,
    split_end_time TEXT NULL,
    break_minutes INTEGER NOT NULL DEFAULT 0,
    break_is_paid INTEGER NOT NULL DEFAULT 0,
    intervals_json TEXT NULL,
    tolerance_minutes INTEGER NOT NULL DEFAULT 10,
    is_night_shift INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS time_clock_staff (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE,
    legal_first_name TEXT NULL,
    legal_surnames TEXT NULL,
    legal_document_type TEXT NULL,
    legal_document_number TEXT NULL,
    legal_identity_locked_at TEXT NULL,
    kiosk_pin_hash TEXT NULL,
    kiosk_pin_failures INTEGER NOT NULL DEFAULT 0,
    kiosk_pin_locked_until TEXT NULL,
    contact_email TEXT NULL,
    address_line1 TEXT NULL,
    address_postal_code TEXT NULL,
    address_locality TEXT NULL,
    address_country_code TEXT NULL,
    employee_code TEXT NULL,
    team_name TEXT NULL,
    contract_type TEXT NULL,
    is_part_time INTEGER NOT NULL DEFAULT 0,
    employment_status TEXT NOT NULL DEFAULT 'active',
    schedule_id INTEGER NULL,
    weekly_hours REAL NOT NULL DEFAULT 40,
    start_date TEXT NULL,
    end_date TEXT NULL,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_time_clock_staff_legal_document
    ON time_clock_staff (legal_document_type, legal_document_number);

CREATE TABLE IF NOT EXISTS time_clock_kiosk_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    label TEXT NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'active',
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at TEXT NULL,
    revoked_at TEXT NULL
);

CREATE TABLE IF NOT EXISTS time_clock_shifts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    work_date TEXT NOT NULL,
    schedule_id INTEGER NULL,
    planned_start TEXT NULL,
    planned_end TEXT NULL,
    status TEXT NOT NULL DEFAULT 'planned',
    notes TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(user_id, work_date)
);

CREATE INDEX IF NOT EXISTS idx_time_clock_shifts_date_status
    ON time_clock_shifts (work_date, status);

CREATE TABLE IF NOT EXISTS time_clock_daily_summary (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    work_date TEXT NOT NULL,
    planned_minutes INTEGER NOT NULL DEFAULT 0,
    worked_minutes INTEGER NOT NULL DEFAULT 0,
    late_minutes INTEGER NOT NULL DEFAULT 0,
    extra_minutes INTEGER NOT NULL DEFAULT 0,
    night_minutes INTEGER NOT NULL DEFAULT 0,
    is_incomplete INTEGER NOT NULL DEFAULT 0,
    shift_status TEXT NOT NULL DEFAULT 'planned',
    closed_by INTEGER NULL,
    closed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(user_id, work_date)
);

CREATE TABLE IF NOT EXISTS time_clock_monthly_statement (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    work_month TEXT NOT NULL,
    observed_minutes INTEGER NOT NULL,
    ordinary_minutes INTEGER NOT NULL,
    complementary_minutes INTEGER NOT NULL,
    source_hash TEXT NOT NULL,
    reviewed_by INTEGER NOT NULL,
    reviewed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at TEXT NULL,
    UNIQUE(user_id, work_month)
);

CREATE TABLE IF NOT EXISTS time_clock_audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL,
    entity_id TEXT NULL,
    action TEXT NOT NULL,
    before_json TEXT NULL,
    after_json TEXT NULL,
    reason TEXT NULL,
    performed_by INTEGER NULL,
    performed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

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
