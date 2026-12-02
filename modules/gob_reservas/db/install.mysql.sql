-- NEX Obras · gob_reservas — instalación MySQL (idempotente).
-- Tabla PROPIA del módulo (CREATE del monolito con prefijo renombrado a
-- gob_). Sin índices propios en el monolito; los enums forma_pago/estado
-- se validan por catálogo PHP (gob_formas_pago / gobr_estados_preventa).

CREATE TABLE IF NOT EXISTS gob_preventas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  oportunidad_id INT,
  client_id INT NOT NULL,
  condiciones TEXT,
  importe_senal DECIMAL(14,2) NOT NULL DEFAULT 0,
  forma_pago VARCHAR(191) NOT NULL DEFAULT 'transferencia',
  estado VARCHAR(191) NOT NULL DEFAULT 'pendiente',
  fecha TEXT NOT NULL,
  contrato_generado INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registro de recordatorios de cobro de señal enviados a demanda (bajo pulsación
-- del comercial, nunca automático). Sin proveedor SMTP propio en la suite
-- (ver MAIL_AND_COMMUNICATIONS_CONTRACT.md): esta tabla es el registro/auditoría
-- del envío, no el transporte del mensaje.
CREATE TABLE IF NOT EXISTS gob_preventa_recordatorios (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  preventa_id INT NOT NULL,
  user_id INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gobr_recordatorios_pv (preventa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
