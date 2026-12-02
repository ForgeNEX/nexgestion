ALTER TABLE crm_interactions ADD COLUMN source_entity_type TEXT NULL;
ALTER TABLE crm_interactions ADD COLUMN source_entity_id INTEGER NULL;
ALTER TABLE crm_interactions ADD COLUMN source_parent_type TEXT NULL;
ALTER TABLE crm_interactions ADD COLUMN source_parent_id INTEGER NULL;
ALTER TABLE crm_interactions ADD COLUMN source_ref TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_crm_interactions_source_entity
    ON crm_interactions(source_entity_type, source_entity_id);
CREATE INDEX IF NOT EXISTS idx_crm_interactions_source_parent
    ON crm_interactions(source_parent_type, source_parent_id);
