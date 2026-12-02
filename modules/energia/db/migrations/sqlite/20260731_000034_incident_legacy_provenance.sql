ALTER TABLE mod_energia_incidencias ADD COLUMN legacy_iberlux_id INTEGER;
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_energia_incidencias_legacy_iberlux_id
  ON mod_energia_incidencias(legacy_iberlux_id)
  WHERE legacy_iberlux_id IS NOT NULL;
