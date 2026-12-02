-- NEX Obras · gob_postventa — esquema mysql (1 tabla propia; incidencias en gob_obras).

CREATE TABLE IF NOT EXISTS gob_garantias (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  obra_id INT NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'acabados',
  fecha_inicio TEXT NOT NULL,
  duracion_meses INT NOT NULL DEFAULT 12,
  fecha_fin TEXT NOT NULL,
  estado VARCHAR(191) NOT NULL DEFAULT 'activa',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_gar_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
