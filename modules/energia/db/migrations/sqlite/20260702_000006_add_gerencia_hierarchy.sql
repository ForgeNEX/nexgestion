ALTER TABLE mod_energia_gerencias ADD COLUMN director_user_id INTEGER DEFAULT NULL;
CREATE INDEX IF NOT EXISTS idx_mod_energia_gerencias_director ON mod_energia_gerencias(director_user_id);
