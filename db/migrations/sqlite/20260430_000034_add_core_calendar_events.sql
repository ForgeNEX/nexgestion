CREATE TABLE IF NOT EXISTS core_calendar_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    event_type TEXT NOT NULL DEFAULT 'event',
    title TEXT NOT NULL,
    description TEXT NULL,
    location TEXT NULL,
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    all_day INTEGER NOT NULL DEFAULT 0,
    color TEXT NOT NULL DEFAULT 'indigo',
    status TEXT NOT NULL DEFAULT 'active',
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    owner_user_id INTEGER NULL,
    context TEXT NOT NULL DEFAULT 'global',
    context_id INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL,
    FOREIGN KEY (prospect_id) REFERENCES prospects(id) ON DELETE SET NULL,
    FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_core_calendar_events_start ON core_calendar_events(start_at);
CREATE INDEX IF NOT EXISTS idx_core_calendar_events_context ON core_calendar_events(context, context_id);
CREATE INDEX IF NOT EXISTS idx_core_calendar_events_client ON core_calendar_events(client_id);
CREATE INDEX IF NOT EXISTS idx_core_calendar_events_prospect ON core_calendar_events(prospect_id);