-- Programa Creador Playoff: temporadas (curso + intensivos), parametros editables,
-- cribado por periodo, horario curso, horario de uso diario, asistencia diaria,
-- clases de apoyo, seguimiento de llamadas e importacion desde Playoff.

ALTER TABLE mod_swim_students ADD COLUMN student_code TEXT NULL;
ALTER TABLE mod_swim_students ADD COLUMN playoff_ref TEXT NULL;
ALTER TABLE mod_swim_students ADD COLUMN special_need TEXT NULL;
ALTER TABLE mod_swim_students ADD COLUMN extra_data_json TEXT NULL;
ALTER TABLE mod_swim_students ADD COLUMN age_months INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_swim_students_playoff ON mod_swim_students (playoff_ref);
CREATE INDEX IF NOT EXISTS idx_swim_students_code ON mod_swim_students (student_code);

CREATE TABLE IF NOT EXISTS mod_swim_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    label TEXT NOT NULL,
    max_per_slot INTEGER NOT NULL DEFAULT 4,
    color_text TEXT NOT NULL DEFAULT '#334155',
    color_dot TEXT NOT NULL DEFAULT '#64748b',
    min_age_months INTEGER NULL,
    max_age_months INTEGER NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_swim_periods (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    kind TEXT NOT NULL DEFAULT 'curso',
    starts_on TEXT NOT NULL,
    ends_on TEXT NOT NULL,
    weekdays TEXT NOT NULL DEFAULT 'LMXJVS',
    default_capacity INTEGER NOT NULL DEFAULT 6,
    slot_rules_json TEXT NOT NULL DEFAULT '[{"max":1,"min":20},{"max":3,"min":30},{"max":99,"min":40}]',
    center_slots_json TEXT NOT NULL DEFAULT '[]',
    step_minutes INTEGER NOT NULL DEFAULT 5,
    delta_min INTEGER NOT NULL DEFAULT -15,
    delta_max INTEGER NOT NULL DEFAULT 20,
    status TEXT NOT NULL DEFAULT 'activo',
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_swim_periods_dates ON mod_swim_periods (starts_on, ends_on, status);

CREATE TABLE IF NOT EXISTS mod_swim_period_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    category_code TEXT NOT NULL,
    max_per_slot INTEGER NOT NULL DEFAULT 4,
    is_enabled INTEGER NOT NULL DEFAULT 1,
    UNIQUE(period_id, category_code)
);

CREATE TABLE IF NOT EXISTS mod_swim_period_teachers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    role_label TEXT NULL,
    color_hex TEXT NULL,
    specialties_json TEXT NOT NULL DEFAULT '[]',
    contract_from TEXT NULL,
    contract_until TEXT NULL,
    notes TEXT NULL,
    is_frozen INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(period_id, user_id)
);

CREATE TABLE IF NOT EXISTS mod_swim_period_teacher_days (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    day TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    start_time TEXT NOT NULL DEFAULT '16:00',
    end_time TEXT NOT NULL DEFAULT '21:00',
    shift_morning INTEGER NOT NULL DEFAULT 1,
    shift_afternoon INTEGER NOT NULL DEFAULT 1,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(period_id, user_id, day)
);

CREATE TABLE IF NOT EXISTS mod_swim_teacher_absences (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    date_from TEXT NOT NULL,
    date_to TEXT NOT NULL,
    reason TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_swim_teacher_absences ON mod_swim_teacher_absences (user_id, date_from, date_to);

CREATE TABLE IF NOT EXISTS mod_swim_period_students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    requested_days TEXT NOT NULL DEFAULT '',
    requested_time_start TEXT NULL,
    requested_time_end TEXT NULL,
    status TEXT NOT NULL DEFAULT 'pendiente',
    reject_reason TEXT NULL,
    source TEXT NOT NULL DEFAULT 'manual',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(period_id, student_id)
);
CREATE INDEX IF NOT EXISTS idx_swim_period_students_status ON mod_swim_period_students (period_id, status);

CREATE TABLE IF NOT EXISTS mod_swim_cribado_assignments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    teacher_user_id INTEGER NOT NULL,
    day TEXT NOT NULL,
    franja TEXT NOT NULL,
    source TEXT NOT NULL DEFAULT 'manual',
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(period_id, student_id, day)
);
CREATE INDEX IF NOT EXISTS idx_swim_cribado_teacher ON mod_swim_cribado_assignments (period_id, teacher_user_id, day, franja);

CREATE TABLE IF NOT EXISTS mod_swim_center_slot_overrides (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    day TEXT NOT NULL,
    franja TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1,
    UNIQUE(period_id, day, franja)
);

CREATE TABLE IF NOT EXISTS mod_swim_course_slots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NOT NULL,
    teacher_user_id INTEGER NOT NULL,
    day TEXT NOT NULL,
    position INTEGER NOT NULL DEFAULT 0,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    duration_min INTEGER NOT NULL DEFAULT 20,
    manual_delta_min INTEGER NOT NULL DEFAULT 0,
    category_code TEXT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_swim_course_slots ON mod_swim_course_slots (period_id, teacher_user_id, day, position);

