-- NEX Obras · gob_mercado_precios — esquema mysql (4 tablas propias).
-- Reglas MySQL de la suite: nada de TEXT con DEFAULT ni TEXT en claves/UNIQUE
-- (VARCHAR(191)/VARCHAR(20)); fechas DATETIME; motor InnoDB utf8mb4.

CREATE TABLE IF NOT EXISTS gob_mp_estudios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(191) NOT NULL,
  concepto VARCHAR(191) NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'm2',
  municipio VARCHAR(191),
  provincia VARCHAR(191),
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  consulta VARCHAR(255) NOT NULL DEFAULT '',
  proveedor VARCHAR(191) NOT NULL DEFAULT 'duckduckgo',
  estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
  n_resultados INT NOT NULL DEFAULT 0,
  n_precios INT NOT NULL DEFAULT 0,
  precio_min DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_medio DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_max DECIMAL(14,2) NOT NULL DEFAULT 0,
  notas TEXT,
  created_by INT NOT NULL DEFAULT 1,
  buscado_at DATETIME,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_mp_est_estado (estado),
  KEY idx_gob_mp_est_concepto (concepto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_mp_resultados (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  estudio_id INT NOT NULL,
  posicion INT NOT NULL DEFAULT 0,
  titulo VARCHAR(255) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL,
  dominio VARCHAR(191) NOT NULL DEFAULT '',
  snippet TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'nuevo',
  http_code INT NOT NULL DEFAULT 0,
  texto_len INT NOT NULL DEFAULT 0,
  texto_extraido MEDIUMTEXT,
  n_precios INT NOT NULL DEFAULT 0,
  msg VARCHAR(255),
  capturado_at DATETIME,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_mp_res_est (estudio_id),
  KEY idx_gob_mp_res_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_mp_precios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  estudio_id INT,
  resultado_id INT,
  concepto VARCHAR(191) NOT NULL,
  descripcion TEXT,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio_min DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_medio DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_max DECIMAL(14,2) NOT NULL DEFAULT 0,
  incluye_iva TINYINT NOT NULL DEFAULT 0,
  incluye_mo TINYINT NOT NULL DEFAULT 1,
  municipio VARCHAR(191),
  provincia VARCHAR(191),
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  fecha_vigencia VARCHAR(20),
  fuente_nombre VARCHAR(191) NOT NULL DEFAULT '',
  fuente_url VARCHAR(500),
  fiabilidad VARCHAR(191) NOT NULL DEFAULT 'media',
  metodo VARCHAR(191) NOT NULL DEFAULT 'manual',
  verificado TINYINT NOT NULL DEFAULT 0,
  notas TEXT,
  banco_id INT NOT NULL DEFAULT 0,
  promovido_at DATETIME,
  created_by INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_mp_pre_est (estudio_id),
  KEY idx_gob_mp_pre_concepto (concepto),
  KEY idx_gob_mp_pre_muni (municipio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_mp_fuentes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  dominio VARCHAR(191) NOT NULL UNIQUE,
  nombre VARCHAR(191) NOT NULL DEFAULT '',
  tipo VARCHAR(191) NOT NULL DEFAULT 'web',
  fiabilidad VARCHAR(191) NOT NULL DEFAULT 'media',
  activo TINYINT NOT NULL DEFAULT 1,
  notas TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Datos maestros: fuentes de referencia del sector en España (ver install sqlite).
INSERT IGNORE INTO gob_mp_fuentes (dominio, nombre, tipo, fiabilidad, notas) VALUES
    ('generadordeprecios.info', 'Generador de Precios CYPE', 'banco_precios', 'alta', 'Banco de precios de referencia con desglose por partida y provincia.'),
    ('itec.es', 'ITeC · Banco BEDEC', 'banco_precios', 'alta', 'Banco estructurado de precios de la construcción.'),
    ('preoc.es', 'PREOC', 'banco_precios', 'alta', 'Precios de edificación y obra civil.'),
    ('juntadeandalucia.es', 'Junta de Andalucía · Banco de precios', 'administracion', 'alta', 'Base de costes de la construcción de Andalucía.'),
    ('cronoshare.com', 'Cronoshare', 'portal_reformas', 'media', 'Precios declarados por profesionales y usuarios.'),
    ('habitissimo.es', 'Habitissimo', 'portal_reformas', 'media', 'Presupuestos reales publicados por particulares.'),
    ('reformaster.es', 'Reformaster', 'portal_reformas', 'baja', 'Orientativo, sin desglose de partida.');
