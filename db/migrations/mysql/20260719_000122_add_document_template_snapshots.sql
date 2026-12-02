ALTER TABLE core_budgets
    ADD COLUMN template_snapshot_json LONGTEXT NULL AFTER footer_terms;

ALTER TABLE core_expenses
    ADD COLUMN template_snapshot_json LONGTEXT NULL AFTER tags_json;
