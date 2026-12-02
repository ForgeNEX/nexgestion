ALTER TABLE users ADD COLUMN twofa_enabled INTEGER NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN twofa_secret TEXT NULL;
ALTER TABLE users ADD COLUMN twofa_recovery_codes TEXT NULL;
ALTER TABLE users ADD COLUMN twofa_confirmed_at TEXT NULL;

ALTER TABLE client_portal_accounts ADD COLUMN twofa_enabled INTEGER NOT NULL DEFAULT 0;
ALTER TABLE client_portal_accounts ADD COLUMN twofa_secret TEXT NULL;
ALTER TABLE client_portal_accounts ADD COLUMN twofa_recovery_codes TEXT NULL;
ALTER TABLE client_portal_accounts ADD COLUMN twofa_confirmed_at TEXT NULL;
