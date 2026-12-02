ALTER TABLE mod_water_groups ADD COLUMN modality TEXT NOT NULL DEFAULT 'curso';
ALTER TABLE mod_water_groups ADD COLUMN program_code TEXT NOT NULL DEFAULT 'natacion';
ALTER TABLE mod_water_enrollments ADD COLUMN modality TEXT NOT NULL DEFAULT 'curso';
ALTER TABLE mod_water_enrollments ADD COLUMN program_code TEXT NOT NULL DEFAULT 'natacion';
ALTER TABLE mod_water_sandbox_blocks ADD COLUMN is_frozen INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_water_sandbox_blocks ADD COLUMN frozen_by_user_id INTEGER NULL;
ALTER TABLE mod_water_sandbox_blocks ADD COLUMN frozen_at TEXT NULL;

CREATE TABLE IF NOT EXISTS mod_water_operational_incidents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category TEXT NOT NULL,
    title TEXT NOT NULL,
    description TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'abierta',
    assigned_user_id INTEGER NULL,
    resolution TEXT NULL,
    resolved_at TEXT NULL,
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_water_incident_queue ON mod_water_operational_incidents (status, category, created_at);
CREATE INDEX IF NOT EXISTS idx_water_incident_assignee ON mod_water_operational_incidents (assigned_user_id, status);

CREATE TABLE IF NOT EXISTS mod_water_incident_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    incident_id INTEGER NOT NULL,
    event_type TEXT NOT NULL,
    from_status TEXT NULL,
    to_status TEXT NULL,
    detail TEXT NULL,
    actor_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_water_incident_history ON mod_water_incident_history (incident_id, created_at);

CREATE TABLE IF NOT EXISTS mod_water_sandbox_excedentes (
    student_id INTEGER PRIMARY KEY,
    reject_reason TEXT NULL
);

UPDATE mod_water_enrollments
SET modality = (SELECT modality FROM mod_water_groups g WHERE g.id = mod_water_enrollments.group_id),
    program_code = (SELECT program_code FROM mod_water_groups g WHERE g.id = mod_water_enrollments.group_id);
