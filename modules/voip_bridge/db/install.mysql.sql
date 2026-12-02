CREATE TABLE mod_voip_user_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  sip_username VARCHAR(120) NOT NULL,
  sip_password_enc TEXT NOT NULL,
  sip_domain VARCHAR(190) NOT NULL,
  ws_url VARCHAR(255) NOT NULL,
  display_name VARCHAR(190) NULL,
  outbound_prefix VARCHAR(16) NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_mod_voip_user (user_id),
  KEY idx_mod_voip_enabled (enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mod_voip_call_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  direction ENUM('inbound','outbound') NOT NULL,
  from_number VARCHAR(64) NULL,
  to_number VARCHAR(64) NULL,
  status VARCHAR(32) NOT NULL,
  started_at DATETIME NULL,
  ended_at DATETIME NULL,
  duration_sec INT UNSIGNED NULL,
  linked_entity_type VARCHAR(32) NULL,
  linked_entity_id INT UNSIGNED NULL,
  raw_payload JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mod_voip_user_created (user_id, created_at),
  KEY idx_mod_voip_numbers (from_number, to_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
