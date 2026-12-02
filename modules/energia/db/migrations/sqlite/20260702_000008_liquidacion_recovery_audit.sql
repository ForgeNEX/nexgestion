ALTER TABLE mod_energia_liquidacion_items ADD COLUMN recovery_status TEXT DEFAULT NULL;
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN recovery_notes TEXT DEFAULT NULL;
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN recovery_resolved_at TEXT DEFAULT NULL;
