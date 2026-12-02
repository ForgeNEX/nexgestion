ALTER TABLE mod_energia_liquidacion_revisiones
  ADD COLUMN summary_snapshot_json JSON NULL AFTER preflight_snapshot_json;
