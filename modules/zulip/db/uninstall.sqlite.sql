DELETE FROM webhook_deliveries
WHERE endpoint_id IN (
    SELECT id FROM webhook_endpoints WHERE name = 'Zulip · Ticket creado'
);
DELETE FROM webhook_endpoints WHERE name = 'Zulip · Ticket creado';
DELETE FROM core_triggers WHERE name = 'Zulip: notificar ticket creado';
DELETE FROM core_integration_secrets WHERE provider = 'zulip';
DROP TABLE IF EXISTS zulip_ticket_notifications;
DROP TABLE IF EXISTS zulip_settings;
