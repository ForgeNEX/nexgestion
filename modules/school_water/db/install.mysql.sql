CREATE TABLE IF NOT EXISTS mod_water_students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    payer_client_id BIGINT UNSIGNED NULL,
    crm_client_id BIGINT UNSIGNED NULL,
    staff_user_id INT NULL,
    first_name VARCHAR(120) NOT NULL,
    last_name VARCHAR(160) NOT NULL,
    birth_date DATE NULL,
    age_years INT NULL,
    category ENUM('bebe', 'nino', 'adolescente', 'adulto') NOT NULL DEFAULT 'nino',
    experience_level ENUM('sin_experiencia', 'iniciacion', 'intermedio', 'avanzado') NOT NULL DEFAULT 'iniciacion',
    requested_days_json JSON NULL,
    requested_time_start TIME NULL,
    requested_time_end TIME NULL,
    payment_status ENUM('pagado', 'pendiente', 'fallido') NOT NULL DEFAULT 'pendiente',
    monthly_fee_cents INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_mod_water_students_payer (payer_client_id),
    INDEX idx_mod_water_students_staff (staff_user_id),
    INDEX idx_mod_water_students_active (is_active),
    INDEX idx_mod_water_students_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_student_contacts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    role ENUM('padre', 'madre', 'tutor', 'propio', 'otro') NOT NULL DEFAULT 'tutor',
    contact_name VARCHAR(160) NOT NULL,
    phone VARCHAR(60) NULL,
    email VARCHAR(190) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_mod_water_student_contacts_student (student_id),
    INDEX idx_mod_water_student_contacts_primary (is_primary)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_student_links (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    linked_student_id BIGINT UNSIGNED NOT NULL,
    relation_type ENUM('hermano', 'amigo', 'otro') NOT NULL DEFAULT 'hermano',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mod_water_student_links_pair (student_id, linked_student_id),
    INDEX idx_mod_water_student_links_student (student_id),
    INDEX idx_mod_water_student_links_linked (linked_student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_teacher_meta (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    color_hex VARCHAR(16) NULL,
    specialties_json JSON NULL,
    is_pool_enabled TINYINT(1) NOT NULL DEFAULT 1,
    notes VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mod_water_teacher_meta_user (user_id),
    INDEX idx_mod_water_teacher_meta_enabled (is_pool_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id BIGINT UNSIGNED NOT NULL,
    attendance_date DATE NOT NULL,
    attendance_status ENUM('presente', 'falta', 'justificada') NOT NULL DEFAULT 'presente',
    notes VARCHAR(500) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mod_water_attendance_student_date (student_id, attendance_date),
    INDEX idx_mod_water_attendance_student (student_id),
    INDEX idx_mod_water_attendance_date (attendance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_block_students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    calendar_event_id INT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mod_water_block_students (calendar_event_id, student_id),
    INDEX idx_mod_water_block_students_event (calendar_event_id),
    INDEX idx_mod_water_block_students_student (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_sandbox_blocks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_user_id INT NOT NULL,
    day_of_week ENUM('L', 'M', 'X', 'J', 'V', 'S') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    capacity INT NOT NULL DEFAULT 1,
    allowed_categories_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_mod_water_sandbox_blocks_staff (staff_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_sandbox_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sandbox_block_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mod_water_sandbox_assignments (sandbox_block_id, student_id),
    INDEX idx_mod_water_sandbox_assignments_block (sandbox_block_id),
    INDEX idx_mod_water_sandbox_assignments_student (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_sandbox_excedentes (
    student_id BIGINT UNSIGNED NOT NULL,
    reject_reason VARCHAR(255) NULL,
    PRIMARY KEY (student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
