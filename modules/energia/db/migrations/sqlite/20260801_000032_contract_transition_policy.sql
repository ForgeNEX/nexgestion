ALTER TABLE mod_energia_estados ADD COLUMN transition_kind TEXT NOT NULL DEFAULT 'normal';
ALTER TABLE mod_energia_estados ADD COLUMN requires_motive INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_estados ADD COLUMN requires_operational_date INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_estados ADD COLUMN operational_date_field TEXT DEFAULT NULL;
ALTER TABLE mod_energia_estados ADD COLUMN marks_urgent INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_estados ADD COLUMN allowed_when_paid INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_estados ADD COLUMN automation_event TEXT DEFAULT NULL;

UPDATE mod_energia_estados SET requires_operational_date = 1, operational_date_field = 'fecha_activacion', automation_event = 'contract.activated' WHERE clave = 'activo';
UPDATE mod_energia_estados SET requires_operational_date = 1, operational_date_field = 'fecha_cancelacion', automation_event = 'contract.dropped' WHERE clave IN ('cancelado', 'baja_anticipada', 'cortado');
UPDATE mod_energia_estados SET transition_kind = 'incident', requires_motive = 1 WHERE clave IN ('incidencia', 'rechazado', 'no_viable', 'cortado', 'titular_incorrecto');
UPDATE mod_energia_estados SET marks_urgent = 1 WHERE clave IN ('incidencia', 'baja_anticipada', 'cancelado', 'rechazado', 'titular_incorrecto', 'scoring', 'cortado', 'no_viable');
UPDATE mod_energia_estados SET allowed_when_paid = 1 WHERE clave = 'baja_anticipada';
UPDATE mod_energia_estados SET automation_event = 'contract.dropped' WHERE clave IN ('rechazado', 'no_viable');
UPDATE mod_energia_estados SET automation_event = 'contract.expired' WHERE clave = 'vencido';
