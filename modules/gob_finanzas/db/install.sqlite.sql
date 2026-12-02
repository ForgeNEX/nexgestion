-- NEX Obras · gob_finanzas — esquema sqlite (4 tablas propias).
-- Derivado del monolito gestion_obras (go_→gob_); idempotente.

-- ── Control financiero ───────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS gob_certificaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- CERT-2026-0001
    obra_id INTEGER NOT NULL,
    fase TEXT NOT NULL,
    pct_completado REAL NOT NULL DEFAULT 0,
    importe REAL NOT NULL DEFAULT 0,
    evidencias TEXT,
    factura_id INTEGER,                        -- gob_facturas emitida
    estado TEXT NOT NULL DEFAULT 'emitida',    -- emitida|facturada
    fecha TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_cert_obra ON gob_certificaciones(obra_id);

CREATE TABLE IF NOT EXISTS gob_facturas (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    numero TEXT NOT NULL UNIQUE,               -- FAC-2026-0001 (emitidas) | nº proveedor (recibidas)
    direccion TEXT NOT NULL DEFAULT 'emitida', -- emitida|recibida
    client_id INTEGER,                         -- emitidas
    proveedor_id INTEGER,                      -- recibidas (gob_proveedores)
    obra_id INTEGER,
    certificacion_id INTEGER,
    pedido_id INTEGER,                         -- gob_pedidos (recibidas ligadas a OC)
    concepto TEXT,
    base REAL NOT NULL DEFAULT 0,
    iva_pct REAL NOT NULL DEFAULT 21,
    iva REAL NOT NULL DEFAULT 0,
    total REAL NOT NULL DEFAULT 0,
    forma_pago TEXT NOT NULL DEFAULT 'transferencia',
    condicion_pago TEXT,                       -- a_entrega|por_hito|30_dias|60_dias
    estado TEXT NOT NULL DEFAULT 'emitida',    -- emitida|pagada|vencida|rectificada
    fecha TEXT NOT NULL,
    vencimiento TEXT,
    pagada_at TEXT,
    rectifica_id INTEGER,                      -- factura a la que rectifica
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_fac_dir ON gob_facturas(direccion, estado);

CREATE INDEX IF NOT EXISTS idx_gob_fac_obra ON gob_facturas(obra_id);

CREATE TABLE IF NOT EXISTS gob_tesoreria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL DEFAULT 'cobro',        -- pago|cobro|deposito
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    fecha_prevista TEXT NOT NULL,
    fecha_real TEXT,
    estado TEXT NOT NULL DEFAULT 'previsto',   -- previsto|realizado|vencido
    obra_id INTEGER,
    factura_id INTEGER,
    conciliado INTEGER NOT NULL DEFAULT 0,
    conciliado_ref TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_tes_estado ON gob_tesoreria(estado, fecha_prevista);

CREATE TABLE IF NOT EXISTS gob_avales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tipo TEXT NOT NULL DEFAULT 'aval',         -- aval|fianza|garantia_bancaria
    concepto TEXT NOT NULL,
    entidad TEXT,
    importe REAL NOT NULL DEFAULT 0,
    obra_id INTEGER,
    fecha_vencimiento TEXT,
    estado TEXT NOT NULL DEFAULT 'activo',     -- activo|renovado|liberado
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── D-ola 2026-07-27: documentos y doble aprobación de certificaciones ───────
CREATE TABLE IF NOT EXISTS gob_certificacion_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    certificacion_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'foto',          -- foto|acta|medicion|otro
    version INTEGER NOT NULL DEFAULT 1,
    file_name TEXT,
    notas TEXT,
    uploaded_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_certdoc_cert ON gob_certificacion_documentos(certificacion_id);

CREATE TABLE IF NOT EXISTS gob_certificacion_aprobaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    certificacion_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(certificacion_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_gob_certapr_cert ON gob_certificacion_aprobaciones(certificacion_id);

-- ── D-ola 2026-07-27: recordatorios de facturas vencidas ─────────────────────
CREATE TABLE IF NOT EXISTS gob_factura_recordatorios (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    factura_id INTEGER NOT NULL,
    fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    user_id INTEGER,
    canal TEXT NOT NULL DEFAULT 'registro'     -- registro|email (email si hay runtime de correo)
);

CREATE INDEX IF NOT EXISTS idx_gob_facrec_fac ON gob_factura_recordatorios(factura_id);

-- ── D-ola 2026-07-27: contratos de mantenimiento (facturación recurrente) ────
CREATE TABLE IF NOT EXISTS gob_contratos_mantenimiento (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    obra_id INTEGER,
    concepto TEXT NOT NULL,
    importe REAL NOT NULL DEFAULT 0,
    iva_pct REAL NOT NULL DEFAULT 21,
    periodicidad TEXT NOT NULL DEFAULT 'mensual', -- mensual|trimestral|anual
    proxima_fecha TEXT NOT NULL,
    activo INTEGER NOT NULL DEFAULT 1,
    auto_generar INTEGER NOT NULL DEFAULT 0,      -- 1 = entra en «Generar todas las pendientes»
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_contmant_client ON gob_contratos_mantenimiento(client_id);

-- ── D-ola 2026-07-28: justificantes adjuntos de facturas (recibidas) ─────────
CREATE TABLE IF NOT EXISTS gob_factura_documentos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    factura_id INTEGER NOT NULL,
    nombre TEXT NOT NULL,
    tipo TEXT NOT NULL DEFAULT 'factura',       -- factura|justificante|albaran|otro
    version INTEGER NOT NULL DEFAULT 1,
    file_name TEXT,
    notas TEXT,
    uploaded_by INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_gob_facdoc_fac ON gob_factura_documentos(factura_id);

-- ── D-ola 2026-07-27: conciliación bancaria de tesorería ─────────────────────
-- Columnas nuevas idempotentes en tabla ya instalada (SQLite no soporta
-- "ADD COLUMN IF NOT EXISTS": se protege consultando pragma antes en lib.php
-- vía gobf_tesoreria_ensure_schema(), igual que gobk_categorias_material_ensure_schema
-- en gob_compras).
