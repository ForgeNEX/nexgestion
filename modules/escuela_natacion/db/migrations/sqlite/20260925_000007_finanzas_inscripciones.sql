-- Finanzas (cargos mensuales e historial de pagos), configuración de la ficha de inscripción
-- y consentimientos firmados en el alta (prototipos Loom «Finanzas» y Vercel «Inscripciones»).

CREATE TABLE IF NOT EXISTS mod_swim_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    period_month TEXT NOT NULL,
    concept TEXT NOT NULL,
    due_date TEXT NOT NULL,
    amount_cents INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL DEFAULT 'pendiente',
    paid_at TEXT NULL,
    method TEXT NULL,
    notes TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(student_id, period_month, concept)
);
CREATE INDEX IF NOT EXISTS idx_swim_payments_status ON mod_swim_payments (status, due_date);
CREATE INDEX IF NOT EXISTS idx_swim_payments_student ON mod_swim_payments (student_id, period_month);

CREATE TABLE IF NOT EXISTS mod_swim_form_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    setting_key TEXT NOT NULL UNIQUE,
    value_json TEXT NOT NULL,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mod_swim_student_consents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id INTEGER NOT NULL,
    consent_code TEXT NOT NULL,
    accepted_at TEXT NOT NULL,
    accepted_by_name TEXT NULL,
    source TEXT NOT NULL DEFAULT 'staff',
    UNIQUE(student_id, consent_code)
);

INSERT OR IGNORE INTO mod_swim_form_settings (setting_key, value_json) VALUES ('required_fields', '{"obligatorio":true,"salud":false}');
INSERT OR IGNORE INTO mod_swim_form_settings (setting_key, value_json) VALUES ('specialties', '["bebe","nino","adolescente","minigrupo","adulto","tecnificacion","pruebas_acceso","terapia","embarazadas"]');
INSERT OR IGNORE INTO mod_swim_form_settings (setting_key, value_json) VALUES ('consents', '{"privacidad":true,"imagen":true,"contacto":true}');
