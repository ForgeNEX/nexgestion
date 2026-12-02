ALTER TABLE tenant_module_entitlements
    ADD COLUMN IF NOT EXISTS billing_account_id BIGINT UNSIGNED NULL AFTER billing_offer_id;

ALTER TABLE tenant_module_entitlements
    ADD KEY idx_tenant_module_entitlements_billing_account (billing_account_id);
