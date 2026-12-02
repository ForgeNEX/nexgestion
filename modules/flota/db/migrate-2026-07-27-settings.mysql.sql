-- FLOTA · migración 27-jul-2026 · almacén propio de ajustes del módulo.
-- Los datos de empresa se guardaban solo en core_settings y la escritura podía
-- fallar en silencio (falso positivo de guardado). Idempotente.
CREATE TABLE IF NOT EXISTS fl_settings (
    clave VARCHAR(120) NOT NULL PRIMARY KEY,
    valor TEXT NULL,
    updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
