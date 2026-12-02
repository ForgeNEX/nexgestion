ALTER TABLE chat_topics ADD COLUMN audience_scope TEXT NOT NULL DEFAULT 'internal' CHECK (audience_scope IN ('internal','client_shared'));
ALTER TABLE chat_topics ADD COLUMN shared_client_id INTEGER NULL;
ALTER TABLE chat_topics ADD COLUMN shared_by_user_id INTEGER NULL;
ALTER TABLE chat_topics ADD COLUMN shared_at TEXT NULL;

CREATE INDEX IF NOT EXISTS idx_chat_topics_audience_scope ON chat_topics(audience_scope);
CREATE INDEX IF NOT EXISTS idx_chat_topics_shared_client ON chat_topics(shared_client_id);

CREATE TABLE IF NOT EXISTS chat_topic_client_participants (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  topic_id INTEGER NOT NULL,
  client_id INTEGER NOT NULL,
  portal_account_id INTEGER NULL,
  role TEXT NOT NULL DEFAULT 'client_member' CHECK (role IN ('client_member','client_admin')),
  can_post INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (topic_id, client_id),
  FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_chat_topic_client_participants_client ON chat_topic_client_participants(client_id);
CREATE INDEX IF NOT EXISTS idx_chat_topic_client_participants_portal_account ON chat_topic_client_participants(portal_account_id);
