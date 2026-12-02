ALTER TABLE mod_energia_estados
  ADD COLUMN transition_kind VARCHAR(20) NOT NULL DEFAULT 'normal' AFTER activo,
  ADD COLUMN requires_motive TINYINT(1) NOT NULL DEFAULT 0 AFTER transition_kind,
  ADD COLUMN requires_operational_date TINYINT(1) NOT NULL DEFAULT 0 AFTER requires_motive,
  ADD COLUMN operational_date_field VARCHAR(40) NULL AFTER requires_operational_date,
  ADD COLUMN marks_urgent TINYINT(1) NOT NULL DEFAULT 0 AFTER operational_date_field,
  ADD COLUMN allowed_when_paid TINYINT(1) NOT NULL DEFAULT 0 AFTER marks_urgent,
  ADD COLUMN automation_event VARCHAR(80) NULL AFTER allowed_when_paid;

UPDATE mod_energia_estados SET requires_operational_date = 1, operational_date_field = 'fecha_activacion', automation_event = 'contract.activated' WHERE clave = 'activo';
UPDATE mod_energia_estados SET requires_operational_date = 1, operational_date_field = 'fecha_cancelacion', automation_event = 'contract.dropped' WHERE clave IN ('cancelado', 'baja_anticipada', 'cortado');
UPDATE mod_energia_estados SET transition_kind = 'incident', requires_motive = 1 WHERE clave IN ('incidencia', 'rechazado', 'no_viable', 'cortado', 'titular_incorrecto');
UPDATE mod_energia_estados SET marks_urgent = 1 WHERE clave IN ('incidencia', 'baja_anticipada', 'cancelado', 'rechazado', 'titular_incorrecto', 'scoring', 'cortado', 'no_viable');
UPDATE mod_energia_estados SET allowed_when_paid = 1 WHERE clave = 'baja_anticipada';
UPDATE mod_energia_estados SET automation_event = 'contract.dropped' WHERE clave IN ('rechazado', 'no_viable');
UPDATE mod_energia_estados SET automation_event = 'contract.expired' WHERE clave = 'vencido';
