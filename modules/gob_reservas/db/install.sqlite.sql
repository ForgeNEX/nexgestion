-- NEX Obras · gob_reservas — instalación SQLite (idempotente).
-- Tabla PROPIA del módulo (CREATE del monolito con prefijo renombrado a
-- gob_). Sin índices propios en el monolito; los enums forma_pago/estado
-- se validan por catálogo PHP (gob_formas_pago / gobr_estados_preventa).

CREATE TABLE IF NOT EXISTS gob_preventas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    oportunidad_id INTEGER,
    client_id INTEGER NOT NULL,
    condiciones TEXT,
    importe_senal REAL NOT NULL DEFAULT 0,
    forma_pago TEXT NOT NULL DEFAULT 'transferencia', -- transferencia|domiciliacion|tarjeta|efectivo
    estado TEXT NOT NULL DEFAULT 'pendiente',  -- pendiente|confirmada|cancelada
    fecha TEXT NOT NULL,
    contrato_generado INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Registro de recordatorios de cobro de señal enviados a demanda (bajo pulsación
-- del comercial, nunca automático). Sin proveedor SMTP propio en la suite
-- (ver MAIL_AND_COMMUNICATIONS_CONTRACT.md): esta tabla es el registro/auditoría
-- del envío, no el transporte del mensaje.
CREATE TABLE IF NOT EXISTS gob_preventa_recordatorios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    preventa_id INTEGER NOT NULL,
    user_id INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gobr_recordatorios_pv ON gob_preventa_recordatorios(preventa_id);
