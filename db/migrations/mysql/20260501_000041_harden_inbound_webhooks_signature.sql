ALTER TABLE webhook_inbound_mappings
    ADD COLUMN require_signature TINYINT(1) NOT NULL DEFAULT 0 AFTER transformation_rules_json,
    ADD COLUMN signing_secret CHAR(64) NULL AFTER require_signature;

CREATE INDEX idx_inbound_signature ON webhook_inbound_mappings (require_signature);
