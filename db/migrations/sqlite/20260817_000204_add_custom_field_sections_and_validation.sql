-- Fase 1 (SQLite) · el par del mismo cambio. El motivo de cada pieza esta en la
-- cabecera de la version MySQL; aqui solo cambia la sintaxis.
--
-- Las dos `ALTER TABLE ... ADD COLUMN` no llevan `IF NOT EXISTS` porque SQLite
-- no lo entiende: quien las hace idempotentes es `MigrationRunner`, que antes de
-- ejecutar una sentencia de esa forma consulta `PRAGMA table_info` y la salta si
-- la columna ya esta (`sqliteStatementAlreadyApplied()`). Es el mismo camino que
-- sigue `20260810_000142`.
ALTER TABLE custom_field_definitions ADD COLUMN section_key TEXT NOT NULL DEFAULT 'general';
ALTER TABLE custom_field_definitions ADD COLUMN validation_json TEXT;

UPDATE custom_field_definitions
   SET section_key = 'general'
 WHERE section_key IS NULL OR TRIM(section_key) = '';

CREATE TABLE IF NOT EXISTS custom_field_sections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type TEXT NOT NULL,
    section_key TEXT NOT NULL,
    label TEXT NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_custom_field_section
    ON custom_field_sections(entity_type, section_key);
