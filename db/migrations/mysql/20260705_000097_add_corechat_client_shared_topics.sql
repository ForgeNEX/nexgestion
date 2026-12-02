ALTER TABLE chat_topics
  ADD COLUMN audience_scope ENUM('internal','client_shared') NOT NULL DEFAULT 'internal' AFTER title,
  ADD COLUMN shared_client_id INT UNSIGNED NULL AFTER audience_scope,
  ADD COLUMN shared_by_user_id INT UNSIGNED NULL AFTER shared_client_id,
  ADD COLUMN shared_at DATETIME NULL AFTER shared_by_user_id,
  ADD KEY idx_chat_topics_audience_scope (audience_scope),
  ADD KEY idx_chat_topics_shared_client (shared_client_id),
  ADD CONSTRAINT fk_chat_topics_shared_client FOREIGN KEY (shared_client_id) REFERENCES clients(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_chat_topics_shared_by_user FOREIGN KEY (shared_by_user_id) REFERENCES users(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS chat_topic_client_participants (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id BIGINT UNSIGNED NOT NULL,
  client_id INT UNSIGNED NOT NULL,
  portal_account_id BIGINT UNSIGNED NULL,
  role ENUM('client_member','client_admin') NOT NULL DEFAULT 'client_member',
  can_post TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_topic_client_participants_topic_client (topic_id, client_id),
  KEY idx_chat_topic_client_participants_client (client_id),
  KEY idx_chat_topic_client_participants_portal_account (portal_account_id),
  CONSTRAINT fk_chat_topic_client_participants_topic FOREIGN KEY (topic_id) REFERENCES chat_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_topic_client_participants_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
