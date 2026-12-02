ALTER TABLE inbound_events_log ADD COLUMN idempotency_key TEXT NULL;
ALTER TABLE inbound_events_log ADD COLUMN payload_hash TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_inbound_log_idem ON inbound_events_log (idempotency_key);
CREATE INDEX IF NOT EXISTS idx_inbound_log_payload_hash ON inbound_events_log (payload_hash);
CREATE UNIQUE INDEX IF NOT EXISTS uq_inbound_mapping_event_idem
    ON inbound_events_log (mapping_id, event_name, idempotency_key);
