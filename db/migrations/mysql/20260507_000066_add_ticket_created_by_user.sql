ALTER TABLE mod_tickets
    ADD COLUMN IF NOT EXISTS created_by_user_id INT UNSIGNED NULL AFTER client_id;

ALTER TABLE mod_tickets
    ADD INDEX IF NOT EXISTS idx_mod_tickets_created_by_user (created_by_user_id);
