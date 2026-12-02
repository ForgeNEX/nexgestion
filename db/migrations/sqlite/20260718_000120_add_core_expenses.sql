CREATE TABLE IF NOT EXISTS core_expenses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL,
    title TEXT NOT NULL,
    description TEXT NULL,
    category TEXT NOT NULL DEFAULT 'General',
    tags_json TEXT NULL,
    amount NUMERIC NOT NULL DEFAULT 0.00,
    currency TEXT NOT NULL DEFAULT 'EUR',
    expense_date TEXT NOT NULL,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    created_by_user_id INTEGER NULL,
    updated_by_user_id INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_core_expenses_group_date ON core_expenses (group_id, expense_date);
CREATE INDEX IF NOT EXISTS idx_core_expenses_group_category ON core_expenses (group_id, category);
CREATE INDEX IF NOT EXISTS idx_core_expenses_client ON core_expenses (client_id);
CREATE INDEX IF NOT EXISTS idx_core_expenses_prospect ON core_expenses (prospect_id);
CREATE INDEX IF NOT EXISTS idx_core_expenses_created_by ON core_expenses (created_by_user_id);
