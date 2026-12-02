-- Alta pública de tenants: conserva el slug elegido y controla el ciclo demo.
ALTER TABLE tenant_requests
    ADD COLUMN IF NOT EXISTS signup_mode VARCHAR(30) NOT NULL DEFAULT 'manual',
    ADD COLUMN IF NOT EXISTS business_name VARCHAR(190) NULL,
    ADD COLUMN IF NOT EXISTS contact_phone VARCHAR(60) NULL,
    ADD COLUMN IF NOT EXISTS trial_ends_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS trial_block_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS trial_blocked_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS trial_purge_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS trial_payment_url VARCHAR(1024) NULL,
    ADD COLUMN IF NOT EXISTS trial_payment_invoice_id VARCHAR(190) NULL,
    ADD COLUMN IF NOT EXISTS trial_payment_link_sent_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS trial_reminder_sent_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS trial_welcome_sent_at DATETIME NULL,
    ADD KEY idx_tenant_requests_public_trial (signup_mode, billing_status, trial_block_at),
    ADD KEY idx_tenant_requests_trial_purge (signup_mode, trial_purge_at);
