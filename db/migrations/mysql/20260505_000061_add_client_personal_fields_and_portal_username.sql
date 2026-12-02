ALTER TABLE clients
    ADD COLUMN IF NOT EXISTS first_name VARCHAR(120) NULL AFTER name,
    ADD COLUMN IF NOT EXISTS last_name1 VARCHAR(120) NULL AFTER first_name,
    ADD COLUMN IF NOT EXISTS last_name2 VARCHAR(120) NULL AFTER last_name1,
    ADD COLUMN IF NOT EXISTS birth_date DATE NULL AFTER last_name2;

ALTER TABLE client_portal_accounts
    ADD COLUMN IF NOT EXISTS login_username VARCHAR(80) COLLATE utf8mb4_bin NULL AFTER login_email;

UPDATE client_portal_accounts
SET login_username = login_email
WHERE login_username IS NULL OR login_username = '';

ALTER TABLE client_portal_accounts
    MODIFY login_username VARCHAR(80) COLLATE utf8mb4_bin NOT NULL;

SET @idx_exists := (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'client_portal_accounts'
      AND index_name = 'uq_client_portal_username'
);
SET @idx_sql := IF(
    @idx_exists = 0,
    'ALTER TABLE client_portal_accounts ADD UNIQUE KEY uq_client_portal_username (login_username)',
    'SELECT 1'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;
