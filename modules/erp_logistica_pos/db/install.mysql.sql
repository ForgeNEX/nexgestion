CREATE TABLE IF NOT EXISTS module_erp_logistica_pos_meta (id INT AUTO_INCREMENT PRIMARY KEY, note VARCHAR(255) NULL, created_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_pos_cash_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    session_code VARCHAR(60) NOT NULL UNIQUE,
    warehouse_id INT NOT NULL,
    opened_by_user_id INT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    opening_cash DECIMAL(12,2) NOT NULL DEFAULT 0,
    expected_cash DECIMAL(12,2) NULL,
    counted_cash DECIMAL(12,2) NULL,
    cash_difference DECIMAL(12,2) NULL,
    notes MEDIUMTEXT NULL,
    opened_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL,
    closed_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_erp_pos_cash_open (warehouse_id, opened_by_user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS erp_pos_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cash_session_id INT NOT NULL,
    order_id INT NOT NULL UNIQUE,
    payment_method VARCHAR(30) NOT NULL DEFAULT 'cash',
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    created_by_user_id INT NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_erp_pos_payment_session (cash_session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
