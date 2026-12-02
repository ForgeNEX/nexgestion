CREATE TABLE IF NOT EXISTS chat_hashtags (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL,
  label VARCHAR(140) NOT NULL,
  created_by_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_hashtags_slug (slug),
  KEY idx_chat_hashtags_label (label),
  CONSTRAINT fk_chat_hashtags_user FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_message_hashtags (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  hashtag_id BIGINT UNSIGNED NOT NULL,
  message_id BIGINT UNSIGNED NOT NULL,
  topic_id BIGINT UNSIGNED NOT NULL,
  channel_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_message_hashtags_tag_message (hashtag_id, message_id),
  KEY idx_chat_message_hashtags_tag_scope (hashtag_id, topic_id, channel_id, message_id),
  KEY idx_chat_message_hashtags_message (message_id),
  CONSTRAINT fk_chat_message_hashtags_tag FOREIGN KEY (hashtag_id) REFERENCES chat_hashtags(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_message_hashtags_message FOREIGN KEY (message_id) REFERENCES chat_messages(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_message_hashtags_topic FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_message_hashtags_channel FOREIGN KEY (channel_id) REFERENCES chat_channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
