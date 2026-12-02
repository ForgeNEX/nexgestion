-- NEX Obras · gob_seguimientos — instalación MySQL (idempotente).
-- Tablas PROPIAS del módulo (monolito go_* → gob_*; índices renombrados
-- también: en SQLite los nombres de índice son globales y chocarían con
-- el monolito CORECONS si conviven en la misma BD).

CREATE TABLE IF NOT EXISTS gob_leads (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  empresa TEXT,
  telefono TEXT,
  email TEXT,
  canal VARCHAR(191) NOT NULL DEFAULT 'manual',
  tipo_proyecto VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  zona TEXT,
  presupuesto_estimado DECIMAL(14,2),
  clasificacion VARCHAR(191) NOT NULL DEFAULT 'frio',
  score INT NOT NULL DEFAULT 0,
  prob_cierre DECIMAL(14,2) NOT NULL DEFAULT 0,
  estado VARCHAR(191) NOT NULL DEFAULT 'nuevo',
  motivo_descarte TEXT,
  agente_id INT,
  client_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_leads_estado (estado, clasificacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_oportunidades (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  lead_id INT,
  client_id INT,
  nombre TEXT NOT NULL,
  tipo_obra VARCHAR(191) NOT NULL DEFAULT 'reforma_integral',
  importe_estimado DECIMAL(14,2) NOT NULL DEFAULT 0,
  etapa VARCHAR(191) NOT NULL DEFAULT 'contacto',
  etapa_desde DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado VARCHAR(191) NOT NULL DEFAULT 'abierta',
  motivo_perdida VARCHAR(64) NULL,           -- clave de gobs_motivos_perdida() (catálogo configurable)
  motivo_perdida_detalle TEXT,               -- matiz libre opcional del comercial
  prob_cierre DECIMAL(14,2) NOT NULL DEFAULT 0,
  agente_id INT,
  presupuesto_id INT,
  tipo_pipeline VARCHAR(64) NOT NULL DEFAULT 'obra',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_go_opp_etapa (estado, etapa),
  KEY idx_go_opp_pipeline (tipo_pipeline)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial de movimientos de etapa (funnel de conversión con datos reales).
CREATE TABLE IF NOT EXISTS gob_etapa_historial (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  oportunidad_id INT NOT NULL,
  etapa_anterior VARCHAR(191) NULL,
  etapa_nueva VARCHAR(191) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_etapa_hist_opp (oportunidad_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tareas / recordatorios ligados a una oportunidad del pipeline.
CREATE TABLE IF NOT EXISTS gob_opp_tareas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  oportunidad_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  fecha_limite DATE NULL,
  completada TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_opp_tareas_opp (oportunidad_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_etapas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  clave VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  icon VARCHAR(64) NOT NULL DEFAULT 'circle',
  orden INT NOT NULL DEFAULT 0,
  activo TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Datos maestros: etapas de serie del pipeline (el <select>/kanban las necesita;
-- BUILD_SPEC §6: INSERT IGNORE en los DOS install, no solo en el seed).
INSERT IGNORE INTO gob_etapas (clave, label, color, icon, orden) VALUES
    ('contacto',    'Contacto',          'slate',   'phone',      1),
    ('visita',      'Visita / Medición', 'blue',    'map-pin',    2),
    ('presupuesto', 'Presupuesto',       'indigo',  'calculator', 3),
    ('negociacion', 'Negociación',       'amber',   'handshake',  4),
    ('firma',       'Firma',             'emerald', 'pen-line',   5);
