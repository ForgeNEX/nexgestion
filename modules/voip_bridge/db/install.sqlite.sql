CREATE TABLE mod_voip_user_accounts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  sip_username TEXT NOT NULL,
  sip_password_enc TEXT NOT NULL,
  sip_domain TEXT NOT NULL,
  ws_url TEXT NOT NULL,
  display_name TEXT NULL,
  outbound_prefix TEXT NULL,
  enabled INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX idx_mod_voip_user_unique ON mod_voip_user_accounts(user_id);
CREATE INDEX idx_mod_voip_enabled ON mod_voip_user_accounts(enabled);

CREATE TABLE mod_voip_call_events (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL,
  direction TEXT NOT NULL,
  from_number TEXT NULL,
  to_number TEXT NULL,
  status TEXT NOT NULL,
  started_at TEXT NULL,
  ended_at TEXT NULL,
  duration_sec INTEGER NULL,
  linked_entity_type TEXT NULL,
  linked_entity_id INTEGER NULL,
  raw_payload TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_mod_voip_user_created ON mod_voip_call_events(user_id, created_at);
CREATE INDEX idx_mod_voip_numbers ON mod_voip_call_events(from_number, to_number);
