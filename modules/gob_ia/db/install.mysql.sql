-- NEX Obras · gob_ia — esquema mysql (4 tablas propias).

CREATE TABLE IF NOT EXISTS gob_riesgos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'retraso',
  nivel VARCHAR(191) NOT NULL DEFAULT 'medio',
  probabilidad DECIMAL(14,2) NOT NULL DEFAULT 0,
  descripcion TEXT NOT NULL,
  recomendacion TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  gestionado_by INT,
  gestionado_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_riesgos_obra (obra_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_paneles (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL DEFAULT 1,
  nombre TEXT NOT NULL,
  widgets_json TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_mercado (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  region TEXT NOT NULL,
  zona TEXT NOT NULL,
  precio_m2 DECIMAL(14,2) NOT NULL DEFAULT 0,
  tendencia_pct DECIMAL(14,2) NOT NULL DEFAULT 0,
  demanda VARCHAR(191) NOT NULL DEFAULT 'media',
  fecha TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_sentimientos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(191) NOT NULL DEFAULT 'encuesta',
  entity_id INT,
  client_id INT,
  texto TEXT NOT NULL,
  sentimiento VARCHAR(191) NOT NULL DEFAULT 'neutral',
  tema TEXT,
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
