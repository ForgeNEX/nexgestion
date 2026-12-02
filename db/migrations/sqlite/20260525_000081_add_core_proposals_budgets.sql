CREATE TABLE IF NOT EXISTS core_proposals (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL DEFAULT 0,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    currency TEXT NOT NULL DEFAULT 'EUR',
    subtotal NUMERIC NOT NULL DEFAULT 0,
    tax_total NUMERIC NOT NULL DEFAULT 0,
    total NUMERIC NOT NULL DEFAULT 0,
    valid_until TEXT NULL,
    migrated_budget_id INTEGER NULL,
    created_by_user_id INTEGER NOT NULL DEFAULT 0,
    updated_by_user_id INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_proposals_group ON core_proposals(group_id);
CREATE INDEX IF NOT EXISTS idx_core_proposals_client ON core_proposals(client_id);
CREATE INDEX IF NOT EXISTS idx_core_proposals_prospect ON core_proposals(prospect_id);
CREATE INDEX IF NOT EXISTS idx_core_proposals_status ON core_proposals(status);
CREATE INDEX IF NOT EXISTS idx_core_proposals_migrated ON core_proposals(migrated_budget_id);

CREATE TABLE IF NOT EXISTS core_proposal_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    proposal_id INTEGER NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    concept TEXT NOT NULL,
    qty NUMERIC NOT NULL DEFAULT 1,
    unit_price NUMERIC NOT NULL DEFAULT 0,
    tax_percent NUMERIC NOT NULL DEFAULT 21,
    line_subtotal NUMERIC NOT NULL DEFAULT 0,
    line_tax NUMERIC NOT NULL DEFAULT 0,
    line_total NUMERIC NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (proposal_id) REFERENCES core_proposals(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_core_proposal_items_proposal ON core_proposal_items(proposal_id);

CREATE TABLE IF NOT EXISTS core_budgets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL DEFAULT 0,
    source_proposal_id INTEGER NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    status TEXT NOT NULL DEFAULT 'draft',
    currency TEXT NOT NULL DEFAULT 'EUR',
    subtotal NUMERIC NOT NULL DEFAULT 0,
    tax_total NUMERIC NOT NULL DEFAULT 0,
    total NUMERIC NOT NULL DEFAULT 0,
    valid_until TEXT NULL,
    created_by_user_id INTEGER NOT NULL DEFAULT 0,
    updated_by_user_id INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (source_proposal_id) REFERENCES core_proposals(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_core_budgets_group ON core_budgets(group_id);
CREATE INDEX IF NOT EXISTS idx_core_budgets_source ON core_budgets(source_proposal_id);
CREATE INDEX IF NOT EXISTS idx_core_budgets_client ON core_budgets(client_id);
CREATE INDEX IF NOT EXISTS idx_core_budgets_prospect ON core_budgets(prospect_id);
CREATE INDEX IF NOT EXISTS idx_core_budgets_status ON core_budgets(status);

CREATE TABLE IF NOT EXISTS core_budget_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    budget_id INTEGER NOT NULL,
    sort_order INTEGER NOT NULL DEFAULT 0,
    concept TEXT NOT NULL,
    qty NUMERIC NOT NULL DEFAULT 1,
    unit_price NUMERIC NOT NULL DEFAULT 0,
    tax_percent NUMERIC NOT NULL DEFAULT 21,
    line_subtotal NUMERIC NOT NULL DEFAULT 0,
    line_tax NUMERIC NOT NULL DEFAULT 0,
    line_total NUMERIC NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (budget_id) REFERENCES core_budgets(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_core_budget_items_budget ON core_budget_items(budget_id);
