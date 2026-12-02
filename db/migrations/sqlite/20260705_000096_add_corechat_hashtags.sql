CREATE TABLE IF NOT EXISTS chat_hashtags (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  slug TEXT NOT NULL UNIQUE,
  label TEXT NOT NULL,
  created_by_user_id INTEGER NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_chat_hashtags_label ON chat_hashtags(label);

CREATE TABLE IF NOT EXISTS chat_message_hashtags (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  hashtag_id INTEGER NOT NULL,
  message_id INTEGER NOT NULL,
  topic_id INTEGER NOT NULL,
  channel_id INTEGER NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (hashtag_id, message_id),
  FOREIGN KEY (hashtag_id) REFERENCES chat_hashtags(id) ON DELETE CASCADE,
  FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_chat_message_hashtags_tag_scope ON chat_message_hashtags(hashtag_id, topic_id, channel_id, message_id);
CREATE INDEX IF NOT EXISTS idx_chat_message_hashtags_message ON chat_message_hashtags(message_id);
