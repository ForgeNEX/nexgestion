ALTER TABLE core_proposals
    ADD COLUMN footer_terms LONGTEXT NULL AFTER description;

ALTER TABLE core_budgets
    ADD COLUMN footer_terms LONGTEXT NULL AFTER description;
