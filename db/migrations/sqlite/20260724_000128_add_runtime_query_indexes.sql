-- Índices para lecturas recientes del contexto IA y paneles concurrentes.

CREATE INDEX IF NOT EXISTS idx_client_notes_client_created_id
    ON client_notes (client_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_mod_tickets_client_created_id
    ON mod_tickets (client_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_ecd_recipient_created_id
    ON email_campaign_deliveries (recipient_email, created_at, id);
