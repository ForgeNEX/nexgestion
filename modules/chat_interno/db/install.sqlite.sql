CREATE TABLE IF NOT EXISTS mod_chat_channels (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  group_id INTEGER NULL,
  is_announcement_board INTEGER NOT NULL DEFAULT 0,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_by INTEGER NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_mod_chat_channels_group ON mod_chat_channels(group_id);
CREATE INDEX IF NOT EXISTS idx_mod_chat_channels_active ON mod_chat_channels(is_active);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_chat_channels_name_group ON mod_chat_channels(name, group_id);

CREATE TABLE IF NOT EXISTS mod_chat_conversations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  conversation_type TEXT NOT NULL DEFAULT 'dm',
  channel_id INTEGER NULL,
  created_by INTEGER NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (channel_id) REFERENCES mod_chat_channels(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_chat_conv_type ON mod_chat_conversations(conversation_type);
CREATE INDEX IF NOT EXISTS idx_mod_chat_conv_channel ON mod_chat_conversations(channel_id);

CREATE TABLE IF NOT EXISTS mod_chat_participants (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  conversation_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  role TEXT NOT NULL DEFAULT 'member',
  last_read_message_id INTEGER NULL,
  is_muted INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (conversation_id) REFERENCES mod_chat_conversations(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_chat_participant ON mod_chat_participants(conversation_id, user_id);
CREATE INDEX IF NOT EXISTS idx_mod_chat_part_user ON mod_chat_participants(user_id);

CREATE TABLE IF NOT EXISTS mod_chat_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  conversation_id INTEGER NOT NULL,
  sender_user_id INTEGER NOT NULL,
  message_text TEXT NOT NULL,
  message_type TEXT NOT NULL DEFAULT 'text',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (conversation_id) REFERENCES mod_chat_conversations(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_chat_msg_conv_id ON mod_chat_messages(conversation_id, id);
CREATE INDEX IF NOT EXISTS idx_mod_chat_msg_sender ON mod_chat_messages(sender_user_id);

CREATE TABLE IF NOT EXISTS mod_chat_announcements (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  channel_id INTEGER NOT NULL,
  author_user_id INTEGER NOT NULL,
  title TEXT NOT NULL,
  body_text TEXT NOT NULL,
  is_pinned INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (channel_id) REFERENCES mod_chat_channels(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_chat_ann_channel_created ON mod_chat_announcements(channel_id, created_at);

CREATE TABLE IF NOT EXISTS mod_chat_announcement_comments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  announcement_id INTEGER NOT NULL,
  author_user_id INTEGER NOT NULL,
  body_text TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (announcement_id) REFERENCES mod_chat_announcements(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_mod_chat_ann_comment_ann ON mod_chat_announcement_comments(announcement_id, created_at);

CREATE TABLE IF NOT EXISTS mod_chat_announcement_reactions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  announcement_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  reaction TEXT NOT NULL DEFAULT 'like',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (announcement_id) REFERENCES mod_chat_announcements(id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_mod_chat_ann_reaction ON mod_chat_announcement_reactions(announcement_id, user_id, reaction);
CREATE INDEX IF NOT EXISTS idx_mod_chat_ann_reaction_ann ON mod_chat_announcement_reactions(announcement_id);

INSERT OR IGNORE INTO mod_chat_channels (name, group_id, is_announcement_board, created_by)
SELECT 'General - ' || g.name, g.id, 0, NULL
FROM groups g
WHERE NOT EXISTS (
  SELECT 1 FROM mod_chat_channels c WHERE c.group_id = g.id AND c.is_announcement_board = 0
);

INSERT OR IGNORE INTO mod_chat_channels (name, group_id, is_announcement_board, created_by)
SELECT 'Anuncios - ' || g.name, g.id, 1, NULL
FROM groups g
WHERE NOT EXISTS (
  SELECT 1 FROM mod_chat_channels c WHERE c.group_id = g.id AND c.is_announcement_board = 1
);
