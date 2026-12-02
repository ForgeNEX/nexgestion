CREATE TABLE IF NOT EXISTS module_erp_logistica_pos_meta (id INTEGER PRIMARY KEY, note TEXT NULL, created_at TEXT NULL);

CREATE TABLE IF NOT EXISTS erp_pos_cash_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    session_code TEXT NOT NULL UNIQUE,
    warehouse_id INTEGER NOT NULL,
    opened_by_user_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'open',
    opening_cash NUMERIC NOT NULL DEFAULT 0,
    expected_cash NUMERIC NULL,
    counted_cash NUMERIC NULL,
    cash_difference NUMERIC NULL,
    notes TEXT NULL,
    opened_at TEXT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at TEXT NULL,
    closed_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_erp_pos_cash_open
    ON erp_pos_cash_sessions (warehouse_id, opened_by_user_id, status);

CREATE TABLE IF NOT EXISTS erp_pos_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cash_session_id INTEGER NOT NULL,
    order_id INTEGER NOT NULL UNIQUE,
    payment_method TEXT NOT NULL DEFAULT 'cash',
    amount NUMERIC NOT NULL DEFAULT 0,
    created_by_user_id INTEGER NULL,
    created_at TEXT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_erp_pos_payment_session
    ON erp_pos_payments (cash_session_id);
