ALTER TABLE mod_energia_contratos ADD COLUMN deleted_at TEXT DEFAULT NULL;
CREATE INDEX IF NOT EXISTS idx_mod_energia_contratos_deleted_at ON mod_energia_contratos(deleted_at);
