ALTER TABLE mod_tickets ADD COLUMN IF NOT EXISTS owner_assignment_source TEXT NULL;
ALTER TABLE mod_tickets ADD COLUMN IF NOT EXISTS owner_assignment_note TEXT NULL;
