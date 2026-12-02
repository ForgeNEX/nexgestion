# Zulip Notifications

Módulo externo que publica un resumen de cada ticket nuevo en un stream de Zulip mediante el bot configurado por el equipo.

## Estado

Versión `0.1.0`. El primer alcance cubre únicamente el evento `ticket.created`.

## Instalación y configuración

1. Instalar y activar el módulo desde la gestión de módulos del CRM.
2. Abrir `router.php?view=zulip_panel`.
3. Introducir la URL base de la instalación Zulip, el email del bot, su API key y el nombre exacto del stream.
4. Guardar y activar las notificaciones.
5. Usar «Probar conexión guardada» para validar la credencial sin publicar un mensaje.

La URL debe ser HTTPS y no debe incluir `/api/v1`. Se permite HTTP únicamente para `localhost`, `127.0.0.1` o `::1` en entornos de desarrollo.

La API key no se guarda en `zulip_settings`: se almacena cifrada por `SecretVault` del core como `zulip.authorization`. El job es el único punto que resuelve el secreto para construir la cabecera `Authorization`.

## Flujo técnico

Al guardar la configuración, el módulo crea o actualiza dos registros propios del puente en las superficies del core:

- un `core_trigger` `ticket.created` con acción `fire_webhook`;
- un `webhook_endpoint` firmado que acepta `ticket.created` y `zulip.ticket.created`.

El endpoint canónico se obtiene mediante el alias declarado `zulip/ticket-created`; no se debe consumir `modules/zulip/public/webhook.php` directamente.

El endpoint valida `X-CRM-Signature` con HMAC-SHA256 sobre el cuerpo bruto. Después registra el `ticket_id` en `zulip_ticket_notifications` con índice único y encola `ExternalApiJob` a través de `app_integrations()`. Esto hace idempotente el doble aviso que producen algunas rutas actuales: unas ejecutan el trigger y además el webhook directo de `ticket.created`.

La llamada encolada es `POST <base_url>/api/v1/messages` con un mensaje de tipo `stream`, el canal configurado, el topic `CRM · Tickets` y un resumen Markdown con:

- número de ticket;
- asunto;
- cliente o contacto;
- prioridad;
- estado;
- enlace al ticket en el CRM.

Por defecto no se envían email, teléfono ni contenido del primer mensaje.

## Fallos y reintentos

La creación del ticket no depende de Zulip. El webhook del módulo devuelve `202` solo después de crear el job; el `ExternalApiJob` del core aplica timeout, reintentos y registra el resultado en `core_integration_logs`. Si el endpoint no puede encolar, responde `503` para que el webhook del core reintente. Un ticket ya registrado como encolado se considera duplicado y no crea otro job.

## Capacidades del core consumidas

`crm_core.tickets`, `crm_core.triggers`, `crm_core.webhooks` y `crm_core.integrations` son capacidades requeridas. La combinación concreta trigger → webhook interno → endpoint firmado → `ExternalApiJob` no está expuesta como hook de ticket de módulo en el catálogo actual; por eso este módulo la administra al guardar configuración y documenta la dependencia. No requiere modificaciones de `router.php`, `admin.php` ni `src/`.

Si faltan las migraciones del core para triggers, webhooks, jobs o integraciones, el panel lo indica y no activa el puente.

## Permisos y UIX

- Vista: `zulip_panel` (`ver`, `gestionar`).
- Actions: `save_settings` y `test_connection`, ambas con `zulip_panel.gestionar`, POST y guard local de Same-Origin, sesión, módulo, grupo y permiso granular.
- Adopción UIX: `adopted` para la familia de hero de módulo y superficies de formulario/estado. Usa `views/partials/module_hero.php`, HTMX y las clases/variables de la shell; no añade librerías ni listeners globales.
- El panel usa CoreForm/CoreChoice/CoreAction y badge semántico del core. El formulario y la prueba de conexión solo aparecen con `zulip_panel.gestionar`; perfiles de solo lectura conservan el estado del puente. `tools/panel_uix_contract_test.php` protege names/values, HTMX, vault y permisos. Auditor focal: 0 desvíos.

## Verificación local

Desde la raíz del CRM:

```bash
php -l modules/zulip/lib.php
php -l modules/zulip/actions/_guard.php
php -l modules/zulip/actions/save_settings.php
php -l modules/zulip/actions/test_connection.php
php -l modules/zulip/views/panel.php
php -l modules/zulip/public/webhook.php
php modules/zulip/tools/contract_test.php
php modules/zulip/tools/panel_uix_contract_test.php
php scripts/validate_module_manifests.php
php scripts/audit_public_endpoints.php
php scripts/audit_public_aliases.php
php scripts/audit_public_dispatchers.php
```
