CREATE TABLE IF NOT EXISTS billing_fiscal_exercises (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fiscal_year SMALLINT UNSIGNED NOT NULL,
    environment_mode VARCHAR(20) NOT NULL,
    profile_snapshot_json LONGTEXT NOT NULL,
    locked_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_billing_fiscal_exercise_year (fiscal_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_fiscal_series (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exercise_id BIGINT UNSIGNED NOT NULL,
    series_code VARCHAR(40) NOT NULL,
    start_number BIGINT UNSIGNED NOT NULL,
    next_number BIGINT UNSIGNED NOT NULL,
    number_width TINYINT UNSIGNED NOT NULL DEFAULT 4,
    last_invoice_id BIGINT UNSIGNED NULL,
    locked_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_billing_fiscal_series (exercise_id, series_code),
    CONSTRAINT fk_billing_fiscal_series_exercise FOREIGN KEY (exercise_id) REFERENCES billing_fiscal_exercises(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE billing_invoices
    ADD COLUMN fiscal_exercise_id BIGINT UNSIGNED NULL AFTER id,
    ADD COLUMN fiscal_series_id BIGINT UNSIGNED NULL AFTER fiscal_exercise_id,
    ADD COLUMN fiscal_mode VARCHAR(20) NULL AFTER status,
    ADD COLUMN fiscal_profile_snapshot_json LONGTEXT NULL AFTER payload_json,
    ADD KEY idx_billing_invoice_fiscal_series (fiscal_series_id),
    ADD CONSTRAINT fk_billing_invoice_fiscal_exercise FOREIGN KEY (fiscal_exercise_id) REFERENCES billing_fiscal_exercises(id),
    ADD CONSTRAINT fk_billing_invoice_fiscal_series FOREIGN KEY (fiscal_series_id) REFERENCES billing_fiscal_series(id),
    DROP INDEX uq_billing_invoice_number,
    ADD UNIQUE KEY uq_billing_invoice_number_by_year (fiscal_exercise_id, series_code, invoice_number);
