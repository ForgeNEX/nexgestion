CREATE TABLE IF NOT EXISTS chat_channels (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  slug VARCHAR(140) NOT NULL,
  name VARCHAR(160) NOT NULL,
  description TEXT NULL,
  visibility ENUM('public','private','system','direct') NOT NULL DEFAULT 'public',
  channel_kind ENUM('team','client','ops','ai','system') NOT NULL DEFAULT 'team',
  group_id INT UNSIGNED NULL,
  created_by_user_id INT UNSIGNED NULL,
  is_archived TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_channels_uuid (uuid),
  UNIQUE KEY uq_chat_channels_slug (slug),
  KEY idx_chat_channels_group (group_id),
  KEY idx_chat_channels_visibility (visibility),
  CONSTRAINT fk_chat_channels_group FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL,
  CONSTRAINT fk_chat_channels_creator FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_channel_members (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('owner','admin','member','guest') NOT NULL DEFAULT 'member',
  is_muted TINYINT(1) NOT NULL DEFAULT 0,
  last_read_message_id BIGINT UNSIGNED NULL,
  last_seen_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_channel_members (channel_id, user_id),
  KEY idx_chat_channel_members_user (user_id),
  CONSTRAINT fk_chat_channel_members_channel FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_channel_members_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_topics (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  channel_id BIGINT UNSIGNED NOT NULL,
  topic_key VARCHAR(180) NOT NULL,
  title VARCHAR(220) NOT NULL,
  created_by_user_id INT UNSIGNED NULL,
  status ENUM('open','resolved','archived') NOT NULL DEFAULT 'open',
  last_message_id BIGINT UNSIGNED NULL,
  last_message_at DATETIME NULL,
  message_count INT UNSIGNED NOT NULL DEFAULT 0,
  follower_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_topics_uuid (uuid),
  UNIQUE KEY uq_chat_topics_channel_key (channel_id, topic_key),
  KEY idx_chat_topics_channel_last_message (channel_id, last_message_at),
  KEY idx_chat_topics_status (status),
  CONSTRAINT fk_chat_topics_channel FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_topics_creator FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_topic_followers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  follow_mode ENUM('watching','participating','muted') NOT NULL DEFAULT 'watching',
  last_read_message_id BIGINT UNSIGNED NULL,
  last_seen_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_topic_followers (topic_id, user_id),
  KEY idx_chat_topic_followers_user (user_id),
  CONSTRAINT fk_chat_topic_followers_topic FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_topic_followers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL,
  channel_id BIGINT UNSIGNED NOT NULL,
  topic_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  actor_type ENUM('user','agent','system') NOT NULL DEFAULT 'user',
  actor_id BIGINT UNSIGNED NULL,
  reply_to_message_id BIGINT UNSIGNED NULL,
  message_seq BIGINT UNSIGNED NOT NULL,
  body_json LONGTEXT NOT NULL,
  body_html MEDIUMTEXT NOT NULL,
  body_text MEDIUMTEXT NOT NULL,
  message_kind ENUM('message','system','agent_summary','agent_action','entity_event') NOT NULL DEFAULT 'message',
  edit_version INT UNSIGNED NOT NULL DEFAULT 1,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  deleted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_messages_uuid (uuid),
  UNIQUE KEY uq_chat_messages_topic_seq (topic_id, message_seq),
  KEY idx_chat_messages_topic_id (topic_id, id),
  KEY idx_chat_messages_channel_id (channel_id, id),
  KEY idx_chat_messages_actor (actor_type, actor_id),
  KEY idx_chat_messages_reply_to (reply_to_message_id),
  CONSTRAINT fk_chat_messages_channel FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_messages_topic FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_messages_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_chat_messages_reply_to FOREIGN KEY (reply_to_message_id) REFERENCES chat_messages(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_message_edits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  edited_by_user_id INT UNSIGNED NULL,
  prev_body_json LONGTEXT NOT NULL,
  prev_body_html MEDIUMTEXT NOT NULL,
  prev_body_text MEDIUMTEXT NOT NULL,
  edit_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_message_edits_message (message_id),
  CONSTRAINT fk_chat_message_edits_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_message_edits_user FOREIGN KEY (edited_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_mentions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  mention_type ENUM('user','entity') NOT NULL,
  mentioned_user_id INT UNSIGNED NULL,
  entity_type VARCHAR(60) NULL,
  entity_id BIGINT UNSIGNED NULL,
  entity_label VARCHAR(190) NULL,
  entity_url VARCHAR(255) NULL,
  version_token VARCHAR(100) NULL,
  mention_status ENUM('active','updated','deleted','forbidden') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_mentions_message (message_id),
  KEY idx_chat_mentions_user (mentioned_user_id),
  KEY idx_chat_mentions_entity (entity_type, entity_id),
  CONSTRAINT fk_chat_mentions_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_mentions_user FOREIGN KEY (mentioned_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_entity_links (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  entity_type VARCHAR(60) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  relation_kind ENUM('mention','context','attachment','preview') NOT NULL DEFAULT 'mention',
  entity_label VARCHAR(190) NULL,
  entity_url VARCHAR(255) NULL,
  version_token VARCHAR(100) NULL,
  snapshot_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_entity_links (message_id, entity_type, entity_id, relation_kind),
  KEY idx_chat_entity_links_entity (entity_type, entity_id),
  CONSTRAINT fk_chat_entity_links_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  channel_id BIGINT UNSIGNED NULL,
  topic_id BIGINT UNSIGNED NULL,
  message_id BIGINT UNSIGNED NULL,
  notification_type ENUM('mention','reply','topic_activity','channel_invite','agent','system') NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_notifications_user_unread (user_id, is_read, created_at),
  KEY idx_chat_notifications_topic (topic_id),
  CONSTRAINT fk_chat_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_notifications_channel FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_notifications_topic FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_notifications_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_uuid CHAR(36) NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  aggregate_type VARCHAR(40) NOT NULL,
  aggregate_id BIGINT UNSIGNED NOT NULL,
  payload_json JSON NOT NULL,
  dispatched_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_events_uuid (event_uuid),
  KEY idx_chat_events_aggregate (aggregate_type, aggregate_id, id),
  KEY idx_chat_events_type_created (event_type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_agents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent_key VARCHAR(80) NOT NULL,
  name VARCHAR(140) NOT NULL,
  description TEXT NULL,
  provider VARCHAR(80) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  capabilities_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_agents_key (agent_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_agent_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent_id BIGINT UNSIGNED NOT NULL,
  channel_id BIGINT UNSIGNED NULL,
  topic_id BIGINT UNSIGNED NULL,
  trigger_message_id BIGINT UNSIGNED NULL,
  requested_by_user_id INT UNSIGNED NULL,
  status ENUM('queued','running','completed','failed','cancelled') NOT NULL DEFAULT 'queued',
  input_context_json JSON NULL,
  output_summary TEXT NULL,
  error_text TEXT NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_agent_runs_topic (topic_id, created_at),
  KEY idx_chat_agent_runs_status (status, created_at),
  CONSTRAINT fk_chat_agent_runs_agent FOREIGN KEY (agent_id) REFERENCES chat_agents(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_agent_runs_channel FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_agent_runs_topic FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_agent_runs_message FOREIGN KEY (trigger_message_id) REFERENCES chat_messages(id) ON DELETE SET NULL,
  CONSTRAINT fk_chat_agent_runs_user FOREIGN KEY (requested_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_agent_tool_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  agent_run_id BIGINT UNSIGNED NOT NULL,
  tool_key VARCHAR(100) NOT NULL,
  event_kind ENUM('request','result','error') NOT NULL,
  payload_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_agent_tool_events_run (agent_run_id, created_at),
  CONSTRAINT fk_chat_agent_tool_events_run FOREIGN KEY (agent_run_id) REFERENCES chat_agent_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
