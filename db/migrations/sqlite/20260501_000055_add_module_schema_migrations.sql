CREATE TABLE IF NOT EXISTS module_schema_migrations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    module_slug TEXT NOT NULL,
    filename TEXT NOT NULL,
    checksum TEXT NULL,
    executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status TEXT NOT NULL DEFAULT 'applied',
    error_message TEXT NULL,
    last_attempted_at DATETIME NULL
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_module_schema_migration
ON module_schema_migrations (module_slug, filename);

