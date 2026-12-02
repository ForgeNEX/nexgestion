CREATE TABLE IF NOT EXISTS mod_tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL,
    guest_name TEXT NULL,
    guest_email TEXT NULL,
    guest_phone TEXT NULL,
    subject TEXT NOT NULL,
    department TEXT DEFAULT 'General',
    priority TEXT DEFAULT 'normal',
    status TEXT NOT NULL DEFAULT 'open',
    source TEXT DEFAULT 'CRM',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_tickets_client ON mod_tickets(client_id);
CREATE INDEX IF NOT EXISTS idx_mod_tickets_status ON mod_tickets(status);

CREATE TABLE IF NOT EXISTS mod_ticket_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ticket_id INTEGER NOT NULL,
    user_id INTEGER NULL,
    message TEXT NOT NULL,
    is_staff_reply INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES mod_tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_mod_ticket_msgs_ticket ON mod_ticket_messages(ticket_id);
