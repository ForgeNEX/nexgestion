CREATE TABLE IF NOT EXISTS mod_chat_message_references (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id BIGINT UNSIGNED NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_ref_message FOREIGN KEY (message_id) REFERENCES mod_chat_messages(id) ON DELETE CASCADE,
  UNIQUE KEY uq_mod_chat_ref_message_entity (message_id, entity_type, entity_id),
  INDEX idx_mod_chat_ref_entity (entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
