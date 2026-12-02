-- Actividad reciente (historial de acciones), disponibilidad del profesor por semana
-- y asignaciones forzadas del cribado (excedentes).

CREATE TABLE IF NOT EXISTS mod_swim_activity_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_type VARCHAR(40) NOT NULL,
    message VARCHAR(500) NOT NULL,
    payload_json TEXT NULL,
    period_id INT UNSIGNED NULL,
    user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_swim_activity_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_swim_teacher_week_overrides (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_id INT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    week_start DATE NOT NULL,
    day CHAR(1) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    start_time VARCHAR(5) NULL,
    end_time VARCHAR(5) NULL,
    notes VARCHAR(255) NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_swim_week_overrides (period_id, user_id, week_start, day),
    INDEX idx_swim_week_overrides (user_id, week_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE mod_swim_cribado_assignments ADD COLUMN IF NOT EXISTS forced TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE mod_swim_cribado_assignments ADD COLUMN IF NOT EXISTS force_reason VARCHAR(255) NULL;
