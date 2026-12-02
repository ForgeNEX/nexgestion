CREATE TABLE IF NOT EXISTS crm_interactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_id INT UNSIGNED NULL,
    prospect_id INT UNSIGNED NULL,
    interaction_type VARCHAR(40) NOT NULL DEFAULT 'general',
    outcome VARCHAR(40) NOT NULL DEFAULT 'pendiente',
    summary TEXT NOT NULL,
    next_step TEXT NULL,
    next_step_at DATETIME NULL,
    source VARCHAR(20) NOT NULL DEFAULT 'manual',
    created_by_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_crm_interactions_client (client_id),
    KEY idx_crm_interactions_prospect (prospect_id),
    KEY idx_crm_interactions_created_at (created_at),
    CONSTRAINT fk_crm_interactions_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    CONSTRAINT fk_crm_interactions_prospect FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE CASCADE,
    CONSTRAINT fk_crm_interactions_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
