ALTER TABLE mod_tickets
    ADD COLUMN IF NOT EXISTS owner_assignment_source VARCHAR(50) NULL AFTER created_by_user_id,
    ADD COLUMN IF NOT EXISTS owner_assignment_note VARCHAR(255) NULL AFTER owner_assignment_source;
