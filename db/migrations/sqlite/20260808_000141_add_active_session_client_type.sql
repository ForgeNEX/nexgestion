ALTER TABLE active_sessions ADD COLUMN client_type TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_active_sessions_client_type ON active_sessions (client_type);
