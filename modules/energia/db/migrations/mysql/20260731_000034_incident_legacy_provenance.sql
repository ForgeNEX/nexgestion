ALTER TABLE mod_energia_incidencias
  ADD COLUMN legacy_iberlux_id BIGINT NULL AFTER id,
  ADD UNIQUE KEY uq_mod_energia_incidencias_legacy_iberlux_id (legacy_iberlux_id);
