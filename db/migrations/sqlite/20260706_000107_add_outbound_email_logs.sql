CREATE TABLE IF NOT EXISTS outbound_email_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    group_id INTEGER NOT NULL DEFAULT 0,
    client_id INTEGER NULL,
    prospect_id INTEGER NULL,
    commercial_document_type TEXT NULL,
    commercial_document_id INTEGER NULL,
    to_email TEXT NOT NULL,
    to_name TEXT NULL,
    subject TEXT NOT NULL,
    text_body TEXT NOT NULL,
    html_body TEXT NULL,
    source TEXT NOT NULL DEFAULT 'manual',
    summary TEXT NULL,
    interaction_logged INTEGER NOT NULL DEFAULT 0,
    warnings_json TEXT NULL,
    actor_user_id INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_outbound_email_logs_group ON outbound_email_logs(group_id);
CREATE INDEX IF NOT EXISTS idx_outbound_email_logs_client ON outbound_email_logs(client_id);
CREATE INDEX IF NOT EXISTS idx_outbound_email_logs_prospect ON outbound_email_logs(prospect_id);
CREATE INDEX IF NOT EXISTS idx_outbound_email_logs_document ON outbound_email_logs(commercial_document_type, commercial_document_id);
CREATE INDEX IF NOT EXISTS idx_outbound_email_logs_source ON outbound_email_logs(source);
CREATE INDEX IF NOT EXISTS idx_outbound_email_logs_created ON outbound_email_logs(created_at);
