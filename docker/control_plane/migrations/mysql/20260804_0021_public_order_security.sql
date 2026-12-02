-- Defense in depth for the public CRM onboarding endpoint.
CREATE TABLE IF NOT EXISTS public_order_rate_limits (
    rate_key CHAR(64) NOT NULL PRIMARY KEY,
    window_started_at DATETIME NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL,
    KEY idx_public_order_rate_limits_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
