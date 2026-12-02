ALTER TABLE clients ADD COLUMN first_name TEXT;
ALTER TABLE clients ADD COLUMN last_name1 TEXT;
ALTER TABLE clients ADD COLUMN last_name2 TEXT;
ALTER TABLE clients ADD COLUMN birth_date TEXT;

ALTER TABLE client_portal_accounts ADD COLUMN login_username TEXT;
UPDATE client_portal_accounts
SET login_username = login_email
WHERE login_username IS NULL OR login_username = '';
CREATE UNIQUE INDEX IF NOT EXISTS uq_client_portal_username ON client_portal_accounts(login_username);
