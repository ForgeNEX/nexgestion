ALTER TABLE mod_tickets
    ADD COLUMN IF NOT EXISTS prospect_id INT UNSIGNED NULL AFTER client_id,
    ADD INDEX IF NOT EXISTS idx_mod_tickets_prospect (prospect_id);
