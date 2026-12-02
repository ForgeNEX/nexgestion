CREATE TABLE IF NOT EXISTS expenses_settings (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    warning_days INTEGER NOT NULL DEFAULT 30,
    default_currency TEXT NOT NULL DEFAULT 'EUR',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS expenses_accounts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'bank',
    currency TEXT NOT NULL DEFAULT 'EUR',
    opening_balance REAL NOT NULL DEFAULT 0.00,
    current_balance REAL NOT NULL DEFAULT 0.00,
    color TEXT NOT NULL DEFAULT '#3B82F6',
    icon TEXT NOT NULL DEFAULT 'wallet',
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS expenses_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    type TEXT NOT NULL DEFAULT 'gasto',
    color TEXT NOT NULL DEFAULT '#6B7280',
    icon TEXT NOT NULL DEFAULT 'tag',
    is_system INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS expenses_transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    account_id INTEGER NOT NULL,
    destination_account_id INTEGER NULL,
    category_id INTEGER NULL,
    client_id INTEGER NULL,
    type TEXT NOT NULL,
    amount REAL NOT NULL,
    description TEXT NULL,
    notes TEXT NULL,
    transaction_date TEXT NOT NULL,
    transaction_time TEXT NULL,
    reference_code TEXT NULL,
    created_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (account_id) REFERENCES expenses_accounts(id) ON DELETE CASCADE,
    FOREIGN KEY (destination_account_id) REFERENCES expenses_accounts(id) ON DELETE SET NULL,
    FOREIGN KEY (category_id) REFERENCES expenses_categories(id) ON DELETE SET NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS expenses_transaction_files (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    transaction_id INTEGER NOT NULL,
    stored_name TEXT NOT NULL,
    original_name TEXT NOT NULL,
    mime_type TEXT NULL,
    file_size INTEGER NOT NULL DEFAULT 0,
    storage_path TEXT NOT NULL,
    uploaded_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES expenses_transactions(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_expenses_accounts_active ON expenses_accounts(is_active);
CREATE INDEX IF NOT EXISTS idx_expenses_accounts_sort_order ON expenses_accounts(sort_order);
CREATE INDEX IF NOT EXISTS idx_expenses_categories_type ON expenses_categories(type);
CREATE INDEX IF NOT EXISTS idx_expenses_categories_active ON expenses_categories(is_active);
CREATE INDEX IF NOT EXISTS idx_expenses_transactions_date ON expenses_transactions(transaction_date);
CREATE INDEX IF NOT EXISTS idx_expenses_transactions_type ON expenses_transactions(type);
CREATE INDEX IF NOT EXISTS idx_expenses_transactions_account ON expenses_transactions(account_id);
CREATE INDEX IF NOT EXISTS idx_expenses_transactions_client ON expenses_transactions(client_id);
CREATE INDEX IF NOT EXISTS idx_expenses_transaction_files_tx ON expenses_transaction_files(transaction_id);

INSERT INTO expenses_settings (warning_days, default_currency)
SELECT 30, 'EUR'
WHERE NOT EXISTS (SELECT 1 FROM expenses_settings);

INSERT INTO expenses_categories (name, type, color, icon, is_system, is_active, sort_order)
SELECT 'General', 'gasto', '#6B7280', 'tag', 1, 1, 10
WHERE NOT EXISTS (SELECT 1 FROM expenses_categories WHERE LOWER(name) = 'general' AND type = 'gasto');

INSERT INTO expenses_categories (name, type, color, icon, is_system, is_active, sort_order)
SELECT 'Nomina', 'ingreso', '#059669', 'briefcase', 1, 1, 20
WHERE NOT EXISTS (SELECT 1 FROM expenses_categories WHERE LOWER(name) = 'nomina' AND type = 'ingreso');

INSERT INTO expenses_categories (name, type, color, icon, is_system, is_active, sort_order)
SELECT 'Transferencia', 'transferencia', '#2563EB', 'refresh-cw', 1, 1, 30
WHERE NOT EXISTS (SELECT 1 FROM expenses_categories WHERE LOWER(name) = 'transferencia' AND type = 'transferencia');
