-- Programa Creador Playoff: temporadas (curso + intensivos), parametros editables,
-- cribado por periodo, horario curso, horario de uso diario, asistencia diaria,
-- clases de apoyo, seguimiento de llamadas e importacion desde Playoff.

ALTER TABLE mod_swim_students MODIFY COLUMN category VARCHAR(40) NOT NULL DEFAULT 'nino';
ALTER TABLE mod_swim_students ADD COLUMN IF NOT EXISTS student_code VARCHAR(20) NULL;
ALTER TABLE mod_swim_students ADD COLUMN IF NOT EXISTS playoff_ref VARCHAR(80) NULL;
ALTER TABLE mod_swim_students ADD COLUMN IF NOT EXISTS special_need VARCHAR(500) NULL;
ALTER TABLE mod_swim_students ADD COLUMN IF NOT EXISTS extra_data_json TEXT NULL;
ALTER TABLE mod_swim_students ADD COLUMN IF NOT EXISTS age_months INT NULL;
CREATE INDEX IF NOT EXISTS idx_swim_students_playoff ON mod_swim_students (playoff_ref);
CREATE INDEX IF NOT EXISTS idx_swim_students_code ON mod_swim_students (student_code);

CREATE TABLE IF NOT EXISTS mod_swim_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(40) NOT NULL,
    label VARCHAR(80) NOT NULL,
    max_per_slot INT NOT NULL DEFAULT 4,
    color_text VARCHAR(9) NOT NULL DEFAULT '#334155',
    color_dot VARCHAR(9) NOT NULL DEFAULT '#64748b',
    min_age_months INT NULL,
    max_age_months INT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_categories_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_periods (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(120) NOT NULL,
    kind VARCHAR(20) NOT NULL DEFAULT 'curso',
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    weekdays VARCHAR(10) NOT NULL DEFAULT 'LMXJVS',
    default_capacity INT NOT NULL DEFAULT 6,
    slot_rules_json TEXT NOT NULL,
    center_slots_json TEXT NOT NULL,
    step_minutes INT NOT NULL DEFAULT 5,
    delta_min INT NOT NULL DEFAULT -15,
    delta_max INT NOT NULL DEFAULT 20,
    status VARCHAR(20) NOT NULL DEFAULT 'activo',
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_periods_code (code),
    INDEX idx_swim_periods_dates (starts_on, ends_on, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_period_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    category_code VARCHAR(40) NOT NULL,
    max_per_slot INT NOT NULL DEFAULT 4,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_period_categories (period_id, category_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_period_teachers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    role_label VARCHAR(80) NULL,
    color_hex VARCHAR(9) NULL,
    specialties_json TEXT NULL,
    contract_from DATE NULL,
    contract_until DATE NULL,
    notes VARCHAR(500) NULL,
    is_frozen TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_period_teachers (period_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_period_teacher_days (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    day CHAR(1) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    start_time VARCHAR(5) NOT NULL DEFAULT '16:00',
    end_time VARCHAR(5) NOT NULL DEFAULT '21:00',
    shift_morning TINYINT(1) NOT NULL DEFAULT 1,
    shift_afternoon TINYINT(1) NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_period_teacher_days (period_id, user_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_teacher_absences (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    date_from DATE NOT NULL,
    date_to DATE NOT NULL,
    reason VARCHAR(255) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_swim_teacher_absences (user_id, date_from, date_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_period_students (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    requested_days VARCHAR(10) NOT NULL DEFAULT '',
    requested_time_start VARCHAR(5) NULL,
    requested_time_end VARCHAR(5) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    reject_reason VARCHAR(255) NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_period_students (period_id, student_id),
    INDEX idx_swim_period_students_status (period_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_cribado_assignments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    teacher_user_id INT NOT NULL,
    day CHAR(1) NOT NULL,
    franja VARCHAR(5) NOT NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_cribado_assignments (period_id, student_id, day),
    INDEX idx_swim_cribado_teacher (period_id, teacher_user_id, day, franja)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_center_slot_overrides (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    day CHAR(1) NOT NULL,
    franja VARCHAR(5) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_center_slot_overrides (period_id, day, franja)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_course_slots (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    teacher_user_id INT NOT NULL,
    day CHAR(1) NOT NULL,
    position INT NOT NULL DEFAULT 0,
    start_time VARCHAR(5) NOT NULL,
    end_time VARCHAR(5) NOT NULL,
    duration_min INT NOT NULL DEFAULT 20,
    manual_delta_min INT NOT NULL DEFAULT 0,
    category_code VARCHAR(40) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_swim_course_slots (period_id, teacher_user_id, day, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_slot_students (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slot_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_slot_students (slot_id, student_id, valid_from),
    INDEX idx_swim_slot_students_student (student_id, valid_from),
    INDEX idx_swim_slot_students_slot (slot_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_daily_marks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    mark_date DATE NOT NULL,
    slot_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'presente',
    is_extra TINYINT(1) NOT NULL DEFAULT 0,
    extra_kind VARCHAR(20) NULL,
    proposal_id INT UNSIGNED NULL,
    origin_slot_id INT UNSIGNED NULL,
    notes VARCHAR(500) NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'staff',
    recorded_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_daily_marks (mark_date, slot_id, student_id),
    INDEX idx_swim_daily_marks_student (student_id, mark_date),
    INDEX idx_swim_daily_marks_date (mark_date, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_support_proposals (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(20) NOT NULL,
    title VARCHAR(160) NOT NULL,
    category_code VARCHAR(40) NULL,
    objective VARCHAR(160) NULL,
    tutor_user_id INT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    notes VARCHAR(1000) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_support_code (code),
    INDEX idx_swim_support_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_support_students (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    proposal_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    assigned_date DATE NULL,
    assigned_slot_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_support_students (proposal_id, student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_followups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    period_id INT UNSIGNED NOT NULL,
    called TINYINT(1) NOT NULL DEFAULT 0,
    called_at DATETIME NULL,
    notes VARCHAR(1000) NULL,
    called_by_user_id INT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_followups (student_id, period_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_playoff_imports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NULL,
    file_name VARCHAR(255) NOT NULL,
    total_rows INT NOT NULL DEFAULT 0,
    altas INT NOT NULL DEFAULT 0,
    bajas INT NOT NULL DEFAULT 0,
    cambios INT NOT NULL DEFAULT 0,
    iguales INT NOT NULL DEFAULT 0,
    errores INT NOT NULL DEFAULT 0,
    mode VARCHAR(20) NOT NULL DEFAULT 'completo',
    status VARCHAR(20) NOT NULL DEFAULT 'previsualizado',
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    applied_at DATETIME NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_playoff_import_rows (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    import_id INT UNSIGNED NOT NULL,
    row_kind VARCHAR(20) NOT NULL,
    playoff_ref VARCHAR(80) NULL,
    student_id INT NULL,
    payload_json TEXT NULL,
    diff_json TEXT NULL,
    message VARCHAR(500) NULL,
    PRIMARY KEY (id),
    INDEX idx_swim_playoff_rows (import_id, row_kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('bebe', 'Bebés', 2, '#a21caf', '#d946ef', 0, 18, 1);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('nino', 'Niños', 4, '#1d4ed8', '#3b82f6', 19, 143, 2);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('adolescente', 'Jóvenes', 4, '#15803d', '#22c55e', 144, 215, 3);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('minigrupo', 'Mini-grupo', 3, '#c2410c', '#f97316', NULL, NULL, 4);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('adulto', 'Adultos', 4, '#334155', '#64748b', 216, NULL, 5);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('tecnificacion', 'Tecnificación', 4, '#854d0e', '#eab308', NULL, NULL, 6);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('pruebas_acceso', 'Preparación pruebas acceso', 4, '#9f1239', '#f43f5e', NULL, NULL, 7);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('terapia', 'Terapia Acuática', 1, '#0f766e', '#14b8a6', NULL, NULL, 8);
INSERT IGNORE INTO mod_swim_categories (code, label, max_per_slot, color_text, color_dot, min_age_months, max_age_months, sort_order) VALUES ('embarazadas', 'Embarazadas', 3, '#6b21a8', '#a855f7', NULL, NULL, 9);

INSERT IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, slot_rules_json, center_slots_json, status, sort_order) VALUES ('curso_2026_2027', 'Curso 2026-2027', 'curso', '2026-09-15', '2027-06-15', 'LMXJVS', 6, '[{"max":1,"min":20},{"max":3,"min":30},{"max":99,"min":40}]', '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'activo', 1);
INSERT IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, slot_rules_json, center_slots_json, status, sort_order) VALUES ('intensivo_2027_uno', 'Intensivo 1 · 2ª quincena de junio', 'intensivo', '2027-06-16', '2027-06-30', 'LMXJ', 6, '[{"max":1,"min":20},{"max":3,"min":30},{"max":99,"min":40}]', '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'borrador', 2);
INSERT IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, slot_rules_json, center_slots_json, status, sort_order) VALUES ('intensivo_2027_dos', 'Intensivo 2 · 1ª quincena de julio', 'intensivo', '2027-07-01', '2027-07-15', 'LMXJ', 6, '[{"max":1,"min":20},{"max":3,"min":30},{"max":99,"min":40}]', '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'borrador', 3);
INSERT IGNORE INTO mod_swim_periods (code, name, kind, starts_on, ends_on, weekdays, default_capacity, slot_rules_json, center_slots_json, status, sort_order) VALUES ('intensivo_2027_tres', 'Intensivo 3 · 2ª quincena de julio', 'intensivo', '2027-07-16', '2027-07-31', 'LMXJ', 6, '[{"max":1,"min":20},{"max":3,"min":30},{"max":99,"min":40}]', '[{"hora":"09:00","fin":"11:00","activa":true},{"hora":"11:00","fin":"13:00","activa":true},{"hora":"15:00","fin":"17:00","activa":true},{"hora":"17:00","fin":"19:00","activa":true},{"hora":"19:00","fin":"21:00","activa":true}]', 'borrador', 4);

INSERT IGNORE INTO mod_swim_period_categories (period_id, category_code, max_per_slot, is_enabled)
SELECT p.id, c.code, c.max_per_slot, 1 FROM mod_swim_periods p CROSS JOIN mod_swim_categories c;

UPDATE mod_swim_students SET student_code = CONCAT('STU-', 1000 + id) WHERE student_code IS NULL;
