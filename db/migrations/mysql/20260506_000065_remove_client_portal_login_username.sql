ALTER TABLE client_portal_accounts
    DROP INDEX uq_client_portal_username;

ALTER TABLE client_portal_accounts
    DROP COLUMN login_username;
