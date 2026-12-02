ALTER TABLE inbound_events_log
    ADD COLUMN idempotency_key VARCHAR(190) NULL AFTER payload_json,
    ADD COLUMN payload_hash CHAR(64) NULL AFTER idempotency_key;

CREATE INDEX idx_inbound_log_idem ON inbound_events_log (idempotency_key);
CREATE INDEX idx_inbound_log_payload_hash ON inbound_events_log (payload_hash);
CREATE UNIQUE INDEX uq_inbound_mapping_event_idem
    ON inbound_events_log (mapping_id, event_name, idempotency_key);
