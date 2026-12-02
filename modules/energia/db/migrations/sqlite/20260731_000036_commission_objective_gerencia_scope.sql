ALTER TABLE mod_energia_comisiones_objetivos ADD COLUMN gerencia_id INTEGER;
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_obj_gerencia ON mod_energia_comisiones_objetivos(gerencia_id);
