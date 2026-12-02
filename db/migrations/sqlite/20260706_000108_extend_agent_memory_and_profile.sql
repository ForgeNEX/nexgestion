ALTER TABLE agent_memory_entries ADD COLUMN origin_agent TEXT NULL;
ALTER TABLE agent_memory_entries ADD COLUMN tags_json TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_agent_memory_entries_origin_agent ON agent_memory_entries(origin_agent);
