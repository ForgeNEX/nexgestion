-- huerta_erp · Datos de demostración: registro exacto de lo sembrado (tabla + id, clave o valor previo) para borrarlo sin rastro.
-- Paridad estricta con demo.install.mysql.sql. Sin punto y coma dentro de literales.
CREATE TABLE IF NOT EXISTS tec_demo_registro (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tabla TEXT NOT NULL,
    registro_id INTEGER NOT NULL DEFAULT 0,
    clave TEXT,
    accion TEXT NOT NULL DEFAULT 'insert',
    datos TEXT,
    created_at TEXT
);
CREATE INDEX IF NOT EXISTS ix_tec_demo_reg_tabla ON tec_demo_registro (tabla, registro_id);
