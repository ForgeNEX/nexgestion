-- NEX Obras · gob_finanzas — esquema mysql (4 tablas propias).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

CREATE TABLE IF NOT EXISTS gob_certificaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  obra_id INT NOT NULL,
  fase TEXT NOT NULL,
  pct_completado DECIMAL(14,2) NOT NULL DEFAULT 0,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  evidencias TEXT,
  factura_id INT,
  estado VARCHAR(191) NOT NULL DEFAULT 'emitida',
  fecha TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_cert_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_facturas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(191) NOT NULL UNIQUE,
  direccion VARCHAR(191) NOT NULL DEFAULT 'emitida',
  client_id INT,
  proveedor_id INT,
  obra_id INT,
  certificacion_id INT,
  pedido_id INT,
  concepto TEXT,
  base DECIMAL(14,2) NOT NULL DEFAULT 0,
  iva_pct DECIMAL(14,2) NOT NULL DEFAULT 21,
  iva DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  forma_pago VARCHAR(191) NOT NULL DEFAULT 'transferencia',
  condicion_pago TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'emitida',
  fecha TEXT NOT NULL,
  vencimiento TEXT,
  pagada_at TEXT,
  rectifica_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_fac_dir (direccion, estado),
  KEY idx_gob_fac_obra (obra_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_tesoreria (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(191) NOT NULL DEFAULT 'cobro',
  concepto TEXT NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  fecha_prevista VARCHAR(191) NOT NULL,
  fecha_real TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'previsto',
  obra_id INT,
  factura_id INT,
  conciliado TINYINT NOT NULL DEFAULT 0,
  conciliado_ref VARCHAR(255),
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_tes_estado (estado, fecha_prevista)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_avales (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo VARCHAR(191) NOT NULL DEFAULT 'aval',
  concepto TEXT NOT NULL,
  entidad TEXT,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  obra_id INT,
  fecha_vencimiento TEXT,
  estado VARCHAR(191) NOT NULL DEFAULT 'activo',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── D-ola 2026-07-27: documentos y doble aprobación de certificaciones ───────
CREATE TABLE IF NOT EXISTS gob_certificacion_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  certificacion_id INT NOT NULL,
  nombre VARCHAR(191) NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'foto',
  version INT NOT NULL DEFAULT 1,
  file_name VARCHAR(255),
  notas TEXT,
  uploaded_by INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_certdoc_cert (certificacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gob_certificacion_aprobaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  certificacion_id INT NOT NULL,
  user_id INT NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gob_certapr (certificacion_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── D-ola 2026-07-27: recordatorios de facturas vencidas ─────────────────────
CREATE TABLE IF NOT EXISTS gob_factura_recordatorios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  factura_id INT NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  user_id INT,
  canal VARCHAR(32) NOT NULL DEFAULT 'registro',
  KEY idx_gob_facrec_fac (factura_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── D-ola 2026-07-27: contratos de mantenimiento (facturación recurrente) ────
CREATE TABLE IF NOT EXISTS gob_contratos_mantenimiento (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  client_id INT NOT NULL,
  obra_id INT,
  concepto VARCHAR(255) NOT NULL,
  importe DECIMAL(14,2) NOT NULL DEFAULT 0,
  iva_pct DECIMAL(14,2) NOT NULL DEFAULT 21,
  periodicidad VARCHAR(32) NOT NULL DEFAULT 'mensual',
  proxima_fecha TEXT NOT NULL,
  activo TINYINT NOT NULL DEFAULT 1,
  auto_generar TINYINT NOT NULL DEFAULT 0,   -- 1 = el ciclo vencido entra en «Generar todas las pendientes»
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_contmant_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── D-ola 2026-07-28: justificantes adjuntos de facturas (recibidas) ─────────
CREATE TABLE IF NOT EXISTS gob_factura_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  factura_id INT NOT NULL,
  nombre VARCHAR(191) NOT NULL,
  tipo VARCHAR(191) NOT NULL DEFAULT 'factura',  -- factura|justificante|albaran|otro
  version INT NOT NULL DEFAULT 1,
  file_name VARCHAR(255),
  notas TEXT,
  uploaded_by INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gob_facdoc_fac (factura_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nota: conciliado/conciliado_ref ya van en el CREATE TABLE gob_tesoreria de
-- arriba (fresh install). Para instalaciones YA existentes con la tabla previa
-- a esta ola, gobf_ensure_schema() en runtime (lib.php) añade las columnas
-- idempotentemente sin necesidad de relanzar este script.
