-- NEX Obras (suite gob_*) · gob_base — esquema mysql (5 tablas transversales).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

CREATE TABLE IF NOT EXISTS gob_settings (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  valor TEXT,
  grupo VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_notificaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL DEFAULT 1,
  tipo VARCHAR(191) NOT NULL DEFAULT 'info',
  titulo TEXT NOT NULL,
  mensaje TEXT,
  link TEXT,
  is_read INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_notif_user (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_auditoria (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  modulo TEXT NOT NULL,
  entidad VARCHAR(191) NOT NULL,
  entidad_id INT NOT NULL DEFAULT 0,
  accion TEXT NOT NULL,
  campo TEXT,
  valor_old TEXT,
  valor_new TEXT,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_audit_ent (entidad, entidad_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_numeracion (
  prefijo VARCHAR(20) NOT NULL,
  anio INT NOT NULL,
  ultimo INT NOT NULL DEFAULT 0,
  PRIMARY KEY (prefijo, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_categorias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label TEXT NOT NULL,
  coste_hora_convenio DECIMAL(14,2) NOT NULL DEFAULT 0,
  coste_hora_real DECIMAL(14,2),
  rendimiento_ref DECIMAL(14,2),
  justificacion_ajuste TEXT,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Datos maestros / reference data (necesarios para operar, NO son datos demo) ──
-- Categorías de oficio del convenio de construcción con su coste/hora de convenio.
-- coste_hora_real queda NULL hasta que el job lo calcule desde fichajes reales.
-- Idempotente (nombre es UNIQUE): reinstalar no duplica.
INSERT IGNORE INTO gob_categorias (nombre, label, coste_hora_convenio, coste_hora_real) VALUES
  ('oficial_1a',   'Oficial 1ª',   24.50, NULL),
  ('oficial_2a',   'Oficial 2ª',   22.10, NULL),
  ('peon',         'Peón',         19.80, NULL),
  ('electricista', 'Electricista', 26.00, NULL),
  ('fontanero',    'Fontanero',    25.50, NULL),
  ('encargado',    'Encargado',    29.00, NULL),
  ('alicatador',   'Alicatador',   24.00, NULL),
  ('pintor',       'Pintor',       22.50, NULL);

-- Catálogos configurables por empresa (v1.1): overrides y claves nuevas de las
-- listas de la suite. Las claves de serie viven en el código de cada módulo.
CREATE TABLE IF NOT EXISTS gob_catalogos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(100) NOT NULL,
  clave VARCHAR(100) NOT NULL,
  label VARCHAR(191) NOT NULL DEFAULT '',
  color VARCHAR(30) NOT NULL DEFAULT '',
  orden INT NULL,
  activo TINYINT NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gob_catalogos (tipo, clave),
  KEY idx_gob_catalogos_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
