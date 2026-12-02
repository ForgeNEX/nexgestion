ALTER TABLE mod_energia_comercializadoras ADD COLUMN modo_retro_comision TEXT;
ALTER TABLE mod_energia_comercializadoras ADD COLUMN modo_proporcional INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_comercializadoras ADD COLUMN retro_comision_dias INTEGER;
ALTER TABLE mod_energia_comercializadoras ADD COLUMN email_requerido_contratos INTEGER NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_comercializadoras ADD COLUMN notificacion_email TEXT;
ALTER TABLE mod_energia_comercializadoras ADD COLUMN valor_mantenimiento NUMERIC NOT NULL DEFAULT 0;
ALTER TABLE mod_energia_comercializadoras ADD COLUMN docs_obligatorios TEXT;
ALTER TABLE mod_energia_comercializadoras ADD COLUMN logo TEXT;

CREATE TABLE IF NOT EXISTS mod_energia_tarifas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  comercializadora_id INTEGER NOT NULL,
  nombre TEXT NOT NULL,
  tipo_suministro TEXT NOT NULL DEFAULT 'electricidad',
  codigo_tarifa TEXT,
  num_periodos INTEGER NOT NULL DEFAULT 1,
  precios_json TEXT,
  condiciones_json TEXT,
  tipo_cliente TEXT NOT NULL DEFAULT 'ambos',
  renovacion_automatica INTEGER NOT NULL DEFAULT 1,
  permanencia_meses INTEGER NOT NULL DEFAULT 0,
  activa INTEGER NOT NULL DEFAULT 1,
  vigente_desde TEXT,
  vigente_hasta TEXT,
  notas TEXT,
  descripcion TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_tarifas_comercializadora ON mod_energia_tarifas(comercializadora_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_tarifas_tipo ON mod_energia_tarifas(tipo_suministro);
CREATE INDEX IF NOT EXISTS idx_mod_energia_tarifas_activa ON mod_energia_tarifas(activa);

ALTER TABLE mod_energia_contratos ADD COLUMN tarifa_id INTEGER;
ALTER TABLE mod_energia_contratos ADD COLUMN tarifa_gas_id INTEGER;
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_tarifa ON mod_energia_contratos(tarifa_id);
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_tarifa_gas ON mod_energia_contratos(tarifa_gas_id);
