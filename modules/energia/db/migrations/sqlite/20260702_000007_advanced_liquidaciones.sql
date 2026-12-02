ALTER TABLE mod_energia_liquidaciones ADD COLUMN total_directores NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_liquidaciones ADD COLUMN total_gerentes NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_liquidaciones ADD COLUMN total_recuperaciones NUMERIC NOT NULL DEFAULT 0;

ALTER TABLE mod_energia_liquidacion_items ADD COLUMN director_user_id INTEGER DEFAULT NULL;
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN manager_user_id INTEGER DEFAULT NULL;
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN tipo_linea TEXT NOT NULL DEFAULT 'comision';
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN motivo_ajuste TEXT DEFAULT NULL;
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN importe_director NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_liquidacion_items ADD COLUMN importe_gerente NUMERIC NOT NULL DEFAULT 0;
CREATE INDEX IF NOT EXISTS idx_mod_energia_liq_items_tipo ON mod_energia_liquidacion_items(tipo_linea);
