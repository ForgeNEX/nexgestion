ALTER TABLE mod_energia_comercializadoras
  ADD COLUMN modo_retro_comision VARCHAR(50) NULL,
  ADD COLUMN modo_proporcional TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN retro_comision_dias INT NULL,
  ADD COLUMN email_requerido_contratos TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN notificacion_email VARCHAR(255) NULL,
  ADD COLUMN valor_mantenimiento DECIMAL(12,2) NOT NULL DEFAULT 0,
  ADD COLUMN docs_obligatorios JSON NULL,
  ADD COLUMN logo VARCHAR(255) NULL;

CREATE TABLE IF NOT EXISTS mod_energia_tarifas (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  comercializadora_id INT NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  tipo_suministro ENUM('electricidad','gas','alarmas','fibra','movil','caes') NOT NULL DEFAULT 'electricidad',
  codigo_tarifa VARCHAR(40) NULL,
  num_periodos TINYINT UNSIGNED NOT NULL DEFAULT 1,
  precios_json JSON NULL,
  condiciones_json JSON NULL,
  tipo_cliente ENUM('residencial','empresa','ambos') NOT NULL DEFAULT 'ambos',
  renovacion_automatica TINYINT(1) NOT NULL DEFAULT 1,
  permanencia_meses SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  activa TINYINT(1) NOT NULL DEFAULT 1,
  vigente_desde DATE NULL,
  vigente_hasta DATE NULL,
  notas TEXT NULL,
  descripcion TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_mod_energia_tarifas_comercializadora (comercializadora_id),
  INDEX idx_mod_energia_tarifas_tipo (tipo_suministro),
  INDEX idx_mod_energia_tarifas_activa (activa),
  INDEX idx_mod_energia_tarifas_vigencia (vigente_desde, vigente_hasta),
  CONSTRAINT fk_mod_energia_tarifas_comercializadora FOREIGN KEY (comercializadora_id) REFERENCES mod_energia_comercializadoras(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE mod_energia_contratos
  ADD COLUMN tarifa_id BIGINT NULL,
  ADD COLUMN tarifa_gas_id BIGINT NULL,
  ADD INDEX idx_mod_energia_contratos_tarifa (tarifa_id),
  ADD INDEX idx_mod_energia_contratos_tarifa_gas (tarifa_gas_id),
  ADD CONSTRAINT fk_mod_energia_contratos_tarifa FOREIGN KEY (tarifa_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_mod_energia_contratos_tarifa_gas FOREIGN KEY (tarifa_gas_id) REFERENCES mod_energia_tarifas(id) ON DELETE SET NULL;
