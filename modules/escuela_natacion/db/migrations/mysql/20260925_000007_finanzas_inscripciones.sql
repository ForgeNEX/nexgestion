-- Finanzas (cargos mensuales e historial de pagos), configuración de la ficha de inscripción
-- y consentimientos firmados en el alta (prototipos Loom «Finanzas» y Vercel «Inscripciones»).

ALTER TABLE mod_swim_students MODIFY COLUMN payment_status VARCHAR(20) NOT NULL DEFAULT 'pendiente';

CREATE TABLE IF NOT EXISTS mod_swim_payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    period_month CHAR(7) NOT NULL,
    concept VARCHAR(120) NOT NULL,
    due_date DATE NOT NULL,
    amount_cents INT NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    paid_at DATETIME NULL,
    method VARCHAR(40) NULL,
    notes VARCHAR(500) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_payments (student_id, period_month, concept),
    INDEX idx_swim_payments_status (status, due_date),
    INDEX idx_swim_payments_student (student_id, period_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_form_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key VARCHAR(60) NOT NULL,
    value_json TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_form_settings (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_student_consents (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    consent_code VARCHAR(40) NOT NULL,
    accepted_at DATETIME NOT NULL,
    accepted_by_name VARCHAR(160) NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'staff',
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_student_consents (student_id, consent_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO mod_swim_form_settings (setting_key, value_json) VALUES ('required_fields', '{"obligatorio":true,"salud":false}');
INSERT IGNORE INTO mod_swim_form_settings (setting_key, value_json) VALUES ('specialties', '["bebe","nino","adolescente","minigrupo","adulto","tecnificacion","pruebas_acceso","terapia","embarazadas"]');
INSERT IGNORE INTO mod_swim_form_settings (setting_key, value_json) VALUES ('consents', '{"privacidad":true,"imagen":true,"contacto":true}');