CREATE TABLE IF NOT EXISTS mod_swim_slot_students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slot_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    valid_from TEXT NOT NULL,
    valid_until TEXT NULL,
    source TEXT NOT NULL DEFAULT 'manual',
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(slot_id, student_id, valid_from)
);
CREATE INDEX IF NOT EXISTS idx_swim_slot_students_student ON mod_swim_slot_students (student_id, valid_from);
CREATE INDEX IF NOT EXISTS idx_swim_slot_students_slot ON mod_swim_slot_students (slot_id);

CREATE TABLE IF NOT EXISTS mod_swim_daily_marks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    mark_date TEXT NOT NULL,
    slot_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'presente',
    is_extra INTEGER NOT NULL DEFAULT 0,
    extra_kind TEXT NULL,
    proposal_id INTEGER NULL,
    origin_slot_id INTEGER NULL,
    notes TEXT NULL,
    source TEXT NOT NULL DEFAULT 'staff',
    recorded_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(mark_date, slot_id, student_id)
);
CREATE INDEX IF NOT EXISTS idx_swim_daily_marks_student ON mod_swim_daily_marks (student_id, mark_date);
CREATE INDEX IF NOT EXISTS idx_swim_daily_marks_date ON mod_swim_daily_marks (mark_date, status);

CREATE TABLE IF NOT EXISTS mod_swim_support_proposals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    category_code TEXT NULL,
    objective TEXT NULL,
    tutor_user_id INTEGER NULL,
    status TEXT NOT NULL DEFAULT 'pendiente',
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_swim_support_status ON mod_swim_support_proposals (status);

CREATE TABLE IF NOT EXISTS mod_swim_support_students (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    proposal_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pendiente',
    assigned_date TEXT NULL,
    assigned_slot_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(proposal_id, student_id)
);

CREATE TABLE IF NOT EXISTS mod_swim_followups (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    period_id INTEGER NOT NULL,
    called INTEGER NOT NULL DEFAULT 0,
    called_at TEXT NULL,
    notes TEXT NULL,
    called_by_user_id INTEGER NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, period_id)
);

CREATE TABLE IF NOT EXISTS mod_swim_playoff_imports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    period_id INTEGER NULL,
    file_name TEXT NOT NULL,
    total_rows INTEGER NOT NULL DEFAULT 0,
    altas INTEGER NOT NULL DEFAULT 0,
    bajas INTEGER NOT NULL DEFAULT 0,
    cambios INTEGER NOT NULL DEFAULT 0,
    iguales INTEGER NOT NULL DEFAULT 0,
    errores INTEGER NOT NULL DEFAULT 0,
    mode TEXT NOT NULL DEFAULT 'completo',
    status TEXT NOT NULL DEFAULT 'previsualizado',
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    applied_at TEXT NULL
);

CREATE TABLE IF NOT EXISTS mod_swim_playoff_import_rows (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    import_id INTEGER NOT NULL,
    row_kind TEXT NOT NULL,
    playoff_ref TEXT NULL,
    student_id INTEGER NULL,
    payload_json TEXT NULL,
    diff_json TEXT NULL,
    message TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_swim_playoff_rows ON mod_swim_playoff_import_rows (import_id, row_kind);

INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('bebe', 'Bebés', 2, '#a21caf', '#d946ef', 0, 18, 1);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('nino', 'Niños', 4, '#1d4ed8', '#3b82f6', 19, 143, 2);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('adolescente', 'Jóvenes', 4, '#15803d', '#22c55e', 144, 215, 3);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('minigrupo', 'Mini-grupo', 3, '#c2410c', '#f97316', NULL, NULL, 4);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('adulto', 'Adultos', 4, '#334155', '#64748b', 216, NULL, 5);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('tecnificacion', 'Tecnificación', 4, '#854d0e', '#eab308', NULL, NULL, 6);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('pruebas_acceso', 'Preparación pruebas acceso', 4, '#9f1239', '#f43f5e', NULL, NULL, 7);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('terapia', 'Terapia Acuática', 1, '#0f766e', '#14b8a6', NULL, NULL, 8);
INSERT OR IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('embarazadas', 'Embarazadas', 3, '#6b21a8', '#a855f7', NULL, NULL, 9);

INSERT OR IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, center_slots_json, status, sort_order) VALUES ('curso_2026_2027', 'Curso 2026-2027', 'curso', '2026-09-15', '2027-06-15', 'LMXJVS', 6, '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'activo', 1);
INSERT OR IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, center_slots_json, status, sort_order) VALUES ('intensivo_2027_uno', 'Intensivo 1 · 2ª quincena de junio', 'intensivo', '2027-06-16', '2027-06-30', 'LMXJ', 6, '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'borrador', 2);
INSERT OR IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, center_slots_json, status, sort_order) VALUES ('intensivo_2027_dos', 'Intensivo 2 · 1ª quincena de julio', 'intensivo', '2027-07-01', '2027-07-15', 'LMXJ', 6, '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'borrador', 3);
INSERT OR IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, center_slots_json, status, sort_order) VALUES ('intensivo_2027_tres', 'Intensivo 3 · 2ª quincena de julio', 'intensivo', '2027-07-16', '2027-07-31', 'LMXJ', 6, '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'borrador', 4);

INSERT OR IGNORE INTO mod_swim_period_categories (period_id, category_code, max_per_slot, is_enabled)
SELECT p.id, c.code, c.max_per_slot, 1 FROM mod_swim_periods p CROSS JOIN mod_swim_categories c;

UPDATE mod_swim_students SET student_code = 'STU-' || (1000 + id) WHERE student_code IS NULL;
