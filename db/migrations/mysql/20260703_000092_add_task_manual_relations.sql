ALTER TABLE tasks
    ADD COLUMN IF NOT EXISTS related_prospect_name VARCHAR(190) NULL AFTER client_id,
    ADD COLUMN IF NOT EXISTS related_client_name VARCHAR(190) NULL AFTER related_prospect_name;
