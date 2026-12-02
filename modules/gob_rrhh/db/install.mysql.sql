-- NEX Obras · gob_rrhh — install MySQL (producción). Tablas PROPIAS del módulo,
-- renombradas go_→gob_ del monolito gestion_obras.
-- gob_categorias (oficios) es de gob_base; gob_costes es de gob_obras.
-- obra_id es NULLABLE: el módulo Obras puede no estar instalado.

CREATE TABLE IF NOT EXISTS gob_trabajadores (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  categoria VARCHAR(191) NOT NULL DEFAULT 'peon',
  coste_hora DECIMAL(14,2) NOT NULL DEFAULT 0,
  telefono TEXT,
  email TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  fecha_alta TEXT,
  es_jefe_obra INT NOT NULL DEFAULT 0,
  user_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_trab_estado (estado, categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_fichajes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  obra_id INT,
  partida_id INT,
  fecha VARCHAR(191) NOT NULL,
  horas DECIMAL(14,2) NOT NULL DEFAULT 0,
  tipo VARCHAR(191) NOT NULL DEFAULT 'normal',
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  parte_id INT,
  hora_inicio VARCHAR(8),
  hora_fin VARCHAR(8),
  lat DECIMAL(10,6),
  lng DECIMAL(10,6),
  desde_app INT NOT NULL DEFAULT 0,
  horas_extra DECIMAL(14,2) NOT NULL DEFAULT 0,
  horas_nocturnas DECIMAL(14,2) NOT NULL DEFAULT 0,
  dist_obra_m DECIMAL(14,2) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_fich_obra (obra_id, fecha),
  KEY idx_gob_fich_trab (trabajador_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_partes (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  obra_id INT,
  fecha VARCHAR(191) NOT NULL,
  tareas TEXT,
  horas DECIMAL(14,2) NOT NULL DEFAULT 0,
  materiales TEXT,
  observaciones TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  sync_uid VARCHAR(191) UNIQUE,
  validado_by INT,
  validado_at TEXT,
  fotos TEXT,
  incidencia TEXT,
  incidencia_severidad VARCHAR(32),
  firma_file VARCHAR(255) NULL,
  firma_nombre VARCHAR(191) NULL,
  firma_at DATETIME NULL,
  firma_user_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_partes_obra (obra_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_ausencias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'vacaciones',
  fecha_inicio VARCHAR(191) NOT NULL,
  fecha_fin TEXT NOT NULL,
  turno TEXT,
  notas TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  obra_id INT,
  aprobado_by INT,
  aprobado_at TEXT,
  motivo_rechazo TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_aus_trab (trabajador_id, fecha_inicio),
  KEY idx_gob_aus_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_coste_hora_historico (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  categoria VARCHAR(191) NOT NULL,
  coste_hora DECIMAL(14,2) NOT NULL,
  fecha VARCHAR(191) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_coste_hist (categoria, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_coste_hora_trabajador (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL UNIQUE,
  coste_hora DECIMAL(14,2) NOT NULL,
  notas TEXT,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_rrhh_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  prl_id INT,
  nombre TEXT NOT NULL,
  tipo VARCHAR(64) NOT NULL DEFAULT 'otro',
  version INT NOT NULL DEFAULT 1,
  file_name TEXT,
  notas TEXT,
  uploaded_by INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_rrhh_docs_trab (trabajador_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_epis (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  epi TEXT NOT NULL,
  fecha_entrega TEXT NOT NULL,
  fecha_caducidad DATE NULL,
  notas TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_prl (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  formacion TEXT NOT NULL,
  estado VARCHAR(191) NOT NULL DEFAULT 'vigente',
  fecha TEXT,
  fecha_caducidad TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
