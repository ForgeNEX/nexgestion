ALTER TABLE mod_tickets ADD COLUMN IF NOT EXISTS prospect_id INTEGER NULL;
CREATE INDEX IF NOT EXISTS idx_mod_tickets_prospect ON mod_tickets(prospect_id);
