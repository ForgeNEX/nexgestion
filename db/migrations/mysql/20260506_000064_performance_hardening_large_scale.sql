ALTER TABLE clients
    ADD INDEX IF NOT EXISTS idx_clients_type_created_id (client_type, created_at, id),
    ADD INDEX IF NOT EXISTS idx_clients_stage_created_id (lifecycle_stage, created_at, id);

ALTER TABLE prospects
    ADD INDEX IF NOT EXISTS idx_prospects_status_created_id (status, created_at, id),
    ADD INDEX IF NOT EXISTS idx_prospects_type_created_id (prospect_type, created_at, id);

ALTER TABLE tasks
    ADD INDEX IF NOT EXISTS idx_tasks_status_created_id (status, created_at, id),
    ADD INDEX IF NOT EXISTS idx_tasks_client_created_id (client_id, created_at, id),
    ADD INDEX IF NOT EXISTS idx_tasks_prospect_created_id (prospect_id, created_at, id);

ALTER TABLE core_notes
    ADD INDEX IF NOT EXISTS idx_core_notes_created_id (created_at, id),
    ADD INDEX IF NOT EXISTS idx_core_notes_category_created_id (category, created_at, id);

ALTER TABLE mod_tickets
    ADD INDEX IF NOT EXISTS idx_mod_tickets_created_id (created_at, id);

ALTER TABLE mod_ticket_messages
    ADD INDEX IF NOT EXISTS idx_mod_ticket_messages_ticket_created_id (ticket_id, created_at, id);

ALTER TABLE crm_interactions
    ADD INDEX IF NOT EXISTS idx_crm_interactions_client_created_id (client_id, created_at, id),
    ADD INDEX IF NOT EXISTS idx_crm_interactions_prospect_created_id (prospect_id, created_at, id);

ALTER TABLE clients
    ADD FULLTEXT INDEX IF NOT EXISTS ft_clients_search_v2 (name, phone, city, address, province);

ALTER TABLE prospects
    ADD FULLTEXT INDEX IF NOT EXISTS ft_prospects_search_v2 (name, phone, status, city, province, address);

ALTER TABLE tasks
    ADD FULLTEXT INDEX IF NOT EXISTS ft_tasks_search_v1 (title, description);

ALTER TABLE core_notes
    ADD FULLTEXT INDEX IF NOT EXISTS ft_core_notes_search_v1 (title, content, category);
