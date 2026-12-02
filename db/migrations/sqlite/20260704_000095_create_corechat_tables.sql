CREATE TABLE IF NOT EXISTS chat_channels (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  uuid TEXT NOT NULL UNIQUE,
  slug TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  description TEXT NULL,
  visibility TEXT NOT NULL DEFAULT 'public' CHECK (visibility IN ('public','private','system','direct')),
  channel_kind TEXT NOT NULL DEFAULT 'team' CHECK (channel_kind IN ('team','client','ops','ai','system')),
  group_id INTEGER NULL,
  created_by_user_id INTEGER NULL,
  is_archived INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_chat_channels_group ON chat_channels(group_id);
CREATE INDEX IF NOT EXISTS idx_chat_channels_visibility ON chat_channels(visibility);

CREATE TABLE IF NOT EXISTS chat_channel_members (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  channel_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  role TEXT NOT NULL DEFAULT 'member' CHECK (role IN ('owner','admin','member','guest')),
  is_muted INTEGER NOT NULL DEFAULT 0,
  last_read_message_id INTEGER NULL,
  last_seen_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (channel_id, user_id),
  FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_chat_channel_members_user ON chat_channel_members(user_id);

CREATE TABLE IF NOT EXISTS chat_topics (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  uuid TEXT NOT NULL UNIQUE,
  channel_id INTEGER NOT NULL,
  topic_key TEXT NOT NULL,
  title TEXT NOT NULL,
  created_by_user_id INTEGER NULL,
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','resolved','archived')),
  last_message_id INTEGER NULL,
  last_message_at TEXT NULL,
  message_count INTEGER NOT NULL DEFAULT 0,
  follower_count INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (channel_id, topic_key),
  FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_chat_topics_channel_last_message ON chat_topics(channel_id, last_message_at);
CREATE INDEX IF NOT EXISTS idx_chat_topics_status ON chat_topics(status);

CREATE TABLE IF NOT EXISTS chat_topic_followers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  topic_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  follow_mode TEXT NOT NULL DEFAULT 'watching' CHECK (follow_mode IN ('watching','participating','muted')),
  last_read_message_id INTEGER NULL,
  last_seen_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (topic_id, user_id),
  FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_chat_topic_followers_user ON chat_topic_followers(user_id);

CREATE TABLE IF NOT EXISTS chat_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  uuid TEXT NOT NULL UNIQUE,
  channel_id INTEGER NOT NULL,
  topic_id INTEGER NOT NULL,
  user_id INTEGER NULL,
  actor_type TEXT NOT NULL DEFAULT 'user' CHECK (actor_type IN ('user','agent','system')),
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
CREATE INDEX IF NOT EXISTS idx_chat_messages_topic_id ON chat_messages(topic_id, id);
CREATE INDEX IF NOT EXISTS idx_chat_messages_channel_id ON chat_messages(channel_id, id);
CREATE INDEX IF NOT EXISTS idx_chat_messages_actor ON chat_messages(actor_type, actor_id);
CREATE INDEX IF NOT EXISTS idx_chat_messages_reply_to ON chat_messages(reply_to_message_id);

CREATE TABLE IF NOT EXISTS chat_message_edits (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  message_id INTEGER NOT NULL,
  edited_by_user_id INTEGER NULL,
  prev_body_json TEXT NOT NULL,
  prev_body_html TEXT NOT NULL,
  prev_body_text TEXT NOT NULL,
  edit_reason TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  FOREIGN KEY (edited_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_chat_message_edits_message ON chat_message_edits(message_id);

CREATE TABLE IF NOT EXISTS chat_mentions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  message_id INTEGER NOT NULL,
  mention_type TEXT NOT NULL CHECK (mention_type IN ('user','entity')),
  mentioned_user_id INTEGER NULL,
  entity_type TEXT NULL,
  entity_id INTEGER NULL,
  entity_label TEXT NULL,
  entity_url TEXT NULL,
  version_token TEXT NULL,
  mention_status TEXT NOT NULL DEFAULT 'active' CHECK (mention_status IN ('active','updated','deleted','forbidden')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  FOREIGN KEY (mentioned_user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_chat_mentions_message ON chat_mentions(message_id);
CREATE INDEX IF NOT EXISTS idx_chat_mentions_user ON chat_mentions(mentioned_user_id);
CREATE INDEX IF NOT EXISTS idx_chat_mentions_entity ON chat_mentions(entity_type, entity_id);

CREATE TABLE IF NOT EXISTS chat_entity_links (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  message_id INTEGER NOT NULL,
  entity_type TEXT NOT NULL,
  entity_id INTEGER NOT NULL,
  relation_kind TEXT NOT NULL DEFAULT 'mention' CHECK (relation_kind IN ('mention','context','attachment','preview')),
  entity_label TEXT NULL,
  entity_url TEXT NULL,
  version_token TEXT NULL,
  snapshot_json TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (message_id, entity_type, entity_id, relation_kind),
  FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_chat_entity_links_entity ON chat_entity_links(entity_type, entity_id);

CREATE TABLE IF NOT EXISTS chat_notifications (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  channel_id INTEGER NULL,
  topic_id INTEGER NULL,
  message_id INTEGER NULL,
  notification_type TEXT NOT NULL CHECK (notification_type IN ('mention','reply','topic_activity','channel_invite','agent','system')),
  is_read INTEGER NOT NULL DEFAULT 0,
  read_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_chat_notifications_user_unread ON chat_notifications(user_id, is_read, created_at);
CREATE INDEX IF NOT EXISTS idx_chat_notifications_topic ON chat_notifications(topic_id);

CREATE TABLE IF NOT EXISTS chat_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  event_uuid TEXT NOT NULL UNIQUE,
  event_type TEXT NOT NULL,
  aggregate_type TEXT NOT NULL,
  aggregate_id INTEGER NOT NULL,
  payload_json TEXT NOT NULL,
  dispatched_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_chat_events_aggregate ON chat_events(aggregate_type, aggregate_id, id);
CREATE INDEX IF NOT EXISTS idx_chat_events_type_created ON chat_events(event_type, created_at);

CREATE TABLE IF NOT EXISTS chat_agents (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_key TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  description TEXT NULL,
  provider TEXT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  capabilities_json TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS chat_agent_runs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_id INTEGER NOT NULL,
  channel_id INTEGER NULL,
  topic_id INTEGER NULL,
  trigger_message_id INTEGER NULL,
  requested_by_user_id INTEGER NULL,
  status TEXT NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','running','completed','failed','cancelled')),
  input_context_json TEXT NULL,
  output_summary TEXT NULL,
  error_text TEXT NULL,
  started_at TEXT NULL,
  finished_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (agent_id) REFERENCES chat_agents(id) ON DELETE CASCADE,
  FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  FOREIGN KEY (trigger_message_id) REFERENCES chat_messages(id) ON DELETE SET NULL,
  FOREIGN KEY (requested_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_chat_agent_runs_topic ON chat_agent_runs(topic_id, created_at);
CREATE INDEX IF NOT EXISTS idx_chat_agent_runs_status ON chat_agent_runs(status, created_at);

CREATE TABLE IF NOT EXISTS chat_agent_tool_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  agent_run_id INTEGER NOT NULL,
  tool_key TEXT NOT NULL,
  event_kind TEXT NOT NULL CHECK (event_kind IN ('request','result','error')),
  payload_json TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (agent_run_id) REFERENCES chat_agent_runs(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_chat_agent_tool_events_run ON chat_agent_tool_events(agent_run_id, created_at);
