-- NEX Obras · gob_obras — esquema mysql (9 tablas propias, incl. libro mayor gob_costes).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

CREATE TABLE IF NOT EXISTS gob_obras (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  client_id INT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  presupuesto_id INT,
  direccion TEXT,
  geolocalizacion TEXT,
  fecha_inicio TEXT,
  fecha_fin_prevista TEXT,
  fecha_fin_real TEXT,
  jefe_obra_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'planificacion',
  progreso_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe_contratado DECIMAL(14,2) NOT NULL DEFAULT 0,
  umbral_desviacion_pct DECIMAL(14,2) NOT NULL DEFAULT 10,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_obras_estado (estado),
  KEY idx_gob_obras_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_crono_tareas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  nombre TEXT NOT NULL,
  fecha_inicio TEXT NOT NULL,
  fecha_fin TEXT NOT NULL,
  dependencia_id INT,
  responsable TEXT,
  progreso_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  es_hito INT NOT NULL DEFAULT 0,
  orden INT NOT NULL DEFAULT 100,
  KEY idx_gob_crono_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_tareas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  titulo TEXT NOT NULL,
  descripcion TEXT,
  responsable_id INT,
  prioridad VARCHAR(191) NOT NULL DEFAULT 'media',
  fecha_limite TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  recursos TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_tareas_obra (obra_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_subcontratas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  proveedor_id INT NOT NULL,
  tipo_trabajo TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  estado VARCHAR(191) NOT NULL DEFAULT 'activa',
  puntualidad INT,
  calidad INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_sub_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_subcontrata_hitos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  subcontrata_id INT NOT NULL,
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT,
  pagado INT NOT NULL DEFAULT 0,
  pagado_at TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  nombre TEXT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'otro',
  version INT NOT NULL DEFAULT 1,
  file_name TEXT,
  notas TEXT,
  visible_cliente INT NOT NULL DEFAULT 0,
  uploaded_by INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_docs_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_incidencias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  ambito VARCHAR(191) NOT NULL DEFAULT 'obra',
  obra_id INT,
  client_id INT,
  tipo VARCHAR(191) NOT NULL DEFAULT 'otro',
  titulo TEXT NOT NULL,
  descripcion TEXT,
  evidencias TEXT,
  geolocalizacion TEXT,
  responsable_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'abierta',
  fecha_limite TEXT,
  fecha_resolucion TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_inc_ambito (ambito, estado),
  KEY idx_gob_inc_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_incidencia_acciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  incidencia_id INT NOT NULL,
  accion TEXT NOT NULL,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_costes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  partida_id INT,
  categoria VARCHAR(191) NOT NULL DEFAULT 'otros',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  origen_id INT,
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_costes_obra (obra_id, categoria),
  UNIQUE KEY uq_gob_costes_origen (origen, origen_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Caché de geocodificación (Nominatim/OpenStreetMap): ver install.sqlite.sql.
CREATE TABLE IF NOT EXISTS gob_geocache (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  direccion_norm VARCHAR(191) NOT NULL UNIQUE,
  direccion TEXT NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lon DECIMAL(10,7) NOT NULL,
  display_name TEXT,
  origen VARCHAR(32) NOT NULL DEFAULT 'nominatim',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
