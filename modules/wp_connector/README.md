# wp_connector

Conector WordPress/WooCommerce para sincronizar clientes y pedidos hacia el CRM, con soporte de `pull` incremental y recepción de `webhooks` firmados.

## Funcionalidad implementada
- Multi-sitio (`wp_connector_sites`).
- Test real de conectividad (`/wp-json` y `/wp-json/wc/v3/system_status`).
- Pull incremental real:
  - clientes WooCommerce (`/wp-json/wc/v3/customers`)
  - pedidos WooCommerce (`/wp-json/wc/v3/orders`)
- Mapeo e idempotencia:
  - `wp_connector_client_map`
  - `wp_connector_order_map`
  - checkpoints por entidad (`wp_connector_checkpoints`)
- Webhook público seguro:
  - HMAC SHA-256 (`X-WP-Signature`)
  - idempotencia por `event_id`
  - cola de eventos en `wp_connector_webhook_events`
- Procesador de webhooks pendientes (`receive_webhook`).
- Scheduler integrado en la cola general del CRM (`jobs`) mediante `App\Jobs\WPConnectorSyncJob`.

## Modos operativos
- `pull`: solo consulta incremental del CRM a WP/Woo.
- `push`: solo recepción de webhooks (si CRM expuesto públicamente).
- `hybrid`: combinación de ambos (recomendado).

## Vistas
- `wp_connector_panel`: resumen de sitios y últimas ejecuciones.
- `wp_connector_admin`: configuración de sitios y herramientas operativas.

## Acciones
- `save_site`: alta/actualización de sitio y siembra del scheduler.
- `test_connection`: prueba real WP + Woo API.
- `pull_now`: sincronización manual inmediata.
- `receive_webhook`: procesa pendientes manualmente.

## Endpoint público
- `public/webhook.php`
- Requiere `site_key` por query string y cabeceras:
  - `X-WP-Event`
  - `X-Event-Id`
  - `X-WP-Signature`

## Estructura de datos del módulo
- `wp_connector_sites`
- `wp_connector_sync_runs`
- `wp_connector_webhook_events`
- `wp_connector_checkpoints`
- `wp_connector_client_map`
- `wp_connector_order_map`

## Integración con cron general
El módulo usa la cola general del CRM. Para operación automática debe ejecutarse el worker:

```bash
php bin/worker.php --once --max-jobs=50
```

Ejemplo cron (cada minuto):

```cron
* * * * * php /ruta/crm/bin/worker.php --once --max-jobs=50
```

El job `App\Jobs\WPConnectorSyncJob`:
- se auto-reprograma cada 5 minutos,
- hace pull incremental por sitios activos (`pull`/`hybrid`) con intervalo de 10 minutos,
- procesa webhooks pendientes.

## Notas de mapeo actuales
- Cliente CRM:
  - dedupe por email si existe,
  - si no existe, crea `clients` como `client_type=persona` y `lifecycle_stage=cliente`.
- Pedidos:
  - se guardan en `wp_connector_order_map` (estado/total/moneda/payload),
  - se intenta vincular a cliente local por `wp_connector_client_map`.

## Desinstalación
El uninstall elimina tablas en orden seguro de FK (incluyendo mapas/checkpoints).  
Si el módulo se desinstala estando jobs en cola, esos jobs simplemente no volverán a reprogramarse al detectar módulo deshabilitado/no instalado.
