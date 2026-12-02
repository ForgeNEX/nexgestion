ALTER TABLE mod_tickets ADD COLUMN IF NOT EXISTS created_by_user_id INTEGER NULL;

CREATE INDEX IF NOT EXISTS idx_mod_tickets_created_by_user
    ON mod_tickets(created_by_user_id);
