-- SQLite cleanup for email-only portal login.
-- Keeping operation safe across SQLite variants: drop legacy unique index.
DROP INDEX IF EXISTS uq_client_portal_username;
