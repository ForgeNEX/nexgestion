ALTER TABLE billing_subscriptions
    ADD COLUMN checkout_expires_at DATETIME NULL AFTER stripe_checkout_session_id;

CREATE INDEX idx_billing_subscriptions_checkout_expiry
    ON billing_subscriptions (status, checkout_expires_at);
