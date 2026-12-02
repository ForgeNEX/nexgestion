-- El par SQLite del mismo cambio. El motivo esta en la cabecera de la version
-- MySQL; aqui solo cambia la sintaxis.
--
-- Sin `IF NOT EXISTS`, que SQLite no entiende en un `ADD COLUMN`: quien la hace
-- idempotente es `MigrationRunner`, que antes de ejecutar una sentencia de esa
-- forma consulta `PRAGMA table_info` y la salta si la columna ya esta
-- (`sqliteStatementAlreadyApplied()`). Mismo camino que `20260817_000204`.
ALTER TABLE custom_field_definitions ADD COLUMN deactivated_by_uninstall INTEGER NOT NULL DEFAULT 0;
