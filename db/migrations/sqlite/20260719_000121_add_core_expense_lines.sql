CREATE TABLE IF NOT EXISTS core_expense_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    expense_id INTEGER NOT NULL,
    position INTEGER NOT NULL DEFAULT 0,
    title TEXT NOT NULL,
    category TEXT NOT NULL DEFAULT 'General',
    amount NUMERIC NOT NULL DEFAULT 0.00,
    currency TEXT NOT NULL DEFAULT 'EUR',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(expense_id, position),
    FOREIGN KEY(expense_id) REFERENCES core_expenses(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_core_expense_lines_expense ON core_expense_lines (expense_id);
INSERT OR IGNORE INTO core_expense_lines (expense_id, position, title, category, amount, currency)
SELECT id, 0, title, category, amount, currency FROM core_expenses;
