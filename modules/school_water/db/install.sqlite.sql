CREATE TABLE IF NOT EXISTS mod_water_students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    payer_client_id INTEGER NULL,
    crm_client_id INTEGER NULL,
    staff_user_id INTEGER NULL,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    birth_date TEXT NULL,
    age_years INTEGER NULL,
    category TEXT NOT NULL DEFAULT 'nino',
    experience_level TEXT NOT NULL DEFAULT 'iniciacion',
    requested_days_json TEXT NULL,
    requested_time_start TEXT NULL,
    requested_time_end TEXT NULL,
    payment_status TEXT NOT NULL DEFAULT 'pendiente',
    monthly_fee_cents INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_water_students_payer
    ON mod_water_students (payer_client_id);
CREATE INDEX IF NOT EXISTS idx_mod_water_students_staff
    ON mod_water_students (staff_user_id);
CREATE INDEX IF NOT EXISTS idx_mod_water_students_active
    ON mod_water_students (is_active);
CREATE INDEX IF NOT EXISTS idx_mod_water_students_category
    ON mod_water_students (category);

CREATE TABLE IF NOT EXISTS mod_water_student_contacts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    role TEXT NOT NULL DEFAULT 'tutor',
    contact_name TEXT NOT NULL,
    phone TEXT NULL,
    email TEXT NULL,
    is_primary INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_water_student_contacts_student
    ON mod_water_student_contacts (student_id);
CREATE INDEX IF NOT EXISTS idx_mod_water_student_contacts_primary
    ON mod_water_student_contacts (is_primary);

CREATE TABLE IF NOT EXISTS mod_water_student_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    linked_student_id INTEGER NOT NULL,
    relation_type TEXT NOT NULL DEFAULT 'hermano',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, linked_student_id)
);

CREATE INDEX IF NOT EXISTS idx_mod_water_student_links_student
    ON mod_water_student_links (student_id);
CREATE INDEX IF NOT EXISTS idx_mod_water_student_links_linked
    ON mod_water_student_links (linked_student_id);

CREATE TABLE IF NOT EXISTS mod_water_teacher_meta (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL UNIQUE,
    color_hex TEXT NULL,
    specialties_json TEXT NULL,
    is_pool_enabled INTEGER NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_water_teacher_meta_enabled
    ON mod_water_teacher_meta (is_pool_enabled);

CREATE TABLE IF NOT EXISTS mod_water_attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    attendance_date TEXT NOT NULL,
    attendance_status TEXT NOT NULL DEFAULT 'presente',
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, attendance_date)
);

CREATE INDEX IF NOT EXISTS idx_mod_water_attendance_student
    ON mod_water_attendance (student_id);
CREATE INDEX IF NOT EXISTS idx_mod_water_attendance_date
    ON mod_water_attendance (attendance_date);

CREATE TABLE IF NOT EXISTS mod_water_block_students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    calendar_event_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(calendar_event_id, student_id)
);

CREATE INDEX IF NOT EXISTS idx_mod_water_block_students_event
    ON mod_water_block_students (calendar_event_id);
CREATE INDEX IF NOT EXISTS idx_mod_water_block_students_student
    ON mod_water_block_students (student_id);

CREATE TABLE IF NOT EXISTS mod_water_sandbox_blocks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    staff_user_id INTEGER NOT NULL,
    day_of_week TEXT NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    capacity INTEGER NOT NULL DEFAULT 1,
    allowed_categories_json TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_mod_water_sandbox_blocks_staff
    ON mod_water_sandbox_blocks (staff_user_id);

CREATE TABLE IF NOT EXISTS mod_water_sandbox_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sandbox_block_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(sandbox_block_id, student_id)
);

CREATE INDEX IF NOT EXISTS idx_mod_water_sandbox_assignments_block
    ON mod_water_sandbox_assignments (sandbox_block_id);
CREATE INDEX IF NOT EXISTS idx_mod_water_sandbox_assignments_student
    ON mod_water_sandbox_assignments (student_id);
