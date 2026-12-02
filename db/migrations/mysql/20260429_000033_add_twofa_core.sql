ALTER TABLE users
    ADD COLUMN twofa_enabled TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN twofa_secret VARCHAR(128) NULL,
    ADD COLUMN twofa_recovery_codes LONGTEXT NULL,
    ADD COLUMN twofa_confirmed_at DATETIME NULL;

ALTER TABLE client_portal_accounts
    ADD COLUMN twofa_enabled TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN twofa_secret VARCHAR(128) NULL,
    ADD COLUMN twofa_recovery_codes LONGTEXT NULL,
    ADD COLUMN twofa_confirmed_at DATETIME NULL;
