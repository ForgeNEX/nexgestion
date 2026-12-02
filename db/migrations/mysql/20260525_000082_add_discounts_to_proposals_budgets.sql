ALTER TABLE core_proposals
    ADD COLUMN discount_type VARCHAR(16) NOT NULL DEFAULT 'none' AFTER currency,
    ADD COLUMN discount_value DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER discount_type,
    ADD COLUMN discount_total DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER subtotal;

ALTER TABLE core_budgets
    ADD COLUMN discount_type VARCHAR(16) NOT NULL DEFAULT 'none' AFTER currency,
    ADD COLUMN discount_value DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER discount_type,
    ADD COLUMN discount_total DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER subtotal;

ALTER TABLE core_proposal_items
    ADD COLUMN line_discount_pct DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER tax_percent,
    ADD COLUMN line_discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER line_subtotal;

ALTER TABLE core_budget_items
    ADD COLUMN line_discount_pct DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER tax_percent,
    ADD COLUMN line_discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER line_subtotal;
