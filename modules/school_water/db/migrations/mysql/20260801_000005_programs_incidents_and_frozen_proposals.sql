ALTER TABLE mod_water_groups ADD COLUMN IF NOT EXISTS modality VARCHAR(20) NOT NULL DEFAULT 'curso' AFTER season_label;
ALTER TABLE mod_water_groups ADD COLUMN IF NOT EXISTS program_code VARCHAR(40) NOT NULL DEFAULT 'natacion' AFTER modality;
ALTER TABLE mod_water_enrollments ADD COLUMN IF NOT EXISTS modality VARCHAR(20) NOT NULL DEFAULT 'curso' AFTER group_id;
ALTER TABLE mod_water_enrollments ADD COLUMN IF NOT EXISTS program_code VARCHAR(40) NOT NULL DEFAULT 'natacion' AFTER modality;
ALTER TABLE mod_water_sandbox_blocks ADD COLUMN IF NOT EXISTS is_frozen TINYINT(1) NOT NULL DEFAULT 0 AFTER allowed_categories_json;
ALTER TABLE mod_water_sandbox_blocks ADD COLUMN IF NOT EXISTS frozen_by_user_id INT NULL AFTER is_frozen;
ALTER TABLE mod_water_sandbox_blocks ADD COLUMN IF NOT EXISTS frozen_at DATETIME NULL AFTER frozen_by_user_id;
ALTER TABLE mod_water_students MODIFY COLUMN category ENUM('bebe', 'nino', 'adolescente', 'adulto') NOT NULL DEFAULT 'nino';

CREATE TABLE IF NOT EXISTS mod_water_operational_incidents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category VARCHAR(32) NOT NULL,
    title VARCHAR(160) NOT NULL,
    description VARCHAR(1000) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'abierta',
    assigned_user_id INT NULL,
    resolution VARCHAR(1000) NULL,
    resolved_at DATETIME NULL,
    created_by_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_water_incident_queue (status, category, created_at),
    INDEX idx_water_incident_assignee (assigned_user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_water_incident_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    incident_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    from_status VARCHAR(24) NULL,
    to_status VARCHAR(24) NULL,
    detail VARCHAR(500) NULL,
    actor_user_id INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_water_incident_history (incident_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE mod_water_enrollments e
INNER JOIN mod_water_groups g ON g.id = e.group_id
SET e.modality = g.modality, e.program_code = g.program_code;
