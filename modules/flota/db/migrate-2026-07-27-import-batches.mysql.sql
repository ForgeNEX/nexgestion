-- FLOTA · Migración 27-jul-2026: idempotencia de import_commit.
-- Ejecutar UNA VEZ en producción antes de desplegar el módulo actualizado.
-- Sin esta tabla, import_commit sigue funcionando (el chequeo de token va en
-- un try/catch), pero sin protección ante un lote duplicado.

CREATE TABLE IF NOT EXISTS fl_import_batches (
    token VARCHAR(64) PRIMARY KEY,
    resultado TEXT NOT NULL,
    created_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
