CREATE TABLE IF NOT EXISTS mod_chat_channels (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(140) NOT NULL,
  group_id INT UNSIGNED NULL,
  is_announcement_board TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_channels_group FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE SET NULL,
  CONSTRAINT fk_mod_chat_channels_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_mod_chat_channels_group (group_id),
  INDEX idx_mod_chat_channels_active (is_active),
  UNIQUE KEY uq_mod_chat_channels_name_group (name, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_chat_conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_type ENUM('dm', 'channel') NOT NULL DEFAULT 'dm',
  channel_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_conv_channel FOREIGN KEY (channel_id) REFERENCES mod_chat_channels(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_chat_conv_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_mod_chat_conv_type (conversation_type),
  INDEX idx_mod_chat_conv_channel (channel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_chat_participants (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('member', 'moderator') NOT NULL DEFAULT 'member',
  last_read_message_id BIGINT UNSIGNED NULL,
  is_muted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_part_conv FOREIGN KEY (conversation_id) REFERENCES mod_chat_conversations(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_chat_part_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_mod_chat_participant (conversation_id, user_id),
  INDEX idx_mod_chat_part_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  sender_user_id INT UNSIGNED NOT NULL,
  message_text TEXT NOT NULL,
  message_type ENUM('text', 'system') NOT NULL DEFAULT 'text',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_msg_conv FOREIGN KEY (conversation_id) REFERENCES mod_chat_conversations(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_chat_msg_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_mod_chat_msg_conv_id (conversation_id, id),
  INDEX idx_mod_chat_msg_sender (sender_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_chat_announcements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel_id INT UNSIGNED NOT NULL,
  author_user_id INT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  body_text MEDIUMTEXT NOT NULL,
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_ann_channel FOREIGN KEY (channel_id) REFERENCES mod_chat_channels(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_chat_ann_author FOREIGN KEY (author_user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_mod_chat_ann_channel_created (channel_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_chat_announcement_comments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  announcement_id BIGINT UNSIGNED NOT NULL,
  author_user_id INT UNSIGNED NOT NULL,
  body_text TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_ann_comment_ann FOREIGN KEY (announcement_id) REFERENCES mod_chat_announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_chat_ann_comment_author FOREIGN KEY (author_user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_mod_chat_ann_comment_ann (announcement_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mod_chat_announcement_reactions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  announcement_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  reaction VARCHAR(16) NOT NULL DEFAULT 'like',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mod_chat_ann_react_ann FOREIGN KEY (announcement_id) REFERENCES mod_chat_announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_mod_chat_ann_react_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY uq_mod_chat_ann_reaction (announcement_id, user_id, reaction),
  INDEX idx_mod_chat_ann_reaction_ann (announcement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO mod_chat_channels (name, group_id, is_announcement_board, created_by)
SELECT CONCAT('General - ', g.name), g.id, 0, NULL
FROM groups g
WHERE NOT EXISTS (
  SELECT 1 FROM mod_chat_channels c WHERE c.group_id = g.id AND c.is_announcement_board = 0
);

INSERT INTO mod_chat_channels (name, group_id, is_announcement_board, created_by)
SELECT CONCAT('Anuncios - ', g.name), g.id, 1, NULL
FROM groups g
WHERE NOT EXISTS (
  SELECT 1 FROM mod_chat_channels c WHERE c.group_id = g.id AND c.is_announcement_board = 1
);
