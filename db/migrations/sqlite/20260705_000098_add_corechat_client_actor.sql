PRAGMA foreign_keys = OFF;

ALTER TABLE chat_messages RENAME TO chat_messages_old_20260705_000098;

CREATE TABLE IF NOT EXISTS chat_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  uuid TEXT NOT NULL UNIQUE,
  channel_id INTEGER NOT NULL,
  topic_id INTEGER NOT NULL,
  user_id INTEGER NULL,
  actor_type TEXT NOT NULL DEFAULT 'user' CHECK (actor_type IN ('user','agent','system','client')),
  actor_id INTEGER NULL,
  reply_to_message_id INTEGER NULL,
  message_seq INTEGER NOT NULL,
  body_json TEXT NOT NULL,
  body_html TEXT NOT NULL,
  body_text TEXT NOT NULL,
  message_kind TEXT NOT NULL DEFAULT 'message' CHECK (message_kind IN ('message','system','agent_summary','agent_action','entity_event')),
  edit_version INTEGER NOT NULL DEFAULT 1,
  is_deleted INTEGER NOT NULL DEFAULT 0,
  deleted_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (topic_id, message_seq),
  FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (reply_to_message_id) REFERENCES chat_messages(id) ON DELETE SET NULL
);

INSERT INTO chat_messages (
  id, uuid, channel_id, topic_id, user_id, actor_type, actor_id, reply_to_message_id,
  message_seq, body_json, body_html, body_text, message_kind, edit_version, is_deleted,
  deleted_at, created_at, updated_at
)
SELECT
  id, uuid, channel_id, topic_id, user_id, actor_type, actor_id, reply_to_message_id,
  message_seq, body_json, body_html, body_text, message_kind, edit_version, is_deleted,
  deleted_at, created_at, updated_at
FROM chat_messages_old_20260705_000098;

CREATE INDEX IF NOT EXISTS idx_chat_messages_topic_id ON chat_messages(topic_id, id);
CREATE INDEX IF NOT EXISTS idx_chat_messages_channel_id ON chat_messages(channel_id, id);
CREATE INDEX IF NOT EXISTS idx_chat_messages_actor ON chat_messages(actor_type, actor_id);
CREATE INDEX IF NOT EXISTS idx_chat_messages_reply_to ON chat_messages(reply_to_message_id);

DROP TABLE chat_messages_old_20260705_000098;

PRAGMA foreign_keys = ON;
