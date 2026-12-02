-- Índices para lecturas recientes del contexto IA y paneles concurrentes.

SET @sql = IF(
    EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'client_notes' AND index_name = 'idx_client_notes_client_created_id'),
    'SELECT 1',
    'CREATE INDEX idx_client_notes_client_created_id ON client_notes (client_id, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'mod_tickets' AND index_name = 'idx_mod_tickets_client_created_id'),
    'SELECT 1',
    'CREATE INDEX idx_mod_tickets_client_created_id ON mod_tickets (client_id, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'email_campaign_deliveries' AND index_name = 'idx_ecd_recipient_created_id'),
    'SELECT 1',
    'CREATE INDEX idx_ecd_recipient_created_id ON email_campaign_deliveries (recipient_email, created_at, id)'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
