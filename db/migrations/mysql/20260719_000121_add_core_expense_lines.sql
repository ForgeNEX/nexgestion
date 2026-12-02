CREATE TABLE IF NOT EXISTS core_expense_lines (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expense_id BIGINT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL DEFAULT 0,
    title VARCHAR(190) NOT NULL,
    category VARCHAR(80) NOT NULL DEFAULT 'General',
    amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    currency VARCHAR(12) NOT NULL DEFAULT 'EUR',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_core_expense_lines_position (expense_id, position),
    INDEX idx_core_expense_lines_expense (expense_id),
    CONSTRAINT fk_core_expense_lines_expense FOREIGN KEY (expense_id) REFERENCES core_expenses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO core_expense_lines (expense_id, position, title, category, amount, currency)
SELECT e.id, 0, e.title, e.category, e.amount, e.currency
FROM core_expenses e
LEFT JOIN core_expense_lines l ON l.expense_id = e.id
WHERE l.id IS NULL;
