CREATE TABLE IF NOT EXISTS core_proposals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    client_id BIGINT UNSIGNED NULL,
    prospect_id BIGINT UNSIGNED NULL,
    title VARCHAR(190) NOT NULL,
    description LONGTEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'draft',
    currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    tax_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    valid_until DATE NULL,
    migrated_budget_id BIGINT UNSIGNED NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_by_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_core_proposals_group (group_id),
    KEY idx_core_proposals_client (client_id),
    KEY idx_core_proposals_prospect (prospect_id),
    KEY idx_core_proposals_status (status),
    KEY idx_core_proposals_migrated (migrated_budget_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_proposal_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    proposal_id BIGINT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    concept VARCHAR(255) NOT NULL,
    qty DECIMAL(14,2) NOT NULL DEFAULT 1.00,
    unit_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    tax_percent DECIMAL(6,2) NOT NULL DEFAULT 21.00,
    line_subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    line_tax DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_core_proposal_items_proposal (proposal_id),
    CONSTRAINT fk_core_proposal_items_proposal
        FOREIGN KEY (proposal_id) REFERENCES core_proposals(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_budgets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    source_proposal_id BIGINT UNSIGNED NULL,
    client_id BIGINT UNSIGNED NULL,
    prospect_id BIGINT UNSIGNED NULL,
    title VARCHAR(190) NOT NULL,
    description LONGTEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'draft',
    currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
    subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    tax_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    valid_until DATE NULL,
    created_by_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_by_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_core_budgets_group (group_id),
    KEY idx_core_budgets_source (source_proposal_id),
    KEY idx_core_budgets_client (client_id),
    KEY idx_core_budgets_prospect (prospect_id),
    KEY idx_core_budgets_status (status),
    CONSTRAINT fk_core_budgets_source_proposal
        FOREIGN KEY (source_proposal_id) REFERENCES core_proposals(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS core_budget_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    budget_id BIGINT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    concept VARCHAR(255) NOT NULL,
    qty DECIMAL(14,2) NOT NULL DEFAULT 1.00,
    unit_price DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    tax_percent DECIMAL(6,2) NOT NULL DEFAULT 21.00,
    line_subtotal DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    line_tax DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    line_total DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_core_budget_items_budget (budget_id),
    CONSTRAINT fk_core_budget_items_budget
        FOREIGN KEY (budget_id) REFERENCES core_budgets(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
