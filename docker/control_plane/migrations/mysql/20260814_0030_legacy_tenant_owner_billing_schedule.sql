-- Regularización administrativa de tenants existentes. La fecha sólo abre el
-- proceso de pago para su titular; no crea Checkout ni cargo automático.
ALTER TABLE tenant_requests
    ADD COLUMN IF NOT EXISTS legacy_billing_starts_at DATETIME NULL AFTER requested_trial_hours;

CREATE INDEX IF NOT EXISTS idx_tenant_requests_legacy_billing_schedule
    ON tenant_requests (legacy_billing_starts_at, billing_status);
