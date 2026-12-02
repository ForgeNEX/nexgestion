CREATE TABLE IF NOT EXISTS expenses_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    warning_days INT NOT NULL DEFAULT 30,
    default_currency VARCHAR(8) NOT NULL DEFAULT 'EUR',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE expenses_settings
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE expenses_settings
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY warning_days INT NOT NULL DEFAULT 30,
    MODIFY default_currency VARCHAR(8) NOT NULL DEFAULT 'EUR';

CREATE TABLE IF NOT EXISTS expenses_accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    type VARCHAR(30) NOT NULL DEFAULT 'bank',
    currency VARCHAR(8) NOT NULL DEFAULT 'EUR',
    opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    current_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    color VARCHAR(7) NOT NULL DEFAULT '#3B82F6',
    icon VARCHAR(40) NOT NULL DEFAULT 'wallet',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_expenses_accounts_active (is_active),
    KEY idx_expenses_accounts_sort_order (sort_order),
    CONSTRAINT fk_expenses_accounts_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE expenses_accounts
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE expenses_accounts
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY name VARCHAR(120) NOT NULL,
    MODIFY type VARCHAR(30) NOT NULL DEFAULT 'bank',
    MODIFY currency VARCHAR(8) NOT NULL DEFAULT 'EUR',
    MODIFY opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    MODIFY current_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    MODIFY is_active TINYINT(1) NOT NULL DEFAULT 1,
    MODIFY sort_order INT NOT NULL DEFAULT 100,
    MODIFY created_by INT UNSIGNED NULL;

CREATE TABLE IF NOT EXISTS expenses_categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    type VARCHAR(20) NOT NULL DEFAULT 'gasto',
    color VARCHAR(7) NOT NULL DEFAULT '#6B7280',
    icon VARCHAR(40) NOT NULL DEFAULT 'tag',
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_expenses_categories_type (type),
    KEY idx_expenses_categories_active (is_active),
    CONSTRAINT fk_expenses_categories_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE expenses_categories
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE expenses_categories
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY name VARCHAR(120) NOT NULL,
    MODIFY type VARCHAR(20) NOT NULL DEFAULT 'gasto',
    MODIFY is_system TINYINT(1) NOT NULL DEFAULT 0,
    MODIFY is_active TINYINT(1) NOT NULL DEFAULT 1,
    MODIFY sort_order INT NOT NULL DEFAULT 100,
    MODIFY created_by INT UNSIGNED NULL;

CREATE TABLE IF NOT EXISTS expenses_transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_id INT UNSIGNED NOT NULL,
    destination_account_id INT UNSIGNED NULL,
    category_id INT UNSIGNED NULL,
    client_id INT UNSIGNED NULL,
    type VARCHAR(20) NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    description VARCHAR(255) NULL,
    notes TEXT NULL,
    transaction_date DATE NOT NULL,
    transaction_time TIME NULL,
    reference_code VARCHAR(80) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_expenses_transactions_date (transaction_date),
    KEY idx_expenses_transactions_type (type),
    KEY idx_expenses_transactions_account (account_id),
    KEY idx_expenses_transactions_client (client_id),
    CONSTRAINT fk_expenses_transactions_account FOREIGN KEY (account_id) REFERENCES expenses_accounts(id) ON DELETE CASCADE,
    CONSTRAINT fk_expenses_transactions_destination_account FOREIGN KEY (destination_account_id) REFERENCES expenses_accounts(id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_transactions_category FOREIGN KEY (category_id) REFERENCES expenses_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_transactions_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    CONSTRAINT fk_expenses_transactions_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE expenses_transactions
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE expenses_transactions
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY account_id INT UNSIGNED NOT NULL,
    MODIFY destination_account_id INT UNSIGNED NULL,
    MODIFY category_id INT UNSIGNED NULL,
    MODIFY client_id INT UNSIGNED NULL,
    MODIFY type VARCHAR(20) NOT NULL,
    MODIFY amount DECIMAL(15,2) NOT NULL,
    MODIFY transaction_date DATE NOT NULL,
    MODIFY transaction_time TIME NULL,
    MODIFY created_by INT UNSIGNED NULL;

ALTER TABLE expenses_transactions
    ADD COLUMN IF NOT EXISTS reference_code VARCHAR(80) NULL AFTER transaction_time;

CREATE TABLE IF NOT EXISTS expenses_transaction_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    transaction_id INT UNSIGNED NOT NULL,
    stored_name VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NULL,
    file_size INT UNSIGNED NOT NULL DEFAULT 0,
    storage_path VARCHAR(500) NOT NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_expenses_transaction_files_tx (transaction_id),
    CONSTRAINT fk_expenses_transaction_files_tx FOREIGN KEY (transaction_id) REFERENCES expenses_transactions(id) ON DELETE CASCADE,
    CONSTRAINT fk_expenses_transaction_files_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE expenses_transaction_files
    ENGINE=InnoDB,
    CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE expenses_transaction_files
    MODIFY id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    MODIFY transaction_id INT UNSIGNED NOT NULL,
    MODIFY file_size INT UNSIGNED NOT NULL DEFAULT 0,
    MODIFY uploaded_by INT UNSIGNED NULL;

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
