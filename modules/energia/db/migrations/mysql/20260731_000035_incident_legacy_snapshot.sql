ALTER TABLE mod_energia_incidencias
  ADD COLUMN legacy_estado VARCHAR(60) NULL AFTER legacy_iberlux_id,
  ADD COLUMN legacy_prioridad VARCHAR(30) NULL AFTER legacy_estado,
  ADD COLUMN legacy_payload_json JSON NULL AFTER legacy_prioridad;
