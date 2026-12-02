CREATE INDEX IF NOT EXISTS idx_clients_type_created_id ON clients (client_type, created_at, id);
CREATE INDEX IF NOT EXISTS idx_clients_stage_created_id ON clients (lifecycle_stage, created_at, id);

CREATE INDEX IF NOT EXISTS idx_prospects_status_created_id ON prospects (status, created_at, id);
CREATE INDEX IF NOT EXISTS idx_prospects_type_created_id ON prospects (prospect_type, created_at, id);

CREATE INDEX IF NOT EXISTS idx_tasks_status_created_id ON tasks (status, created_at, id);
CREATE INDEX IF NOT EXISTS idx_tasks_client_created_id ON tasks (client_id, created_at, id);
CREATE INDEX IF NOT EXISTS idx_tasks_prospect_created_id ON tasks (prospect_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_core_notes_created_id ON core_notes (created_at, id);
CREATE INDEX IF NOT EXISTS idx_core_notes_category_created_id ON core_notes (category, created_at, id);

CREATE INDEX IF NOT EXISTS idx_mod_tickets_created_id ON mod_tickets (created_at, id);
CREATE INDEX IF NOT EXISTS idx_mod_ticket_messages_ticket_created_id ON mod_ticket_messages (ticket_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_crm_interactions_client_created_id ON crm_interactions (client_id, created_at, id);
CREATE INDEX IF NOT EXISTS idx_crm_interactions_prospect_created_id ON crm_interactions (prospect_id, created_at, id);
