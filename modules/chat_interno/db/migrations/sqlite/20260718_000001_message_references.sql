CREATE TABLE IF NOT EXISTS mod_chat_message_references (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  message_id INTEGER NOT NULL,
  entity_type TEXT NOT NULL,
  entity_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(message_id, entity_type, entity_id),
  FOREIGN KEY (message_id) REFERENCES mod_chat_messages(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_mod_chat_ref_entity ON mod_chat_message_references(entity_type, entity_id);
