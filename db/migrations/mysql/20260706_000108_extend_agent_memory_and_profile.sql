ALTER TABLE agent_memory_entries
    ADD COLUMN origin_agent VARCHAR(190) NULL AFTER detail_json,
    ADD COLUMN tags_json JSON NULL AFTER origin_agent;

CREATE INDEX idx_agent_memory_entries_origin_agent ON agent_memory_entries(origin_agent);
