-- NEX Obras · gob_compras — esquema mysql (7 tablas propias).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

CREATE TABLE IF NOT EXISTS gob_proveedores (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre TEXT NOT NULL,
  razon_social TEXT,
  nif TEXT,
  telefono TEXT,
  email TEXT,
  condiciones_pago TEXT,
  puntualidad INT NOT NULL DEFAULT 3,
  calidad INT NOT NULL DEFAULT 3,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_proveedor_evaluaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  proveedor_id INT NOT NULL,
  puntualidad INT NOT NULL DEFAULT 3,
  calidad INT NOT NULL DEFAULT 3,
  precio INT NOT NULL DEFAULT 3,
  comentario TEXT,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  user_id INT,
  KEY idx_gpe_prov (proveedor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_materiales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(191) NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  categoria VARCHAR(191) NOT NULL DEFAULT 'general',
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_tarifas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  material_id INT NOT NULL,
  proveedor_id INT NOT NULL,
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  unidad VARCHAR(191) NOT NULL DEFAULT 'ud',
  preferido INT NOT NULL DEFAULT 0,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (material_id, proveedor_id),
  KEY idx_gob_tarifas_mat (material_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_tarifa_historial (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tarifa_id INT NOT NULL,
  precio_anterior DECIMAL(14,2),
  precio_nuevo DECIMAL(14,2) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_pedidos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  proveedor_id INT NOT NULL,
  obra_id INT,
  presupuesto_id INT,
  origen VARCHAR(191) NOT NULL DEFAULT 'manual',
  estado VARCHAR(191) NOT NULL DEFAULT 'borrador',
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha TEXT NOT NULL,
  recibido_at TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_ped_estado (estado),
  KEY idx_gob_ped_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_pedido_lineas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  pedido_id INT NOT NULL,
  material_id INT,
  descripcion TEXT NOT NULL,
  cantidad DECIMAL(14,2) NOT NULL DEFAULT 1,
  precio DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  recibido INT NOT NULL DEFAULT 0,
  KEY idx_gob_pedlin_ped (pedido_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorías de material del catálogo/tarifas (gob_catalogo.categoria,
-- gob_materiales.categoria). nombre es la clave estable referenciada por esas
-- columnas: gestionable desde Catálogo de precios (crear/editar/eliminar).
CREATE TABLE IF NOT EXISTS gob_categorias_material (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(191) NOT NULL UNIQUE,
  label VARCHAR(191) NOT NULL,
  color VARCHAR(32) NOT NULL DEFAULT 'slate',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO gob_categorias_material (nombre, label, color) VALUES
  ('estructura',     'Estructura',     'indigo'),
  ('albanileria',    'Albañilería',    'orange'),
  ('fontaneria',     'Fontanería',     'sky'),
  ('electricidad',   'Electricidad',   'amber'),
  ('carpinteria',    'Carpintería',    'teal'),
  ('pintura',        'Pintura',        'fuchsia'),
  ('aislamiento',    'Aislamiento',    'violet'),
  ('revestimientos', 'Revestimientos', 'lime'),
  ('general',        'General',        'slate');
