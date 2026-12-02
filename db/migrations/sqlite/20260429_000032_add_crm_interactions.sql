CREATE TABLE IF NOT EXISTS crm_interactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    interaction_type TEXT NOT NULL DEFAULT 'general',
    outcome TEXT NOT NULL DEFAULT 'pendiente',
    summary TEXT NOT NULL,
    next_step TEXT NULL,
    next_step_at TEXT NULL,
    source TEXT NOT NULL DEFAULT 'manual',
    created_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_crm_interactions_client ON crm_interactions(client_id);
CREATE INDEX IF NOT EXISTS idx_crm_interactions_prospect ON crm_interactions(prospect_id);
CREATE INDEX IF NOT EXISTS idx_crm_interactions_created_at ON crm_interactions(created_at);
