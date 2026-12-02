CREATE TABLE IF NOT EXISTS mod_energia_comisiones_config (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  comercializadora_id INTEGER NOT NULL,
  tarifa_id INTEGER DEFAULT NULL,
  importe_bruto_iberlux NUMERIC NOT NULL DEFAULT 0,
  notas TEXT DEFAULT NULL,
  activa INTEGER NOT NULL DEFAULT 1,
  legacy_iberlux_id INTEGER DEFAULT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE,
  FOREIGN KEY (tarifa_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_mod_energia_com_config_carrier_tariff ON mod_energia_comisiones_config(comercializadora_id, tarifa_id);

CREATE TABLE IF NOT EXISTS mod_energia_comisiones_objetivos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  contratos_desde INTEGER NOT NULL,
  contratos_hasta INTEGER DEFAULT NULL,
  importe_garantizado NUMERIC NOT NULL DEFAULT 0,
  comision_por_contrato NUMERIC NOT NULL DEFAULT 0,
  bonus_mant NUMERIC DEFAULT NULL,
  descripcion TEXT DEFAULT NULL,
  activo INTEGER NOT NULL DEFAULT 1,
  legacy_iberlux_id INTEGER DEFAULT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_objetivos_rango ON mod_energia_comisiones_objetivos(contratos_desde, contratos_hasta);

CREATE TABLE IF NOT EXISTS mod_energia_comisiones_reglas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  comercializadora_id INTEGER DEFAULT NULL,
  tarifa_id INTEGER DEFAULT NULL,
  beneficiario_tipo TEXT NOT NULL,
  beneficiario_user_id INTEGER DEFAULT NULL,
  beneficiario_gerencia_id INTEGER DEFAULT NULL,
  beneficiario_legacy_id INTEGER DEFAULT NULL,
  tipo_calculo TEXT NOT NULL DEFAULT 'fijo',
  valor NUMERIC NOT NULL DEFAULT 0,
  valor_mant NUMERIC DEFAULT NULL,
  activo INTEGER NOT NULL DEFAULT 1,
  legacy_iberlux_id INTEGER DEFAULT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE SET NULL,
  FOREIGN KEY (tarifa_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL,
  FOREIGN KEY (beneficiario_gerencia_id) REFERENCES mod_energia_gerencias(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_mod_energia_com_reglas_scope ON mod_energia_comisiones_reglas(comercializadora_id, tarifa_id, activo);
