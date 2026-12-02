-- FLOTA · Migración 27-jul-2026 (SQLite): ver migrate-2026-07-27-import-batches.mysql.sql.
CREATE TABLE IF NOT EXISTS fl_import_batches (
    token VARCHAR(64) PRIMARY KEY,
    resultado TEXT NOT NULL,
    created_at TEXT
);
