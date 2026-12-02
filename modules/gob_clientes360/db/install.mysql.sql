-- NEX Obras · gob_clientes360 — install (MySQL).
-- Tabla PROPIA del módulo: gob_interacciones (timeline 360º de clientes).

CREATE TABLE IF NOT EXISTS gob_interacciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(191) NOT NULL DEFAULT 'lead',
  entity_id INT NOT NULL,
  client_id INT,
  tipo VARCHAR(191) NOT NULL DEFAULT 'nota',
  titulo TEXT NOT NULL,
  detalle TEXT,
  geolocalizacion TEXT,
  fecha TEXT,
  sentimiento TEXT,
  user_id INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_inter_ent (entity_type, entity_id),
  KEY idx_gob_inter_cli (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
