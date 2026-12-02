ALTER TABLE webhook_inbound_mappings ADD COLUMN require_signature INTEGER NOT NULL DEFAULT 0;
ALTER TABLE webhook_inbound_mappings ADD COLUMN signing_secret TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_inbound_signature ON webhook_inbound_mappings (require_signature);
