ALTER TABLE partners
    ADD COLUMN IF NOT EXISTS contact_name VARCHAR(190) NULL AFTER contact_email,
    ADD COLUMN IF NOT EXISTS mobile_phone VARCHAR(60) NULL AFTER contact_name,
    ADD COLUMN IF NOT EXISTS tier VARCHAR(20) NOT NULL DEFAULT 'bronze' AFTER mobile_phone,
    ADD COLUMN IF NOT EXISTS parent_partner_id BIGINT UNSIGNED NULL AFTER tier,
    ADD COLUMN IF NOT EXISTS is_channel_active TINYINT(1) NOT NULL DEFAULT 1 AFTER parent_partner_id;

ALTER TABLE partners
    ADD KEY IF NOT EXISTS idx_partners_parent_partner_id (parent_partner_id),
    ADD KEY IF NOT EXISTS idx_partners_tier (tier);
