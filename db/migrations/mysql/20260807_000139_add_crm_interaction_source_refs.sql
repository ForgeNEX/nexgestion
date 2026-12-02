ALTER TABLE crm_interactions
    ADD COLUMN source_entity_type VARCHAR(50) NULL AFTER source,
    ADD COLUMN source_entity_id BIGINT UNSIGNED NULL AFTER source_entity_type,
    ADD COLUMN source_parent_type VARCHAR(50) NULL AFTER source_entity_id,
    ADD COLUMN source_parent_id BIGINT UNSIGNED NULL AFTER source_parent_type,
    ADD COLUMN source_ref VARCHAR(255) NULL AFTER source_parent_id,
    ADD KEY idx_crm_interactions_source_entity (source_entity_type, source_entity_id),
    ADD KEY idx_crm_interactions_source_parent (source_parent_type, source_parent_id);
