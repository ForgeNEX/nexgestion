-- NEX Obras · gob_presupuestos — esquema mysql (7 tablas propias).

CREATE TABLE IF NOT EXISTS gob_presupuestos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  client_id INT NOT NULL,
  oportunidad_id INT,
  obra_id INT,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  plantilla_id INT,
  superficie_m2 DECIMAL(14,2),
  pem DECIMAL(14,2) NOT NULL DEFAULT 0,
  gg_pct DECIMAL(14,2) NOT NULL DEFAULT 13,
  bi_pct DECIMAL(14,2) NOT NULL DEFAULT 6,
  indirectos_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  margen_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  pec DECIMAL(14,2) NOT NULL DEFAULT 0,
  valido_hasta TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
  version INT NOT NULL DEFAULT 1,
  parent_id INT,
  resumen_ia TEXT,
  notas TEXT,
  created_by INT NOT NULL DEFAULT 1,
  aprobado_por INT,
  aprobado_at DATETIME,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_pre_estado (estado),
  KEY idx_gob_pre_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_presupuesto_capitulos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  presupuesto_id INT NOT NULL,
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  nombre TEXT NOT NULL,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_gob_cap_pre (presupuesto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_presupuesto_partidas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  presupuesto_id INT NOT NULL,
  capitulo_id INT NOT NULL,
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  cantidad DECIMAL(14,2) NOT NULL DEFAULT 1,
  precio_material DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_mano_obra DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_indirecto DECIMAL(14,2) NOT NULL DEFAULT 0,
  precio_unitario DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  material_id INT,
  proveedor_id INT,
  categoria_mo TEXT,
  horas_mo DECIMAL(14,2) NOT NULL DEFAULT 0,
  rendimiento TEXT,
  fuente_precio VARCHAR(191) NOT NULL DEFAULT 'manual',
  orden INT NOT NULL DEFAULT 100,
  KEY idx_gob_par_pre (presupuesto_id),
  KEY idx_gob_par_cap (capitulo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_precios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio_base DECIMAL(14,2) NOT NULL DEFAULT 0,
  fuente VARCHAR(191) NOT NULL DEFAULT 'propio',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_precios_cod (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_catalogo (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_plantillas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  gg_pct DECIMAL(14,2) NOT NULL DEFAULT 13,
  bi_pct DECIMAL(14,2) NOT NULL DEFAULT 6,
  indirectos_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  favorita TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_plantilla_partidas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plantilla_id INT NOT NULL,
  capitulo VARCHAR(191) NOT NULL DEFAULT 'General',
  codigo VARCHAR(191) NOT NULL DEFAULT '',
  descripcion TEXT NOT NULL,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  cantidad_ref DECIMAL(14,2) NOT NULL DEFAULT 1,
  categoria_mo TEXT,
  horas_mo DECIMAL(14,2) NOT NULL DEFAULT 0,
  material_id INT,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_gob_pltpar_plt (plantilla_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Histórico de evolución de precios del banco (gobp_historico_ensure_schema en
-- lib.php la crea también en caliente para instalaciones previas a esta versión).
CREATE TABLE IF NOT EXISTS gob_banco_precios_historico (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  precio_anterior DECIMAL(12,2) NOT NULL DEFAULT 0,
  precio_nuevo DECIMAL(12,2) NOT NULL DEFAULT 0,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  origen VARCHAR(20) NOT NULL DEFAULT 'edicion',
  KEY idx_gbph_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
