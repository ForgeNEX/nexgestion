CREATE TABLE IF NOT EXISTS hue_gastos_generales (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    fecha TEXT NOT NULL,
    categoria TEXT NOT NULL DEFAULT 'otros',
    proveedor TEXT,
    concepto TEXT NOT NULL,
    num_factura TEXT,
    base_cents INTEGER NOT NULL DEFAULT 0,
    iva_pct REAL NOT NULL DEFAULT 21,
    iva_cents INTEGER NOT NULL DEFAULT 0,
    total_cents INTEGER NOT NULL DEFAULT 0,
    pagado INTEGER NOT NULL DEFAULT 0,
    fecha_pago TEXT,
    notas TEXT,
    created_by INTEGER,
    created_at TEXT,
    updated_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_hue_gg_fecha ON hue_gastos_generales (fecha);
CREATE INDEX IF NOT EXISTS ix_hue_gg_categoria ON hue_gastos_generales (categoria, fecha);
