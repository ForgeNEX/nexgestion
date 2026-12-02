ALTER TABLE control_plane_customer_profiles
    ADD COLUMN IF NOT EXISTS company_name VARCHAR(190) NULL AFTER display_name,
    ADD COLUMN IF NOT EXISTS is_business TINYINT(1) NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS company_size VARCHAR(20) NULL AFTER is_business,
    ADD COLUMN IF NOT EXISTS primary_need VARCHAR(40) NULL AFTER company_size;
