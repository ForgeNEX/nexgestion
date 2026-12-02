ALTER TABLE demo_tenants MODIFY COLUMN admin_password VARCHAR(255) NULL;
UPDATE demo_tenants SET admin_password = NULL WHERE status IN ('active', 'failed', 'purged');
