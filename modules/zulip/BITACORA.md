# Bitácora del módulo Zulip

## 2026-09-03

- Alcance decidido: primera entrega para `ticket.created`; no se incluyen respuestas, cambios de estado ni mensajes completos.
- Se reutiliza el motor core de triggers, webhooks, `SecretVault` y `IntegrationDispatcher`.
- Se mantiene la creación de tickets no bloqueante: Zulip se procesa en cola con reintentos del core.
- Se configuró una deduplicación propia por `ticket_id` porque REST/servicios pueden emitir tanto trigger como webhook directo.
- No se tocaron archivos fuera de `modules/zulip/`.

### Próximo paso exacto

Instalar/activar el módulo en un tenant de pruebas, guardar una configuración Zulip real y crear un ticket desde REST, portal y buzón IMAP para confirmar un único mensaje por ticket y la trazabilidad en `core_integration_logs`.
