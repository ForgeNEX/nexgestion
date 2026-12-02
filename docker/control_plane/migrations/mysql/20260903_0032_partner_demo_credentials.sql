ALTER TABLE demo_tenants
    ADD COLUMN IF NOT EXISTS admin_password_encrypted TEXT NULL AFTER admin_password;
